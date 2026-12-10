<?php
// login_session_test.php 가 별도 프로세스로 실행하는 도우미 (컨트롤러가 exit 하므로)
// 인자 : 시나리오(login | password | check), 현재 DB 의 비밀번호 해시, 쿠키값(check 일 때)
require __DIR__.'/../../vendor/autoload.php';

use App\BaseController;
use App\TplViewClass;
use App\func\CommonClass;
use App\member\MemberController;
use App\member\MemberModel;
use App\mypage\MypageController;
use DB\MySQLiClass;

[ , $cScenario, $cHash ] = $argv;
// 윈도우 셸에서 $ 가 깨지지 않도록 : @파일, @b64:인코딩 형태 지원
if (strpos( $cHash, '@b64:' ) === 0) {
    $cHash = base64_decode( substr( $cHash, 5 ) );
}
else if ($cHash[0] === '@') {
    $cHash = file_get_contents( substr( $cHash, 1 ) );
}

$_SERVER['REQUEST_URI']    = '/';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
$_COOKIE['cCsrf'] = $_POST['_token'] = str_repeat( 'a', 32 );

register_shutdown_function(function () {
    $cOut = ob_get_clean();
    echo json_encode([ 'cCookie' => $_COOKIE['nUserNo'] ?? '', 'bLogin' => $GLOBALS['bLogin'] ?? null, 'cOut' => $cOut ]);
});
ob_start();

// 회원 번호 7, 비밀번호 해시만 바꿔 가며 쓰는 가짜 모델
function fakeMemberModel( string $cHash ) : MemberModel
{
    return new class($cHash) extends MemberModel {
        private $cHash;
        public function __construct( $cHash ) { $this->cHash = $cHash; }
        public function login( String $cUserId, String $cPass ) : Array { return [ 'result' => true, 'msg' => '', 'nUserNo' => 7 ]; }
        public function getPassHash( int $nIdx ) : String { return $this->cHash; }
        public function setPassword( int $nIdx, String $cPass, String $emPassChange ) : bool
        {
            $this->cHash = password_hash( $cPass, PASSWORD_DEFAULT );
            file_put_contents( 'php://stderr', $this->cHash );
            return true;
        }
    };
}

function controller( string $cClass, array $aProp )
{
    $oRef = new ReflectionClass( $cClass );
    $o    = $oRef->newInstanceWithoutConstructor();
    $o->viewClass = new TplViewClass();
    foreach ($aProp As $cName => $vVal) {
        $oProp = $oRef->getProperty( $cName );
        $oProp->setAccessible( true );
        $oProp->setValue( $o, $vVal );
    }
    return $o;
}

if ($cScenario === 'login') {
    $_POST['cUserId'] = 'hong';
    $_POST['cPass']   = 'pass';
    controller( MemberController::class, [ 'oMemberModel' => fakeMemberModel($cHash) ] )->loginProc();
}

if ($cScenario === 'password') {
    $_POST['cNowPass'] = 'oldpass';
    $_POST['cNewPass'] = $_POST['cNewPass2'] = 'newpass';
    $o = controller( MypageController::class, [ 'oMemberModel' => fakeMemberModel($cHash) ] );
    $o->viewClass->__setShareData( [ 'member' => [ 'nIdx' => 7, 'emPassChange' => 'N' ] ] );
    $o->passwordProc();
}

if ($cScenario === 'check') {
    // 실제 BaseController 가 쿠키를 판정 : DB 접속만 가짜
    $_COOKIE['nUserNo'] = $argv[3];
    $oFake = new class($cHash) {
        public $error = '';
        private $cHash;
        public function __construct( $cHash ) { $this->cHash = $cHash; }
        public function query( $sQuery )
        {
            $aRows = [];
            if (strpos( $sQuery, 'SELECT `cPass`' ) !== false) {
                $aRows = [ [ 'cPass' => $this->cHash ] ];
            }
            else if (strpos( $sQuery, '`TBL_MEMBER`' ) !== false) {
                $aRows = [ [ 'nIdx' => 7, 'emUse' => 'Y', 'emPassChange' => 'N', 'emLevel' => 'USER' ] ];
            }
            return new class($aRows) {
                private $aRows;
                public function __construct( $aRows ) { $this->aRows = $aRows; }
                public function fetch_assoc() { return array_shift( $this->aRows ); }
                public function close() {}
            };
        }
    };
    $oProp = ( new ReflectionClass( MySQLiClass::class ) )->getProperty('oConn');
    $oProp->setAccessible( true );
    $oProp->setValue( $oFake );

    $GLOBALS['bLogin'] = ( new BaseController() )->loginYN();
}
