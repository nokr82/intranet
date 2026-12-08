<?php
// 업무 모델 메서드 이름 충돌 테스트 : php tests/task/ModelNameTest.php
// DB\MySQLiClass 의 public 메서드를 재정의(이름 충돌)하면 PHP 8 에서 Fatal 이 되므로 막는다.
require __DIR__.'/../../vendor/autoload.php';

$nFail  = 0;
$nTotal = 0;

function check( String $cName, bool $bOk ) : void
{
    global $nFail, $nTotal;
    $nTotal++;
    if (!$bOk) {
        $nFail++;
        echo "FAIL : {$cName}\n";
    }
}

// 기본 DB 클래스의 public 메서드 (생성자 제외)
$aBase = [];
foreach (( new ReflectionClass( 'DB\MySQLiClass' ) )->getMethods( ReflectionMethod::IS_PUBLIC ) as $oM) {
    if ($oM->getName() !== '__construct') {
        $aBase[] = strtolower( $oM->getName() );
    }
}

// 업무·자원 예약·투표 모델 (폴더명 = 네임스페이스)
foreach (array_merge( glob( __DIR__.'/../../app/task/*Model.php' ), glob( __DIR__.'/../../app/resource/*Model.php' ), glob( __DIR__.'/../../app/board/Poll*Model.php' ) ) as $cFile) {
    $cClass = 'App\\'.basename( dirname( $cFile ) ).'\\'.basename( $cFile, '.php' );
    $oRef   = new ReflectionClass( $cClass );
    foreach ($oRef->getMethods() as $oM) {
        if ($oM->getDeclaringClass()->getName() !== $oRef->getName()) {
            continue;
        }
        check( $cClass.'::'.$oM->getName().' 가 MySQLiClass 메서드와 이름이 충돌', !in_array( strtolower( $oM->getName() ), $aBase, true ) );
    }
}

if ($nFail > 0) {
    echo "FAILED ({$nFail}/{$nTotal})\n";
    exit( 1 );
}
echo "OK ({$nTotal}건)\n";
