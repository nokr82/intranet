<?php
// 자원 삭제·사용 중지 조건 테스트 : php tests/resource/ResourceDeleteTest.php
// DB 호출만 가짜로 바꿔서 "잠금 → 남은 예약 확인 → 반영/되돌리기" 흐름을 확인한다
require __DIR__.'/../../vendor/autoload.php';

use App\resource\ResourceModel;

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

Class FakeResourceModel extends ResourceModel
{
    public $vResource = [ 'nIdx' => 1 ];   // 잠금 조회 결과
    public $vCount    = [ 'nCnt' => 0 ];   // 남은 예약 수 조회 결과 ('' = 조회 실패)
    public $aLog      = [];

    public function connection()                    { return $this; }
    public function escapeString( $cString )        { return $cString; }
    public function transBegin()                    { $this->aLog[] = 'begin'; }
    public function transCommit()                   { $this->aLog[] = 'commit'; }
    public function transRollback()                 { $this->aLog[] = 'rollback'; }
    public function getRow( $sQuery )               { return strpos($sQuery, 'FOR UPDATE') !== false ? $this->vResource : $this->vCount; }
    public function update( $cTableName='', $aData=[] ) { $this->aLog[] = 'update '.$cTableName; return true; }
    public function remove( $cTableName='', $aData=[] ) { $this->aLog[] = 'remove '.$cTableName; return true; }
}

$dtNow = '2026-12-08 10:00:00';

// 남은 예약 없음 → 자원만 삭제 (지난 예약 기록은 남김)
$o = new FakeResourceModel();
$a = $o->deleteLocked( 1, $dtNow );
check('삭제 성공', $a['result'] === true);
check('자원 행만 삭제하고 커밋', $o->aLog === [ 'begin', 'remove TBL_RESOURCE', 'commit' ]);

// 남은 예약 있음 → 거절
$o = new FakeResourceModel();
$o->vCount = [ 'nCnt' => 2 ];
$a = $o->deleteLocked( 1, $dtNow );
check('남은 예약 있으면 거절', $a['result'] === false && strpos($a['msg'], '남은 예약 2건') !== false && strpos($a['msg'], '삭제') !== false);
check('거절 시 삭제 없이 되돌림', $o->aLog === [ 'begin', 'rollback' ]);

// 남은 예약 조회 실패 → 삭제하지 않음
$o = new FakeResourceModel();
$o->vCount = '';
check('조회 실패하면 거절', $o->deleteLocked( 1, $dtNow )['result'] === false && $o->aLog === [ 'begin', 'rollback' ]);

// 없는 자원
$o = new FakeResourceModel();
$o->vResource = null;
$a = $o->deleteLocked( 99, $dtNow );
check('없는 자원', $a['result'] === false && $a['msg'] === '없는 자원입니다.' && $o->aLog === [ 'begin', 'rollback' ]);

// 사용 중지도 같은 규칙 (기존 동작 유지)
$o = new FakeResourceModel();
$o->vCount = [ 'nCnt' => 1 ];
$a = $o->disableLocked( 1, [ 'cName' => 'a' ], $dtNow );
check('중지도 남은 예약 있으면 거절', $a['result'] === false && strpos($a['msg'], '사용 중지') !== false);
$o = new FakeResourceModel();
check('중지 성공', $o->disableLocked( 1, [ 'cName' => 'a' ], $dtNow )['result'] === true && $o->aLog === [ 'begin', 'update TBL_RESOURCE', 'commit' ]);

echo $nFail > 0 ? "FAIL ({$nFail}/{$nTotal})\n" : "OK ({$nTotal}건)\n";
exit($nFail > 0 ? 1 : 0);
