<?php
// 캘린더 공개 범위 판정 테스트 : php tests/calendar/CalendarScopeTest.php
// CalendarModel 생성자는 DB 에 연결하지 않으므로 canView/canEdit 를 바로 부른다
require __DIR__.'/../../vendor/autoload.php';

use App\calendar\CalendarModel;
use App\func\DateUtil;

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

$o      = new CalendarModel();
$aKim   = [ 'nIdx' => 1, 'nDeptIdx' => 10, 'emLevel' => 'USER' ];
$aPark  = [ 'nIdx' => 3, 'nDeptIdx' => 20, 'emLevel' => 'USER' ];
$aAdmin = [ 'nIdx' => 9, 'nDeptIdx' => 30, 'emLevel' => 'ADMIN' ];

$aDept10    = [ 'emScope' => 'DEPT', 'nDeptIdx' => 10, 'nMemberIdx' => 1 ];
$aPersonKim = [ 'emScope' => 'PERSONAL', 'nDeptIdx' => 0, 'nMemberIdx' => 1 ];
$aCompany   = [ 'emScope' => 'COMPANY', 'nDeptIdx' => 0, 'nMemberIdx' => 9 ];

check('관리자 다른 부서 일정 보기',    $o->canView($aDept10, $aAdmin));
check('관리자 다른 부서 일정 수정',    $o->canEdit($aDept10, $aAdmin));
check('관리자도 남의 개인 일정 못 봄', !$o->canView($aPersonKim, $aAdmin));
check('같은 부서원 보기',             $o->canView($aDept10, $aKim));
check('다른 부서원 못 봄',            !$o->canView($aDept10, $aPark));
check('작성자 아닌 같은 부서원 수정 불가', !$o->canEdit($aDept10, [ 'nIdx' => 2, 'nDeptIdx' => 10, 'emLevel' => 'USER' ]));
check('전사 일정 모두 보기',          $o->canView($aCompany, $aPark));

// 날짜 도우미 (CalendarController 에서 옮긴 것)
check('isDate 정상',        DateUtil::isDate('2026-12-08'));
check('isDate 없는 날짜',   !DateUtil::isDate('2026-02-30'));
check('parseIso 날짜만',    DateUtil::parseIso('2026-12-08') === '2026-12-08 00:00:00');
check('parseIso 시간대 버림', DateUtil::parseIso('2026-12-08T10:30:00+09:00') === '2026-12-08 10:30:00');
check('parseIso 초 없음',   DateUtil::parseIso('2026-12-08T10:30') === '2026-12-08 10:30:00');
check('parseIso 이상한 값', DateUtil::parseIso('abc') === '');

echo $nFail > 0 ? "FAIL ({$nFail}/{$nTotal})\n" : "OK ({$nTotal}건)\n";
exit($nFail > 0 ? 1 : 0);
