<?php
require_once __DIR__.'/IntranetSsoToken.php';

/**
 * 인트라넷 자동 로그인 (Roundcube 1.6 플러그인)
 *
 * 흐름 : 인트라넷이 1회용 토큰을 만들어 ?_task=login&_action=sso&t=토큰 으로 보냄
 *   → 토큰 검증 + nonce 1회 사용 기록 → Dovecot 마스터 사용자(주소*마스터)로 IMAP 로그인
 *   → 직원은 메일 비밀번호를 몰라도 본인 메일함만 열 수 있다.
 *
 * 원칙 : 실패는 모두 로그인 거부 (fail closed). 마스터 비밀번호·토큰은 화면·로그에 남기지 않는다.
 *
 * 설정 (config/intranet.php 에서 환경변수를 읽어 넣음)
 *  - intranet_sso_key             : MAIL_SSO_KEY (64자 hex)
 *  - intranet_sso_domain          : MAIL_DOMAIN
 *  - intranet_sso_master_user     : MAIL_MASTER_USER
 *  - intranet_sso_master_password : MAIL_MASTER_PASSWORD
 *  - intranet_sso_intranet_url    : INTRANET_URL
 *  - intranet_sso_smtp_mode       : MAIL_SMTP_MODE (master | internal, 기본 master)
 */
class intranet_sso extends rcube_plugin
{
    /** Dovecot 마스터 사용자 구분자 (docker-mailserver 기본값) */
    const MASTER_SEPARATOR = '*';

    /**
     * Roundcube 세션에 저장되는 자리표시 비밀번호.
     * 실제 마스터 비밀번호는 세션(DB)에 남기지 않고, 접속할 때마다 storage_connect/smtp_connect 에서 설정값으로 넣는다.
     */
    const PASS_PLACEHOLDER = 'intranet-sso';

    const MSG_USE_INTRANET = '인트라넷에서 메일 메뉴를 눌러 열어주세요.';
    const MSG_SSO_FAILED   = '자동 로그인에 실패했습니다. 인트라넷에서 메일 메뉴를 다시 눌러주세요.';
    const MSG_FROM_DENIED  = '본인 메일 주소로만 보낼 수 있습니다.';
    const MSG_NAME_DENIED  = '보내는 사람 이름은 바꿀 수 없습니다.';

    /** @var bool 이번 요청이 SSO 요청인지 */
    private $bSsoRequest = false;

    /** @var array|null 검증·nonce 소비까지 끝난 토큰 값 (이번 요청 안에서만 사용, 세션에 저장하지 않음) */
    private $aSso = null;

    public function init()
    {
        $this->add_hook('startup', [$this, 'startup']);
        $this->add_hook('authenticate', [$this, 'authenticate']);
        $this->add_hook('user_create', [$this, 'user_create']);
        $this->add_hook('login_after', [$this, 'login_after']);
        $this->add_hook('login_failed', [$this, 'login_done']);
        $this->add_hook('storage_connect', [$this, 'storage_connect']);
        $this->add_hook('smtp_connect', [$this, 'smtp_connect']);
        $this->add_hook('message_before_send', [$this, 'message_before_send']);
        $this->add_hook('template_object_loginform', [$this, 'loginform']);
    }

    /**
     * startup : SSO 요청이면 토큰을 검증하고 action 을 login 으로 바꿔 Roundcube 로그인 절차를 태운다.
     */
    public function startup($args)
    {
        if ($args['task'] !== 'login' || $args['action'] !== 'sso') {
            return $args;
        }

        $this->bSsoRequest = true;
        $args['action']    = 'login';

        $rcmail = rcmail::get_instance();
        $cToken = (isset($_GET['t']) && is_string($_GET['t'])) ? $_GET['t'] : '';
        $aTok   = $this->verify_and_consume($cToken);

        if ($aTok === null) {
            // authenticate 훅에서 실패 문구와 함께 거부
            return $args;
        }

        // 같은 사람이 이미 로그인된 세션이면 세션을 건드리지 않고 메일함으로 보냄 (작성 중인 메일 등 유지)
        if (!empty($_SESSION['user_id']) && !empty($rcmail->user->ID)
            && isset($_SESSION['username']) && strtolower((string)$_SESSION['username']) === $aTok['e']
            && $rcmail->session->check_auth()
        ) {
            $rcmail->output->redirect(['_task' => 'mail'], 0, true);
            // redirect() 는 exit 하므로 여기까지 오지 않음
        }

        $this->aSso = $aTok;

        return $args;
    }

    /**
     * authenticate : SSO 로 검증된 요청만 로그인 허용, 그 외(일반 아이디/비번 POST 등)는 모두 중단
     */
    public function authenticate($args)
    {
        if (!$this->bSsoRequest) {
            $args['abort'] = true;
            $args['valid'] = false;
            $args['error'] = self::MSG_USE_INTRANET;
            return $args;
        }

        if ($this->aSso === null) {
            $args['abort'] = true;
            $args['valid'] = false;
            $args['error'] = self::MSG_SSO_FAILED;
            return $args;
        }

        $rcmail = rcmail::get_instance();

        // 다른 사람의 세션이 남아 있을 수 있으므로 기존 세션을 비우고 새로 로그인 (일반 로그인과 같은 처리)
        $rcmail->kill_session();

        $args['user']        = $this->aSso['e'];
        $args['pass']        = self::PASS_PLACEHOLDER;
        $args['cookiecheck'] = false;
        $args['valid']       = true;
        $args['abort']       = false;
        $args['error']       = null;

        return $args;
    }

    /**
     * user_create : 처음 로그인하는 직원의 Roundcube 사용자·기본 신원(이름·주소)을 토큰 값으로 만든다.
     * SSO 로그인 중이 아니거나 토큰 주소와 다른 사용자면 생성 거부.
     */
    public function user_create($args)
    {
        if ($this->aSso === null || strtolower((string)$args['user']) !== $this->aSso['e']) {
            $args['abort'] = true;
            return $args;
        }

        $args['user_name']  = $this->aSso['nm'];
        $args['user_email'] = $this->aSso['e'];

        return $args;
    }

    /**
     * login_after : SSO 로그인 성공 직후, 인트라넷에서 이름이 바뀌었으면 기본 신원의 이름만 토큰 nm 으로 맞춘다.
     * (identities_level=4 라 직원은 이름을 못 바꾸고, user_create 는 처음 한 번만 실행되므로 여기서 갱신)
     * 주소는 건드리지 않는다. 갱신에 실패해도 발송 검사(message_before_send)는 DB 의 신원 이름과 비교하므로 검사가 느슨해지지 않음.
     */
    public function login_after($args)
    {
        try {
            if ($this->aSso !== null) {
                $this->sync_identity_name($this->aSso);
            }
        } catch (\Throwable $e) {
            rcube::write_log('intranet_sso', 'login_after : 이름 갱신 중 오류');
        }

        return $this->login_done($args);
    }

    /**
     * 기본 신원 이름을 토큰 이름(nm)으로 갱신. 신원 주소가 토큰 주소와 같을 때만, 이름이 다를 때만.
     */
    private function sync_identity_name(array $aTok) : void
    {
        $rcmail = rcmail::get_instance();
        $oUser  = $rcmail->user;
        if (!is_object($oUser) || empty($oUser->ID) || !method_exists($oUser, 'get_identity') || !method_exists($oUser, 'update_identity')) {
            return;
        }
        // 로그인한 사용자 = 토큰 주소인지 다시 확인
        if (strtolower((string)$rcmail->get_user_name()) !== $aTok['e']) {
            rcube::write_log('intranet_sso', 'login_after : 로그인 사용자와 토큰 주소가 달라 이름 갱신 안 함');
            return;
        }

        $cNew = $this->clean_name((string)$aTok['nm']);
        if ($cNew === '') {
            return;
        }

        $aIdent = $oUser->get_identity();
        if (!is_array($aIdent) || empty($aIdent['identity_id'])
            || strtolower(trim(isset($aIdent['email']) ? (string)$aIdent['email'] : '')) !== $aTok['e']
        ) {
            rcube::write_log('intranet_sso', 'login_after : 기본 신원을 찾지 못하거나 주소가 달라 이름 갱신 안 함 ('.$aTok['e'].')');
            return;
        }

        if ($this->clean_name(isset($aIdent['name']) ? (string)$aIdent['name'] : '') === $cNew) {
            return;
        }

        if (!$oUser->update_identity($aIdent['identity_id'], ['name' => $cNew])) {
            rcube::write_log('intranet_sso', 'login_after : 이름 갱신 실패 ('.$aTok['e'].')');
            return;
        }
        rcube::write_log('intranet_sso', 'login_after : 보내는 사람 이름 갱신 ('.$aTok['e'].')');
    }

    /**
     * login_after / login_failed : 이번 요청에서 쓴 토큰 값을 지운다.
     */
    public function login_done($args)
    {
        $this->aSso = null;
        return $args;
    }

    /**
     * storage_connect : IMAP 로그인을 '주소*마스터' + 마스터 비밀번호로 바꾼다.
     * (Roundcube 사용자 행은 실제 주소로 만들어지고, 접속할 때만 마스터로 바뀜)
     */
    public function storage_connect($args)
    {
        $cUser   = isset($args['user']) ? (string)$args['user'] : '';
        $cMaster = $this->conf('intranet_sso_master_user');
        $cPass   = $this->conf('intranet_sso_master_password');

        // 같은 요청 안 재접속(check_connection 등)이면 user 가 이미 '주소*마스터' → 접미사를 한 번 떼고 다시 검사 (멱등)
        $cSuffix = self::MASTER_SEPARATOR.$cMaster;
        if ($cMaster !== '' && strlen($cUser) > strlen($cSuffix) && substr($cUser, -strlen($cSuffix)) === $cSuffix) {
            $cUser = substr($cUser, 0, -strlen($cSuffix));
        }
        $cEmail = $this->valid_address($cUser);

        if ($cEmail === null || $cMaster === '' || $cPass === '') {
            // 마스터로 바꾸지 않고 빈 사용자로 → 접속 실패 (fail closed)
            rcube::write_log('intranet_sso', 'storage_connect : 주소 또는 마스터 설정이 올바르지 않아 접속하지 않음');
            $args['user'] = '';
            $args['pass'] = '';
            return $args;
        }

        $args['user'] = $cEmail.self::MASTER_SEPARATOR.$cMaster;
        $args['pass'] = $cPass;

        return $args;
    }

    /**
     * smtp_connect : 발송 인증 방식
     *  - master   : '주소*마스터' + 마스터 비밀번호로 SMTP 인증
     *  - internal : 무인증 (메일서버가 Roundcube 컨테이너 IP 만 신뢰), 발신 주소 검사는 message_before_send
     */
    public function smtp_connect($args)
    {
        $rcmail = rcmail::get_instance();
        $cEmail = $this->valid_address((string)$rcmail->get_user_name());

        if ($this->smtp_mode() === 'internal') {
            $args['smtp_user'] = '';
            $args['smtp_pass'] = '';
            return $args;
        }

        $cMaster = $this->conf('intranet_sso_master_user');
        $cPass   = $this->conf('intranet_sso_master_password');

        if ($cEmail === null || $cMaster === '' || $cPass === '') {
            // 무인증으로 떨어지지 않도록 일부러 틀린 계정으로 인증 시도 → 발송 실패 (fail closed)
            $args['smtp_user'] = 'intranet-sso-invalid';
            $args['smtp_pass'] = 'intranet-sso-invalid';
            return $args;
        }

        $args['smtp_user'] = $cEmail.self::MASTER_SEPARATOR.$cMaster;
        $args['smtp_pass'] = $cPass;

        return $args;
    }

    /**
     * message_before_send : From 헤더·봉투 발신자가 로그인한 본인 주소가 아니면 발송 중단.
     * (internal 방식에서는 필수 방어, master 방식에서도 같은 규칙 적용)
     */
    public function message_before_send($args)
    {
        $rcmail = rcmail::get_instance();
        $cMine  = $this->valid_address((string)$rcmail->get_user_name());

        $bOk = $cMine !== null;

        // 봉투 발신자
        if ($bOk) {
            $cEnvelope = strtolower(trim((string)$args['from'], " \t<>"));
            $bOk = ($cEnvelope === $cMine);
        }

        // From 헤더 (주소 정확히 1개, 본인 주소) / Sender 헤더가 있으면 그것도 본인 주소
        if ($bOk) {
            $aHeaders = (isset($args['message']) && is_object($args['message']) && method_exists($args['message'], 'headers'))
                ? $args['message']->headers() : [];
            $aHeaders = is_array($aHeaders) ? array_change_key_case($aHeaders, CASE_LOWER) : [];

            $aFrom = isset($aHeaders['from']) ? $this->header_only_entry($aHeaders['from'], $cMine) : null;
            $bOk   = $aFrom !== null;

            if ($bOk && isset($aHeaders['sender'])) {
                $bOk = $this->header_only_entry($aHeaders['sender'], $cMine) !== null;
            }

            // 보내는 사람 이름 : 비어 있으면 허용, 있으면 기본 신원 이름(토큰 nm 으로 만든 이름)과 같아야 함
            if ($bOk) {
                $cName = $this->clean_name(isset($aFrom['name']) ? (string)$aFrom['name'] : '');
                if ($cName !== '') {
                    $aIdent = (is_object($rcmail->user) && method_exists($rcmail->user, 'get_identity'))
                        ? $rcmail->user->get_identity() : null;
                    $cIdentName = $this->clean_name(is_array($aIdent) && isset($aIdent['name']) ? (string)$aIdent['name'] : '');

                    if ($cIdentName === '' || $cName !== $cIdentName) {
                        rcube::write_log('intranet_sso', 'message_before_send : 보내는 사람 이름 변경 발신 차단 ('.$cMine.')');
                        $args['abort'] = true;
                        $args['error'] = self::MSG_NAME_DENIED;
                        return $args;
                    }
                }
            }
        }

        if (!$bOk) {
            rcube::write_log('intranet_sso', 'message_before_send : 본인 주소가 아닌 발신 차단 ('.($cMine ?? '?').')');
            $args['abort'] = true;
            $args['error'] = self::MSG_FROM_DENIED;
        }

        return $args;
    }

    /**
     * 로그인 화면 : 아이디/비밀번호 폼 대신 인트라넷 안내만 표시
     */
    public function loginform($args)
    {
        $cUrl  = $this->conf('intranet_sso_intranet_url');
        $cHtml = '<div id="intranet-sso-notice" style="text-align:center;padding:1em 0">'
            .'<p>'.$this->h(self::MSG_USE_INTRANET).'</p>';

        if (preg_match('#^https?://#i', $cUrl)) {
            $cHtml .= '<p><a class="button mainaction" href="'.$this->h($cUrl).'">'.$this->h('인트라넷으로 이동').'</a></p>';
        }

        $args['content'] = $cHtml.'</div>';

        return $args;
    }

    /**
     * 토큰 검증 + nonce 1회 사용 기록. 하나라도 실패하면 null.
     */
    private function verify_and_consume(string $cToken) : ?array
    {
        $cKey    = $this->conf('intranet_sso_key');
        $cDomain = $this->conf('intranet_sso_domain');

        if ($cKey === '' || $cDomain === ''
            || $this->conf('intranet_sso_master_user') === '' || $this->conf('intranet_sso_master_password') === ''
        ) {
            rcube::write_log('intranet_sso', 'SSO 거부 : 설정(환경변수) 누락');
            return null;
        }

        $nNow = time();
        $aTok = IntranetSsoToken::verify($cToken, $cKey, $cDomain, $nNow);
        if ($aTok === null) {
            rcube::write_log('intranet_sso', 'SSO 거부 : 토큰 검증 실패 ('.rcube_utils::remote_addr().')');
            return null;
        }

        if (!$this->consume_nonce($aTok['r'], $aTok['x'], $nNow)) {
            rcube::write_log('intranet_sso', 'SSO 거부 : 재사용 토큰 또는 DB 오류 ('.$aTok['e'].')');
            return null;
        }

        return $aTok;
    }

    /**
     * nonce 기록 : INSERT 성공해야 통과 (중복키 = 재사용 → 실패, DB 오류 → 실패)
     * 저장하는 만료시각 = 토큰 만료시각(x). 토큰이 유효한 동안(x >= 지금)은 행이 지워지지 않으므로 재사용 불가.
     */
    private function consume_nonce(string $cNonce, int $nExpire, int $nNow) : bool
    {
        try {
            $db = rcmail::get_instance()->get_dbh();
            if (!$db) {
                return false;
            }
            $cTable = $db->table_name('intranet_sso_nonce', true);

            // 만료된 행 정리 (기회가 될 때마다)
            $oDel = $db->query("DELETE FROM $cTable WHERE nExpire < ?", $nNow);
            if ($oDel === false) {
                return false;
            }

            $oIns = $db->query("INSERT INTO $cTable (cNonce, nExpire) VALUES (?, ?)", $cNonce, $nExpire);
            if ($oIns === false || $db->is_error($oIns)) {
                return false;
            }

            return $db->affected_rows($oIns) === 1;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * 설정 도메인의 주소인지 확인 후 소문자 주소 반환, 아니면 null
     */
    private function valid_address(string $cAddr) : ?string
    {
        $cAddr   = strtolower(trim($cAddr));
        $cDomain = strtolower($this->conf('intranet_sso_domain'));

        if ($cDomain === '' || !preg_match('/^[a-z0-9._-]+@([a-z0-9.-]+)$/', $cAddr, $aM) || $aM[1] !== $cDomain) {
            return null;
        }

        return $cAddr;
    }

    /**
     * 주소 헤더에 주소가 정확히 1개이고 그것이 $cMine 이면 그 항목(['name'=>디코딩된 이름,'mailto'=>주소,...]), 아니면 null
     */
    private function header_only_entry($mHeader, string $cMine) : ?array
    {
        if (!is_string($mHeader) || $mHeader === '') {
            return null;
        }

        $aList = rcube_mime::decode_address_list($mHeader, null, true);
        if (!is_array($aList) || count($aList) !== 1) {
            return null;
        }

        $aOne  = reset($aList);
        $cAddr = is_array($aOne) && isset($aOne['mailto']) ? strtolower(trim((string)$aOne['mailto'])) : '';

        return $cAddr === $cMine ? $aOne : null;
    }

    /**
     * 이름 비교용 정리 : 앞뒤 공백·따옴표 제거, 연속 공백 하나로
     */
    private function clean_name(string $cName) : string
    {
        $cName = trim($cName);
        if (strlen($cName) >= 2 && $cName[0] === '"' && substr($cName, -1) === '"') {
            $cName = trim(stripcslashes(substr($cName, 1, -1)));
        }
        return (string)preg_replace('/\s+/u', ' ', $cName);
    }

    private function h(string $cStr) : string
    {
        return htmlspecialchars($cStr, ENT_QUOTES, 'UTF-8');
    }

    private function smtp_mode() : string
    {
        return $this->conf('intranet_sso_smtp_mode') === 'internal' ? 'internal' : 'master';
    }

    private function conf(string $cName) : string
    {
        $mVal = rcmail::get_instance()->config->get($cName, '');
        return is_string($mVal) ? trim($mVal) : '';
    }
}
