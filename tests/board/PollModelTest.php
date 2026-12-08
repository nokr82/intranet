<?php
// 투표 저장 흐름 테스트 (DB 호출만 가짜) : php tests/board/PollModelTest.php
require __DIR__.'/../../vendor/autoload.php';

use App\board\PollModel;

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

Class FakePollModel extends PollModel
{
    public $vPoll = [ 'nIdx' => 5, 'emMulti' => 'N', 'emAnonymous' => 'Y', 'dtEnd' => null, 'dtClose' => null ];
    public $nVote = 0;
    public $aLog  = [];

    public function connection()             { return $this; }
    public function transBegin()             { $this->aLog[] = 'begin'; }
    public function transCommit()            { $this->aLog[] = 'commit'; }
    public function transRollback()          { $this->aLog[] = 'rollback'; }
    public function getRow( $sQuery )        { return strpos($sQuery, 'COUNT(') !== false ? [ 'nCnt' => $this->nVote ] : $this->vPoll; }
    public function getAll( $sQuery )        { return [ [ 'nIdx' => 1, 'cName' => 'a' ], [ 'nIdx' => 2, 'cName' => 'b' ] ]; }
    public function getLastNo()              { return 9; }
    public function insert( $cTableName='', $aData=[] ) { $this->aLog[] = 'insert '.$cTableName; return true; }
    public function remove( $cTableName='', $aData=[] ) { $this->aLog[] = 'remove '.$cTableName; return true; }
    public function update( $cTableName='', $aData=[] ) { $this->aLog[] = 'update '.$cTableName; return true; }
}

$dtNow = '2026-12-08 10:00:00';
$aNew  = [ 'items' => [ 'a', 'c' ], 'emMulti' => 'N', 'emAnonymous' => 'Y', 'dtEnd' => null ];
$aSame = [ 'items' => [ 'a', 'b' ] ] + $aNew;
$aOnly = [ 'begin', 'rollback' ];

// 투표 시작 후에는 후보 변경·삭제 불가
$o = new FakePollModel(); $o->nVote = 1;
check('표가 있으면 후보 변경 거절', $o->savePoll(1, $aNew)['result'] === false && $o->aLog === $aOnly);
$o = new FakePollModel(); $o->nVote = 1;
check('표가 있으면 투표 제거 거절', $o->savePoll(1, null)['result'] === false && $o->aLog === $aOnly);
$o = new FakePollModel(); $o->nVote = 1;
check('내용이 그대로면 통과', $o->savePoll(1, $aSame)['result'] === true && $o->aLog === [ 'begin', 'commit' ]);

// 표가 없으면 교체
$o = new FakePollModel();
check('표 없으면 교체', $o->savePoll(1, $aNew)['result'] === true
    && $o->aLog === [ 'begin', 'remove TBL_BOARD_POLL_ITEM', 'remove TBL_BOARD_POLL', 'insert TBL_BOARD_POLL', 'insert TBL_BOARD_POLL_ITEM', 'insert TBL_BOARD_POLL_ITEM', 'commit' ]);

// 투표
$o = new FakePollModel();
check('투표 : 내 표 지우고 다시 저장', $o->vote(5, 7, [ 2 ], $dtNow)['result'] === true
    && $o->aLog === [ 'begin', 'remove TBL_BOARD_POLL_VOTE', 'insert TBL_BOARD_POLL_VOTE', 'commit' ]);
$o = new FakePollModel(); $o->vPoll['dtClose'] = $dtNow;
check('마감 후 투표 거절', $o->vote(5, 7, [ 2 ], $dtNow)['result'] === false && $o->aLog === $aOnly);
$o = new FakePollModel();
check('다른 후보 번호 거절', $o->vote(5, 7, [ 99 ], $dtNow)['result'] === false && $o->aLog === $aOnly);
$o = new FakePollModel(); $o->vPoll = null;
check('없는 투표 거절', $o->vote(5, 7, [ 1 ], $dtNow)['result'] === false && $o->aLog === $aOnly);

// 마감 일시
$o = new FakePollModel(); $o->vPoll['dtClose'] = $dtNow;
check('마감된 투표는 일시 변경 거절', $o->saveEnd(5, '2026-12-20 10:00:00', $dtNow)['result'] === false);
$o = new FakePollModel();
check('진행 중이면 일시 변경', $o->saveEnd(5, '2026-12-20 10:00:00', $dtNow)['result'] === true && in_array('update TBL_BOARD_POLL', $o->aLog, true));

echo $nFail > 0 ? "FAIL ({$nFail}/{$nTotal})\n" : "OK ({$nTotal}건)\n";
exit($nFail > 0 ? 1 : 0);
