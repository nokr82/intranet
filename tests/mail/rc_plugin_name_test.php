<?php
// Roundcube 플러그인 intranet_sso : 로그인 때 보내는 사람 이름 갱신(login_after) + 발송 이름 검사
// Roundcube 가 없으므로 필요한 클래스만 간단한 대역(stub)으로 만든다.
require __DIR__.'/../bootstrap.php';

class rcube_plugin { public function add_hook($c, $f) {} }
class rcube { public static $aLog = []; public static function write_log($n, $m) { self::$aLog[] = $m; } }
class rcube_mime
{
    // "이름 <주소>" 또는 "주소" 하나만 처리하는 단순 대역
    public static function decode_address_list($c, $m = null, $d = true)
    {
        if (preg_match('/^\s*(.*?)\s*<([^>]+)>\s*$/', $c, $a)) {
            return [1 => ['name' => $a[1], 'mailto' => $a[2]]];
        }
        return [1 => ['name' => '', 'mailto' => trim($c)]];
    }
}
class fake_config
{
    public $a = [];
    public function get($k, $d = null) { return array_key_exists($k, $this->a) ? $this->a[$k] : $d; }
}
class fake_user
{
    public $ID = 1;
    public $aIdent = ['identity_id' => 5, 'name' => '홍길동', 'email' => 'hong@devhong.shop'];
    public $bFailUpdate = false;
    public $nUpdate = 0;
    public function get_identity($id = null) { return $this->aIdent; }
    public function update_identity($iid, $aData)
    {
        $this->nUpdate++;
        if ($this->bFailUpdate || $iid !== $this->aIdent['identity_id']) {
            return false;
        }
        $this->aIdent = array_merge($this->aIdent, $aData);
        return 1;
    }
}
class rcmail
{
    public static $o;
    public $user;
    public $config;
    public $cUser = 'hong@devhong.shop';
    public static function get_instance() { return self::$o; }
    public function get_user_name() { return $this->cUser; }
}
class fake_msg
{
    public $a;
    public function __construct($a) { $this->a = $a; }
    public function headers() { return $this->a; }
}

require_once __DIR__.'/../../docker/roundcube/plugins/intranet_sso/intranet_sso.php';

rcmail::$o = new rcmail();
rcmail::$o->user = new fake_user();
rcmail::$o->config = new fake_config();
rcmail::$o->config->a = ['intranet_sso_domain' => 'devhong.shop'];

$p = new intranet_sso();
// 검증 끝난 토큰 값(aSso)을 넣어 둔다 (실제로는 startup 에서 설정)
$fSet = function ($a) { $this->aSso = $a; };
$fGet = function () { return $this->aSso; };
$setSso = Closure::bind($fSet, $p, 'intranet_sso');
$getSso = Closure::bind($fGet, $p, 'intranet_sso');

$send = function ($cFrom) use ($p) {
    return $p->message_before_send(['from' => 'hong@devhong.shop', 'message' => new fake_msg(['From' => $cFrom])]);
};

// 1. 인트라넷에서 이름이 바뀜 → 로그인 때 이름만 갱신, 주소 유지
$setSso(['e' => 'hong@devhong.shop', 'nm' => '홍길순', 'n' => 7]);
$p->login_after([]);
t_eq( rcmail::$o->user->aIdent['name'], '홍길순', '이름 갱신' );
t_eq( rcmail::$o->user->aIdent['email'], 'hong@devhong.shop', '주소는 그대로' );
t_eq( $getSso(), null, 'login_after 뒤 토큰 값 지움' );

// 2. 발송 검사는 갱신된 이름과 비교
t_true( empty($send('홍길순 <hong@devhong.shop>')['abort']), '새 이름으로 발송 허용' );
t_true( !empty($send('홍길동 <hong@devhong.shop>')['abort']), '예전 이름으로 발송 차단' );

// 3. 이름이 같으면 갱신 안 함
$n = rcmail::$o->user->nUpdate;
$setSso(['e' => 'hong@devhong.shop', 'nm' => '홍길순', 'n' => 7]);
$p->login_after([]);
t_eq( rcmail::$o->user->nUpdate, $n, '같은 이름이면 갱신 호출 없음' );

// 4. 토큰 주소와 로그인 사용자가 다르면 갱신 안 함
$setSso(['e' => 'kim@devhong.shop', 'nm' => '김철수', 'n' => 8]);
$p->login_after([]);
t_eq( rcmail::$o->user->aIdent['name'], '홍길순', '다른 주소 토큰이면 갱신 안 함' );

// 5. 신원 주소가 토큰 주소와 다르면 갱신 안 함
rcmail::$o->user->aIdent['email'] = 'other@devhong.shop';
$setSso(['e' => 'hong@devhong.shop', 'nm' => '바뀐이름', 'n' => 7]);
$p->login_after([]);
t_eq( rcmail::$o->user->aIdent['name'], '홍길순', '신원 주소가 다르면 갱신 안 함' );
rcmail::$o->user->aIdent['email'] = 'hong@devhong.shop';

// 6. 갱신 실패 : 로그만 남기고 이름 검사는 DB 의 이름 기준 그대로 (느슨해지지 않음)
rcmail::$o->user->bFailUpdate = true;
$setSso(['e' => 'hong@devhong.shop', 'nm' => '실패이름', 'n' => 7]);
$p->login_after([]);
t_eq( rcmail::$o->user->aIdent['name'], '홍길순', '갱신 실패 시 이름 그대로' );
t_true( !empty($send('실패이름 <hong@devhong.shop>')['abort']), '갱신 실패한 새 이름으로는 발송 차단' );
t_true( in_array('login_after : 이름 갱신 실패 (hong@devhong.shop)', rcube::$aLog, true), '실패 로그' );
rcmail::$o->user->bFailUpdate = false;

// 7. SSO 가 아닌 로그인(aSso 없음) : 아무것도 안 함
$n = rcmail::$o->user->nUpdate;
$setSso(null);
$p->login_after([]);
t_eq( rcmail::$o->user->nUpdate, $n, 'SSO 아닌 로그인은 갱신 없음' );

// 8. 비밀값이 로그에 남지 않음
t_true( strpos(implode("\n", rcube::$aLog), 'password') === false, '로그에 비밀번호 없음' );
