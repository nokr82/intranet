<?php
// 게시판 투표 판정 테스트 : php tests/board/PollPolicyTest.php
require __DIR__.'/../../vendor/autoload.php';

use App\board\PollPolicy;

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

$dtNow = '2026-12-08 10:00:00';
$aRaw  = [ 'aPollItem' => [ ' 고깃집 ', '', '횟집' ] ];

// ---- 입력 ----
$a = PollPolicy::parseInput( $aRaw, null, $dtNow );
check('빈 칸 무시·앞뒤 공백 제거', $a['msg'] === '' && $a['items'] === [ '고깃집', '횟집' ]);
check('기본값 : 단일 선택·무기명·마감 없음', $a['emMulti'] === 'N' && $a['emAnonymous'] === 'Y' && $a['dtEnd'] === null);
$a = PollPolicy::parseInput( $aRaw + [ 'emPollMulti' => 'Y', 'emPollAnonymous' => 'N', 'cPollEndDate' => '2026-12-11', 'cPollEndTime' => '18:00' ], null, $dtNow );
check('복수·이름 공개·마감', $a['msg'] === '' && $a['emMulti'] === 'Y' && $a['emAnonymous'] === 'N' && $a['dtEnd'] === '2026-12-11 18:00:00');
check('후보 1개 거절', PollPolicy::parseInput([ 'aPollItem' => [ 'a', '' ] ], null, $dtNow)['msg'] !== '');
check('후보 11개 거절', PollPolicy::parseInput([ 'aPollItem' => range(1, 11) === [] ? [] : array_map('strval', range(1, 11)) ], null, $dtNow)['msg'] !== '');
check('후보 10개 허용', PollPolicy::parseInput([ 'aPollItem' => array_map('strval', range(1, 10)) ], null, $dtNow)['msg'] === '');
check('중복 후보 거절', PollPolicy::parseInput([ 'aPollItem' => [ 'a', ' a' ] ], null, $dtNow)['msg'] !== '');
check('101자 거절', PollPolicy::parseInput([ 'aPollItem' => [ str_repeat('가', 101), 'b' ] ], null, $dtNow)['msg'] !== '');
check('배열이 아닌 후보 거절', PollPolicy::parseInput([ 'aPollItem' => 'abc' ], null, $dtNow)['msg'] !== '');

// ---- 마감 일시 ----
check('지난 마감 거절', PollPolicy::parseEnd('2026-12-08', '09:00', null, $dtNow)['msg'] !== '');
check('날짜만 있으면 거절', PollPolicy::parseEnd('2026-12-09', '', null, $dtNow)['msg'] !== '');
check('없는 날짜 거절', PollPolicy::parseEnd('2026-02-30', '10:00', null, $dtNow)['msg'] !== '');
$a = PollPolicy::parseEnd('2026-12-01', '18:00', '2026-12-01 18:00:00', $dtNow);
check('저장돼 있던 지난 마감은 그대로 허용', $a['msg'] === '' && $a['dtEnd'] === '2026-12-01 18:00:00');

// ---- 마감 판정 ----
check('마감 없음 → 진행', !PollPolicy::isClosed([ 'dtEnd' => null, 'dtClose' => null ], $dtNow));
check('마감 시각 도달 → 마감', PollPolicy::isClosed([ 'dtEnd' => $dtNow, 'dtClose' => null ], $dtNow));
check('직접 마감', PollPolicy::isClosed([ 'dtEnd' => '2026-12-30 00:00:00', 'dtClose' => '2026-12-08 09:00:00' ], $dtNow));

// ---- 바뀌었는지 ----
$aPoll = [ 'emMulti' => 'N', 'emAnonymous' => 'Y', 'dtEnd' => null, 'dtClose' => null ];
$aSame = [ 'items' => [ 'a', 'b' ], 'emMulti' => 'N', 'emAnonymous' => 'Y', 'dtEnd' => null ];
check('같으면 true', PollPolicy::isSame($aPoll, [ 'a', 'b' ], $aSame));
check('후보 변경', !PollPolicy::isSame($aPoll, [ 'a', 'c' ], $aSame));
check('공개 방식 변경', !PollPolicy::isSame($aPoll, [ 'a', 'b' ], array_merge($aSame, [ 'emAnonymous' => 'N' ])));

// ---- 선택 ----
check('단일 1개', PollPolicy::checkChoice($aPoll, [ 1, 2 ], [ 1 ]) === '');
check('모두 해제(취소) 허용', PollPolicy::checkChoice($aPoll, [ 1, 2 ], []) === '');
check('단일에 2개 거절', PollPolicy::checkChoice($aPoll, [ 1, 2 ], [ 1, 2 ]) !== '');
check('복수 2개', PollPolicy::checkChoice([ 'emMulti' => 'Y' ], [ 1, 2 ], [ 1, 2 ]) === '');
check('다른 투표 후보 거절', PollPolicy::checkChoice($aPoll, [ 1, 2 ], [ 9 ]) !== '');

// ---- 집계 ----
$aItems = [ [ 'nIdx' => 1, 'cName' => 'a' ], [ 'nIdx' => 2, 'cName' => 'b' ] ];
$aVotes = [
    [ 'nItemIdx' => 1, 'nMemberIdx' => 7, 'cName' => '홍길동', 'cPosition' => '대리' ],
    [ 'nItemIdx' => 2, 'nMemberIdx' => 7, 'cName' => '홍길동', 'cPosition' => '대리' ],
    [ 'nItemIdx' => 1, 'nMemberIdx' => 8, 'cName' => '김철수', 'cPosition' => '' ],
];
$a = PollPolicy::summarize($aPoll, $aItems, $aVotes, 8);
check('득표수·참여 인원(사람 기준)', $a['items'][0]['nCnt'] === 2 && $a['items'][1]['nCnt'] === 1 && $a['nVoterCnt'] === 2);
check('내 선택 표시', $a['items'][0]['bMine'] === true && $a['items'][1]['bMine'] === false);
$cJson = json_encode($a, JSON_UNESCAPED_UNICODE);
check('무기명 : 이름이 결과에 없음', strpos($cJson, '홍길동') === false && strpos($cJson, '김철수') === false && strpos($cJson, 'nMemberIdx') === false);
$a = PollPolicy::summarize([ 'emAnonymous' => 'N' ], $aItems, $aVotes, 8);
check('공개 : 후보별 이름', $a['items'][0]['aVoters'] === [ '홍길동 대리', '김철수' ]);

echo $nFail > 0 ? "FAIL ({$nFail}/{$nTotal})\n" : "OK ({$nTotal}건)\n";
exit($nFail > 0 ? 1 : 0);
