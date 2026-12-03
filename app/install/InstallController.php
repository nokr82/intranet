<?php
namespace App\install;

use mysqli;
use App\TplViewClass;
use App\func\CommonClass;
use App\admin\SettingModel;
use App\install\InstallModel;

/**
 * 설치 마법사 (설치 전에만 동작, 끝나면 config/installed.lock 으로 잠김)
 *   /install            1단계 : 설치 토큰 확인 + 환경 점검
 *   /install/tokenProc  토큰 확인 (POST)
 *   /install/db         2단계 : DB 연결
 *   /install/dbProc     DB 연결 테스트 → config/db.php 생성 → sql/schema.sql 실행 (POST)
 *   /install/site       3단계 : 회사·관리자
 *   /install/siteProc   저장 → config/secret.php · installed.lock 생성 (POST)
 *
 * 설치 토큰 : 공개 서버에서 남이 먼저 설치를 진행하지 못하게 막는 1회용 비밀번호
 *   Docker  : docker compose logs app 에 출력됨
 *   그 외   : 서버의 config/install.token 파일 내용
 *
 * ※ BaseController 를 쓰지 않음 (DB 가 아직 없을 수 있으므로)
 */
Class InstallController
{
    protected $oView;
    protected $cConfigDir;
    protected $cRoot;

    public function __construct()
    {
        $this->oView      = new TplViewClass();
        $this->cConfigDir = CommonClass::configDir();
        $this->cRoot      = dirname(__DIR__, 2).'/';

        // 설치가 끝났으면 마법사 전체 차단
        if (CommonClass::isInstalled()) {
            CommonClass::moveUrl('/');
        }

        // 화면 출력 전에 CSRF 쿠키 발급
        $this->oView->__setShareData( [ 'cCsrfToken' => CommonClass::csrfToken() ] );
    }

    /* =====================================================================
     * 1단계 : 토큰 + 환경 점검
     * ===================================================================== */

    public function index()
    {
        $this->makeToken();

        $this->render( 'token', [
            'aCheck'    => $this->checkEnv(),
            'bAuth'     => $this->isAuth(),
            'bHasToken' => is_file( $this->cConfigDir.'install.token' ),
        ] );
    }

    public function tokenProc()
    {
        $this->checkPost();

        $cInput = CommonClass::getRequest('cToken');
        $cToken = $this->getToken();

        if ($cToken === '' || !is_string($cInput) || !hash_equals( $cToken, trim($cInput) )) {
            CommonClass::alertMove('설치 토큰이 맞지 않습니다.', '/install');
        }

        // 토큰 자체가 아니라 토큰으로 만든 서명만 쿠키에 저장
        CommonClass::__setCookie( 'cInstallAuth', hash_hmac( 'sha256', 'install-ok', $cToken ), 0 );

        CommonClass::moveUrl('/install');
    }

    /* =====================================================================
     * 2단계 : DB
     * ===================================================================== */

    public function db()
    {
        $this->requireAuth();

        // Docker 는 compose 환경변수로 미리 채움
        $aDefault = [
            'cHost'   => (string)getenv('DB_HOST') ?: '127.0.0.1',
            'cPort'   => (string)getenv('DB_PORT') ?: '3306',
            'cDbName' => (string)getenv('DB_NAME') ?: 'intranet',
            'cUser'   => (string)getenv('DB_USER') ?: 'intranet',
            'cPwd'    => (string)getenv('DB_PASSWORD'),
        ];

        $this->render( 'db', [ 'aDb' => $aDefault, 'bFromEnv' => getenv('DB_HOST') !== false ] );
    }

    public function dbProc()
    {
        $this->checkPost();
        $this->requireAuth();

        $aDb = [];
        foreach ([ 'cHost', 'cPort', 'cDbName', 'cUser', 'cPwd' ] As $cKey) {
            $vVal = CommonClass::getRequest($cKey);
            $aDb[$cKey] = is_string($vVal) ? trim($vVal) : '';
        }

        if ($aDb['cHost'] === '' || $aDb['cDbName'] === '' || $aDb['cUser'] === '') {
            CommonClass::alertMove('호스트, DB 이름, 계정을 입력해 주세요.');
        }
        if (!preg_match('/^\d{1,5}$/', $aDb['cPort'])) {
            CommonClass::alertMove('포트는 숫자로 입력해 주세요.');
        }
        if (!preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $aDb['cDbName'])) {
            CommonClass::alertMove('DB 이름은 영문·숫자·_·- 만 쓸 수 있습니다.');
        }

        // ---- 연결 테스트 ----
        mysqli_report(MYSQLI_REPORT_OFF);
        $oConn = @new mysqli( $aDb['cHost'], $aDb['cUser'], $aDb['cPwd'], $aDb['cDbName'], intval($aDb['cPort']) );

        if ($oConn->connect_errno) {
            CommonClass::alertMove( "DB 에 연결하지 못했습니다.\n\n".$oConn->connect_error );
        }
        $oConn->set_charset('utf8mb4');

        // ---- 테이블 생성 (sql/schema.sql : 여러 번 실행해도 안전) ----
        $cSql = @file_get_contents( $this->cRoot.'sql/schema.sql' );
        if ($cSql === false || $cSql === '') {
            CommonClass::alertMove('sql/schema.sql 파일을 읽을 수 없습니다.');
        }

        if (!$oConn->multi_query( $cSql )) {
            CommonClass::alertMove( "테이블 생성 중 오류가 났습니다.\n\n".$oConn->error );
        }
        // multi_query 는 문장마다 결과를 끝까지 꺼내야 다음 문장 오류도 알 수 있음
        do {
            if ($oRes = $oConn->store_result()) { $oRes->free(); }
        } while ($oConn->more_results() && $oConn->next_result());

        if ($oConn->errno) {
            CommonClass::alertMove( "테이블 생성 중 오류가 났습니다.\n\n".$oConn->error );
        }
        $oConn->close();

        // ---- config/db.php 저장 ----
        $cPhp = "<?php\n/**\n * DB 접속 정보 (설치 마법사가 ".date('Y-m-d H:i')."에 생성)\n * git 에 올리지 않음\n */\nreturn ".var_export( $aDb, true ).";\n";

        if (!$this->writeConfig( 'db.php', $cPhp )) {
            CommonClass::alertMove('config/db.php 를 저장하지 못했습니다. config 폴더 쓰기 권한을 확인하세요.');
        }

        CommonClass::moveUrl('/install/site');
    }

    /* =====================================================================
     * 3단계 : 회사 · 관리자
     * ===================================================================== */

    public function site()
    {
        $this->requireAuth();
        $this->requireDb();

        $oInstall = new InstallModel();

        $this->render( 'site', [ 'bUsedData' => $oInstall->hasUsedData() ] );
    }

    public function siteProc()
    {
        $this->checkPost();
        $this->requireAuth();
        $this->requireDb();

        $oInstall = new InstallModel();

        // 기존 데이터가 있는 DB : 회사·계정은 그대로 두고 설치만 마무리
        if (!$oInstall->hasUsedData()) {
            $aIn = [];
            foreach ([ 'cCompanyName', 'cMainColor', 'cUserId', 'cName', 'cPass', 'cPass2' ] As $cKey) {
                $vVal = CommonClass::getRequest($cKey);
                $aIn[$cKey] = is_string($vVal) ? trim($vVal) : '';
            }

            if ($aIn['cCompanyName'] === '' || mb_strlen($aIn['cCompanyName']) > 50) {
                CommonClass::alertMove('회사명은 1~50자로 입력해 주세요.');
            }
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $aIn['cMainColor'])) {
                CommonClass::alertMove('대표색 형식이 올바르지 않습니다.');
            }
            if (!preg_match('/^[a-z0-9_.]{3,30}$/', $aIn['cUserId'])) {
                CommonClass::alertMove('관리자 아이디는 영문 소문자·숫자·_ . 로 3~30자입니다.');
            }
            if ($aIn['cName'] === '' || mb_strlen($aIn['cName']) > 50) {
                CommonClass::alertMove('관리자 이름은 1~50자로 입력해 주세요.');
            }
            if ($aIn['cPass'] !== $aIn['cPass2']) {
                CommonClass::alertMove('비밀번호와 확인이 일치하지 않습니다.');
            }
            $cRule = CommonClass::checkPassRule( $aIn['cPass'] );
            if ($cRule !== '') {
                CommonClass::alertMove( $cRule );
            }

            // 로고 (선택)
            $cLogo = '';
            if (isset($_FILES['cLogoFile']) && $_FILES['cLogoFile']['error'] != UPLOAD_ERR_NO_FILE) {
                $aUp = CommonClass::uploadImage( $_FILES['cLogoFile'], $this->cRoot.'public/upload/logo/', 'logo' );
                if ($aUp['result'] !== true) {
                    CommonClass::alertMove( $aUp['msg'] );
                }
                $cLogo = $aUp['cFileName'];
            }

            $cErr = $oInstall->setupAdmin( $aIn['cUserId'], $aIn['cName'], $aIn['cPass'] );
            if ($cErr !== '') {
                CommonClass::alertMove( $cErr );
            }

            $oSetting = new SettingModel();
            $oSetting->setSetting( 'cCompanyName', $aIn['cCompanyName'] );
            $oSetting->setSetting( 'cMainColor', $aIn['cMainColor'] );
            if ($cLogo !== '') {
                $oSetting->setSetting( 'cLogoFile', $cLogo );
            }
        }

        // ---- 암호화 키 (이미 있으면 유지 : 다시 설치해도 기존 로그인 쿠키 유지) ----
        if (!is_file( $this->cConfigDir.'secret.php' )) {
            $cSecret = "<?php\n// 로그인 쿠키 암호화 키 (설치 마법사가 생성, 바꾸면 모든 사용자가 다시 로그인해야 함)\nreturn '".bin2hex( random_bytes(32) )."';\n";
            if (!$this->writeConfig( 'secret.php', $cSecret )) {
                CommonClass::alertMove('config/secret.php 를 저장하지 못했습니다. config 폴더 쓰기 권한을 확인하세요.');
            }
        }

        // ---- 설치 잠금 ----
        if (!$this->writeConfig( 'installed.lock', 'installed '.date('Y-m-d H:i:s')."\n" )) {
            CommonClass::alertMove('config/installed.lock 을 저장하지 못했습니다.');
        }

        @unlink( $this->cConfigDir.'install.token' );
        CommonClass::__deleteCookie('cInstallAuth');

        CommonClass::alertMove( '설치가 끝났습니다. 관리자 계정으로 로그인하세요.', '/member/login' );
    }

    /* =====================================================================
     * 내부 함수
     * ===================================================================== */

    /**
     * 환경 점검 목록 : [ 이름, 상태(ok / warn / fail), 설명 ]
     */
    protected function checkEnv() : Array
    {
        $aList = [];

        $aList[] = [ 'PHP 버전', version_compare(PHP_VERSION, '7.4.0', '>=') ? 'ok' : 'fail', PHP_VERSION.' (7.4 이상 필요, 8.x 권장)' ];

        foreach ([ 'mysqli' => 'DB 연결', 'mbstring' => '한글 처리', 'openssl' => '로그인 암호화', 'json' => '데이터 전송' ] As $cExt => $cDesc) {
            $aList[] = [ $cExt.' 확장', extension_loaded($cExt) ? 'ok' : 'fail', $cDesc ];
        }

        foreach ([ 'config/' => '설정 저장', 'files/' => '첨부·메신저 파일', 'public/upload/' => '로고·본문 이미지' ] As $cDir => $cDesc) {
            $bOk = is_dir( $this->cRoot.$cDir ) && is_writable( $this->cRoot.$cDir );
            $aList[] = [ $cDir.' 쓰기', $bOk ? 'ok' : 'fail', $cDesc ];
        }

        $nUpload = $this->toBytes( (string)ini_get('upload_max_filesize') );
        $aList[] = [ '업로드 용량', $nUpload >= 20 * 1048576 ? 'ok' : 'warn', 'upload_max_filesize = '.ini_get('upload_max_filesize').' (20M 이상 권장)' ];

        $aList[] = [ 'HTMLPurifier', class_exists('HTMLPurifier') ? 'ok' : 'warn', '게시판 서식 유지 (없으면 글자만 저장, composer install 필요)' ];

        return $aList;
    }

    /**
     * 설치 토큰 만들기 (없을 때만)
     */
    protected function makeToken() : void
    {
        if (!is_file( $this->cConfigDir.'install.token' ) && is_writable( $this->cConfigDir )) {
            $this->writeConfig( 'install.token', bin2hex( random_bytes(16) ) );
        }
    }

    protected function getToken() : String
    {
        $cToken = @file_get_contents( $this->cConfigDir.'install.token' );

        return is_string($cToken) ? trim($cToken) : '';
    }

    /**
     * 토큰 확인을 통과했는지 (쿠키의 서명 비교)
     */
    protected function isAuth() : bool
    {
        $cToken = $this->getToken();
        $cAuth  = CommonClass::__getCookie('cInstallAuth');

        return $cToken !== '' && is_string($cAuth) && hash_equals( hash_hmac('sha256', 'install-ok', $cToken), $cAuth );
    }

    protected function requireAuth() : void
    {
        if (!$this->isAuth()) {
            CommonClass::moveUrl('/install');
        }
    }

    /**
     * DB 단계가 끝났는지 (config/db.php 있음)
     */
    protected function requireDb() : void
    {
        if (!is_file( $this->cConfigDir.'db.php' )) {
            CommonClass::moveUrl('/install/db');
        }
    }

    protected function checkPost() : void
    {
        if ((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '') != 'POST' || !CommonClass::checkCsrf()) {
            CommonClass::alertMove('잘못된 요청입니다. 새로고침 후 다시 시도해 주세요.', '/install');
        }
    }

    /**
     * config/ 에 파일 저장 (임시 파일에 쓴 뒤 이름 바꾸기 → 중간에 끊겨도 반쪽 파일이 남지 않음)
     */
    protected function writeConfig( String $cName, String $cContent ) : bool
    {
        $cTmp = $this->cConfigDir.$cName.'.tmp';

        if (@file_put_contents( $cTmp, $cContent, LOCK_EX ) === false) {
            return false;
        }
        @chmod( $cTmp, 0640 );

        return @rename( $cTmp, $this->cConfigDir.$cName );
    }

    /**
     * php.ini 크기 값 → 바이트 ('20M' → 20971520)
     */
    protected function toBytes( String $cVal ) : int
    {
        $cVal = trim($cVal);
        $nNum = intval($cVal);

        switch (strtolower( substr($cVal, -1) )) {
            case 'g' : $nNum *= 1024;
            case 'm' : $nNum *= 1024;
            case 'k' : $nNum *= 1024;
        }

        return $nNum;
    }

    /**
     * 화면 출력 (단계별 화면을 하나의 틀에 넣음)
     */
    protected function render( String $cStep, Array $aValues ) : void
    {
        echo $this->oView->views( 'pc/install/index', $aValues + [ 'cStep' => $cStep ] );
    }

}
