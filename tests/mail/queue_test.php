<?php
// 계정 요청 큐 쓰기 테스트 (임시 폴더 사용)
require __DIR__.'/../bootstrap.php';

use App\mail\MailQueue;

$cTmp = sys_get_temp_dir().'/mq_'.bin2hex(random_bytes(4));
mkdir($cTmp);

$q = new MailQueue($cTmp);
t_true( $q->request('add', 'hong@devhong.shop'), 'add 요청' );
$aF = glob($cTmp.'/*.json');
t_eq( count($aF), 1, '파일 1개' );
t_eq( json_decode(file_get_contents($aF[0]), true), ['action'=>'add','email'=>'hong@devhong.shop'], '내용' );
t_eq( count(glob($cTmp.'/*.tmp')), 0, '임시 파일 안 남음' );
t_true( preg_match('/^\d{14}_\d{6}_[0-9a-f]{8}\.json$/', basename($aF[0])) === 1, '파일명 형식 (YmdHis_마이크로초_랜덤)' );
t_true( !$q->request('drop', 'hong@devhong.shop'), '모르는 동작 거부' );
t_true( !$q->request('add', "a@b.c\nrm"), '개행 거부' );
t_true( !$q->request('add', 'not-an-email'), '이메일 형식 아님 거부' );
t_true( $q->request('del', 'hong@devhong.shop'), 'del 요청' );
t_eq( count(glob($cTmp.'/*.json')), 2, '거부된 요청은 파일을 만들지 않음' );

// 같은 초 안에서 del·add 를 번갈아 여러 번 → 파일 이름 글자순 = 만든 순서 (cron 이 이 순서로 처리)
$cTmp2 = $cTmp.'/order';
$q2 = new MailQueue($cTmp2);
$aWant = [];
for ($i = 0; $i < 40; $i++) {
    $cAct = $i % 2 ? 'add' : 'del';
    $q2->request($cAct, 'u'.$i.'@devhong.shop');
    $aWant[] = $cAct.' u'.$i.'@devhong.shop';
}
$aNames = array_map('basename', glob($cTmp2.'/*.json'));
sort($aNames, SORT_STRING);
$aGot = [];
foreach ($aNames as $cN) {
    $aJ = json_decode(file_get_contents($cTmp2.'/'.$cN), true);
    $aGot[] = $aJ['action'].' '.$aJ['email'];
}
t_eq( $aGot, $aWant, '글자순 정렬 = 요청 순서 (40건 연속)' );
t_eq( count(array_unique(array_map(function ($c) { return substr($c, 0, 21); }, $aNames))), 40, '시각 부분(YmdHis_마이크로초)이 모두 다름' );
array_map('unlink', glob($cTmp2.'/*'));
rmdir($cTmp2);
t_true( MailQueue::defaultDir() !== '', '기본 폴더' );

array_map('unlink', glob($cTmp.'/*'));
rmdir($cTmp);
