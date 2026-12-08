<?php
// 자원 예약 시간·겹침·권한 판정 테스트 : php tests/resource/ResourcePolicyTest.php
require __DIR__.'/../../vendor/autoload.php';

use App\resource\ResourcePolicy;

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

$dtNow = '2026-12-08 10:05:00';

// ---- 겹침 ----
check('맞닿음 허용',  !ResourcePolicy::isOverlap('2026-12-08 10:00:00', '2026-12-08 11:00:00', '2026-12-08 11:00:00', '2026-12-08 12:00:00'));
check('맞닿음 허용(앞)', !ResourcePolicy::isOverlap('2026-12-08 11:00:00', '2026-12-08 12:00:00', '2026-12-08 10:00:00', '2026-12-08 11:00:00'));
check('걸침 거절',     ResourcePolicy::isOverlap('2026-12-08 10:00:00', '2026-12-08 11:00:00', '2026-12-08 10:59:00', '2026-12-08 11:30:00'));
check('포함 거절',     ResourcePolicy::isOverlap('2026-12-08 09:00:00', '2026-12-08 12:00:00', '2026-12-08 10:00:00', '2026-12-08 10:30:00'));

// ---- findConflict : 취소된 것·자기 자신 무시, 겹치면 그 행 ----
$aList = [
    [ 'nIdx' => 1, 'emDel' => 'Y', 'dtStart' => '2026-12-08 10:00:00', 'dtEnd' => '2026-12-08 11:00:00' ],
    [ 'nIdx' => 2, 'emDel' => 'N', 'dtStart' => '2026-12-08 10:00:00', 'dtEnd' => '2026-12-08 11:00:00' ],
];
$aHit = ResourcePolicy::findConflict( $aList, '2026-12-08 10:30:00', '2026-12-08 11:30:00', 0 );
check('취소 무시·겹침 찾음', is_array($aHit) && $aHit['nIdx'] === 2);
check('자기 자신 제외',      ResourcePolicy::findConflict( $aList, '2026-12-08 10:30:00', '2026-12-08 11:30:00', 2 ) === null);
check('겹침 없음',          ResourcePolicy::findConflict( $aList, '2026-12-08 11:00:00', '2026-12-08 11:30:00', 0 ) === null);

// ---- 겹침 문구 ----
check('겹침 문구', ResourcePolicy::conflictMessage([ 'dtStart' => '2026-12-08 10:00:00', 'dtEnd' => '2026-12-08 11:00:00', 'cName' => '홍길동', 'cTitle' => '영업팀 주간회의' ])
                   === '이미 예약됨: 12/08 10:00~11:00 홍길동 (영업팀 주간회의)');
check('겹침 문구(여러 날)', ResourcePolicy::conflictMessage([ 'dtStart' => '2026-12-08 10:00:00', 'dtEnd' => '2026-12-09 18:00:00', 'cName' => '홍길동', 'cTitle' => '출장' ])
                   === '이미 예약됨: 12/08 10:00~12/09 18:00 홍길동 (출장)');

// ---- 새 예약 ----
check('30분 전 시작 허용', ResourcePolicy::checkNew('2026-12-08 09:35:00', '2026-12-08 11:00:00', $dtNow) === '');
check('31분 전 시작 거절', ResourcePolicy::checkNew('2026-12-08 09:34:00', '2026-12-08 11:00:00', $dtNow) !== '');
check('10분 허용',         ResourcePolicy::checkNew('2026-12-08 11:00:00', '2026-12-08 11:10:00', $dtNow) === '');
check('9분 거절',          ResourcePolicy::checkNew('2026-12-08 11:00:00', '2026-12-08 11:09:00', $dtNow) !== '');
check('14일 허용',         ResourcePolicy::checkNew('2026-12-09 00:00:00', '2026-12-23 00:00:00', $dtNow) === '');
check('14일 초과 거절',    ResourcePolicy::checkNew('2026-12-09 00:00:00', '2026-12-23 00:01:00', $dtNow) !== '');
check('이미 끝난 새 예약 거절', ResourcePolicy::checkNew('2026-12-08 09:40:00', '2026-12-08 10:00:00', $dtNow) !== '');
check('종료가 지금인 새 예약 거절', ResourcePolicy::checkNew('2026-12-08 09:50:00', '2026-12-08 10:05:00', $dtNow) !== '');
check('종료가 시작 이전 거절',ResourcePolicy::checkNew('2026-12-08 12:00:00', '2026-12-08 11:00:00', $dtNow) !== '');

// ---- 상태별 변경 ----
$aOngoing = [ 'dtStart' => '2026-12-08 10:00:00', 'dtEnd' => '2026-12-08 11:00:00' ];
check('진행 중 상태',            ResourcePolicy::stateOf($aOngoing, $dtNow) === 'ONGOING');
check('시작 전 상태',            ResourcePolicy::stateOf([ 'dtStart' => '2026-12-08 13:00:00', 'dtEnd' => '2026-12-08 14:00:00' ], $dtNow) === 'BEFORE');
check('진행 중 연장 허용',        ResourcePolicy::checkChange($aOngoing, '2026-12-08 10:00:00', '2026-12-08 12:00:00', $dtNow) === '');
check('진행 중 시작 변경 거절',    ResourcePolicy::checkChange($aOngoing, '2026-12-08 10:30:00', '2026-12-08 12:00:00', $dtNow) !== '');
check('진행 중 종료를 과거로 거절', ResourcePolicy::checkChange($aOngoing, '2026-12-08 10:00:00', '2026-12-08 10:05:00', $dtNow) !== '');
$aEnded = [ 'dtStart' => '2026-12-08 08:00:00', 'dtEnd' => '2026-12-08 09:00:00' ];
check('끝난 예약 거절',           ResourcePolicy::checkChange($aEnded, '2026-12-08 08:00:00', '2026-12-08 09:30:00', $dtNow) !== '');
check('시작 전 과거로 이동 거절',  ResourcePolicy::checkChange([ 'dtStart' => '2026-12-08 13:00:00', 'dtEnd' => '2026-12-08 14:00:00' ], '2026-12-08 08:00:00', '2026-12-08 09:00:00', $dtNow) !== '');
check('시작 전 이동 허용',         ResourcePolicy::checkChange([ 'dtStart' => '2026-12-08 13:00:00', 'dtEnd' => '2026-12-08 14:00:00' ], '2026-12-08 15:00:00', '2026-12-08 16:00:00', $dtNow) === '');
check('정각은 끝남',              ResourcePolicy::stateOf([ 'dtStart' => '2026-12-08 09:00:00', 'dtEnd' => '2026-12-08 10:05:00' ], $dtNow) === 'ENDED');

// ---- 지금 종료 ----
check('지금 종료 올림', ResourcePolicy::endNow('2026-12-08 10:05:01') === '2026-12-08 10:06:00');
check('지금 종료 정각', ResourcePolicy::endNow('2026-12-08 10:05:00') === '2026-12-08 10:05:00');

// ---- 권한 ----
$aB = [ 'nMemberIdx' => 1, 'emDel' => 'N' ];
check('본인 수정',     ResourcePolicy::canEdit($aB, [ 'nIdx' => 1, 'emLevel' => 'USER' ]));
check('남 수정 불가',   !ResourcePolicy::canEdit($aB, [ 'nIdx' => 2, 'emLevel' => 'USER' ]));
check('관리자 수정',    ResourcePolicy::canEdit($aB, [ 'nIdx' => 9, 'emLevel' => 'ADMIN' ]));
check('취소된 건 불가', !ResourcePolicy::canEdit([ 'nMemberIdx' => 1, 'emDel' => 'Y' ], [ 'nIdx' => 1, 'emLevel' => 'USER' ]));

echo $nFail > 0 ? "FAIL ({$nFail}/{$nTotal})\n" : "OK ({$nTotal}건)\n";
exit($nFail > 0 ? 1 : 0);
