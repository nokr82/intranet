<?php
// 비밀번호가 바뀌면 기존 로그인은 끊겨야 함 : php tests/member/login_session_test.php
require __DIR__.'/../bootstrap.php';

use App\func\CommonClass;

if (CommonClass::getConfig('site')['cSecretKey'] === '') {
    echo "  건너뜀 : config/secret.php 가 없어 로그인 쿠키를 만들 수 없음\n";
    return;
}

// 도우미 실행 → [ 결과 JSON, 표준 오류 ]
function runSession( array $aArg ) : array
{
    // 배열 형태 : 셸을 거치지 않아 윈도우 따옴표 문제가 없음
    $aCmd  = array_merge( [ PHP_BINARY, __DIR__.'/session_runner.php' ], $aArg );
    $oProc = proc_open( $aCmd, [ 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ], $aPipe );
    $cOut  = stream_get_contents( $aPipe[1] );
    $cErr  = stream_get_contents( $aPipe[2] );
    proc_close( $oProc );
    return [ (array)json_decode( $cOut, true ), $cErr ];
}

// bcrypt 해시의 $ 는 윈도우 셸에서 문제없는 임의 문자열로 대체
$cOldHash = 'old-hash-value';

[ $aLogin ] = runSession([ 'login', $cOldHash ]);
t_true( ($aLogin['cCookie'] ?? '') !== '', '로그인하면 쿠키 발급' );

[ $aSame ] = runSession([ 'check', $cOldHash, $aLogin['cCookie'] ]);
t_eq( $aSame['bLogin'], true, '비밀번호가 그대로면 로그인 유지' );

[ $aChanged ] = runSession([ 'check', 'new-hash-value', $aLogin['cCookie'] ]);
t_eq( $aChanged['bLogin'], false, '비밀번호가 바뀌면(초기화 포함) 기존 쿠키 무효' );

// 쿠키 형식이 바뀌기 전의 쿠키(회원번호|만료)는 다시 로그인
[ $aLegacy ] = runSession([ 'check', $cOldHash, CommonClass::opensslEncrypt2( '7|'.(time() + 600) ) ]);
t_eq( $aLegacy['bLogin'], false, '이전 형식 쿠키는 무효' );

// 본인이 비밀번호를 바꾸면 지금 브라우저는 새 쿠키로 계속 로그인
$cRealHash = password_hash( 'oldpass', PASSWORD_DEFAULT );
file_put_contents( $cHashFile = tempnam( sys_get_temp_dir(), 'h' ), $cRealHash );
[ $aPass, $cNewHash ] = runSession([ 'password', '@'.$cHashFile ]);
unlink( $cHashFile );
t_true( ($aPass['cCookie'] ?? '') !== '', '비밀번호 변경 후 쿠키 재발급' );
[ $aAfter ] = runSession([ 'check', '@b64:'.base64_encode( $cNewHash ), $aPass['cCookie'] ?? '' ]);
t_eq( $aAfter['bLogin'], true, '재발급한 쿠키는 새 비밀번호에서 유효' );
