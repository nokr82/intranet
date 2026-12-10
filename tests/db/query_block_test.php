<?php
// 평범한 글에 감시 단어가 들어 있어도 쿼리는 실행돼야 함 : php tests/db/query_block_test.php
require __DIR__.'/../bootstrap.php';

use DB\MySQLiClass;

// 실제 DB 대신 받은 쿼리만 기록하는 가짜 접속
$oFake = new class {
    public $aQuery = [];
    public $error  = '';
    public function query( $sQuery ) { $this->aQuery[] = $sQuery; return true; }
};

$oRef  = new ReflectionClass( MySQLiClass::class );
$oProp = $oRef->getProperty('oConn');
$oProp->setAccessible( true );
$oProp->setValue( $oFake );
$oDB = $oRef->newInstanceWithoutConstructor();

foreach ([
    'PHP version(8.1) 업그레이드 안내',
    '문자 인코딩은 ASCII 입니다',
    'DELT(변화량) 계산',
    '서버가 sleep(1) 중',
    'information_schema 조회 방법',
    'CSS 주석 /**/ 사용법',
] As $cText) {
    t_eq( $oDB->query( "INSERT INTO `T` (`c`) VALUES ('{$cText}')" ), true, "저장 쿼리 실행 : {$cText}" );
}
t_eq( count( $oFake->aQuery ), 6, '쿼리가 DB 까지 전달됨' );
