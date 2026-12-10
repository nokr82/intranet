<?php
// 로그인 후 돌아갈 주소는 내부 경로만 : php tests/member/safe_ret_test.php
require __DIR__.'/../bootstrap.php';

use App\member\MemberController;

$oRef = new ReflectionClass( MemberController::class );
$oFn  = $oRef->getMethod('getSafeRet');
$oFn->setAccessible( true );
$oController = $oRef->newInstanceWithoutConstructor();

function safeRet( $cRet ) : string
{
    global $oFn, $oController;
    $_GET['ret'] = $cRet;
    return $oFn->invoke( $oController );
}

t_eq( safeRet('/board/view?nIdx=3'), '/board/view?nIdx=3', '내부 경로는 그대로' );
t_eq( safeRet('//evil.example'), '/', '// 로 시작하면 차단' );
t_eq( safeRet('https://evil.example'), '/', '절대 주소 차단' );
t_eq( safeRet("/\t/evil.example"), '/', '탭이 끼면 차단 (브라우저가 탭을 지움)' );
t_eq( safeRet("/\n/evil.example"), '/', '줄바꿈이 끼면 차단' );
t_eq( safeRet("/\r/evil.example"), '/', '캐리지리턴이 끼면 차단' );
