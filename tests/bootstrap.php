<?php
// 테스트 공통 도구 : 외부 라이브러리 없이 단순 단정 함수만 제공
require_once __DIR__.'/../vendor/autoload.php';

$GLOBALS['nTestFail'] = 0;
$GLOBALS['nTestPass'] = 0;

function t_eq( $actual, $expected, string $cMsg ) : void
{
    if ($actual === $expected) {
        $GLOBALS['nTestPass']++;
        echo "  PASS  {$cMsg}\n";
        return;
    }
    $GLOBALS['nTestFail']++;
    echo "  FAIL  {$cMsg}\n        기대값: ".var_export($expected, true)."\n        실제값: ".var_export($actual, true)."\n";
}

function t_true( $bVal, string $cMsg ) : void
{
    t_eq( (bool)$bVal, true, $cMsg );
}

// 스크립트 종료 시 실패가 있으면 비정상 종료 코드
register_shutdown_function(function () {
    echo "  결과: 통과 {$GLOBALS['nTestPass']} / 실패 {$GLOBALS['nTestFail']}\n";
    if ($GLOBALS['nTestFail'] > 0) {
        exit(1);
    }
});
