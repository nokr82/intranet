<?php
// 업무 권한·지연 판정 테스트 : php tests/task/TaskPolicyTest.php
require __DIR__.'/../../vendor/autoload.php';

use App\task\TaskPolicy;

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

// 회원
$aKim    = [ 'nIdx' => 1, 'nDeptIdx' => 10, 'emLevel' => 'USER' ];
$aLee    = [ 'nIdx' => 2, 'nDeptIdx' => 10, 'emLevel' => 'USER' ];
$aPark   = [ 'nIdx' => 3, 'nDeptIdx' => 20, 'emLevel' => 'USER' ];
$aAdmin  = [ 'nIdx' => 9, 'nDeptIdx' => 30, 'emLevel' => 'ADMIN' ];
$aNoDept = [ 'nIdx' => 4, 'nDeptIdx' => 0,  'emLevel' => 'USER' ];
$aNoDept2 = [ 'nIdx' => 6, 'nDeptIdx' => 0, 'emLevel' => 'USER' ];

// 업무 기본값 (개인, 나만 보기)
$aBase = [
    'nIdx' => 100, 'nMemberIdx' => 1, 'nAssignIdx' => 1, 'nAssignDeptIdx' => 10,
    'nProjectIdx' => 0, 'emShare' => 'N', 'emDel' => 'N', 'emStatus' => 'TODO', 'dDue' => null,
    'emProjectScope' => null, 'nProjectDeptIdx' => null, 'emProjectDel' => null,
];

$aPrivKim  = $aBase;
$aShareKim = array_merge( $aBase, [ 'emShare' => 'Y' ] );
$aDeptTask = array_merge( $aBase, [
    'nProjectIdx' => 5, 'nMemberIdx' => 2, 'nAssignIdx' => 1, 'nAssignDeptIdx' => 10,
    'emProjectScope' => 'DEPT', 'nProjectDeptIdx' => 10, 'emProjectDel' => 'N',
] );
$aCompTask = array_merge( $aBase, [
    'nProjectIdx' => 6, 'nMemberIdx' => 1, 'nAssignIdx' => 1,
    'emProjectScope' => 'COMPANY', 'nProjectDeptIdx' => 0, 'emProjectDel' => 'N',
] );
$aDelPjTask = array_merge( $aCompTask, [ 'emProjectDel' => 'Y' ] );
$aDeptPj    = [ 'nIdx' => 5, 'nMemberIdx' => 2, 'emScope' => 'DEPT', 'nDeptIdx' => 10, 'emDel' => 'N' ];

// 나만 보기 개인 할 일 (김 작성)
check('개인-본인 열람',          TaskPolicy::canView($aPrivKim, $aKim));
check('개인-같은부서 불가',      !TaskPolicy::canView($aPrivKim, $aLee));
check('개인-관리자도 불가',      !TaskPolicy::canView($aPrivKim, $aAdmin));
check('개인-요약 제외',          !TaskPolicy::canSummary($aPrivKim));
check('개인-남이 상태변경 불가', !TaskPolicy::canMove($aPrivKim, $aAdmin));
// 부서 공개 개인 할 일 (김, 부서 10)
check('공개-같은부서 열람',      TaskPolicy::canView($aShareKim, $aLee));
check('공개-다른부서 불가',      !TaskPolicy::canView($aShareKim, $aPark));
check('공개-관리자 열람',        TaskPolicy::canView($aShareKim, $aAdmin));
check('공개-요약 포함',          TaskPolicy::canSummary($aShareKim));
check('공개-같은부서도 상태변경 불가', !TaskPolicy::canMove($aShareKim, $aLee));
// 부서 10 의 부서 프로젝트 업무 (작성 이, 담당 김)
check('부서PJ-같은부서 드래그',  TaskPolicy::canMove($aDeptTask, $aLee));
check('부서PJ-다른부서 열람불가', !TaskPolicy::canView($aDeptTask, $aPark));
check('부서PJ-다른부서 요약가능', TaskPolicy::canSummary($aDeptTask));
check('부서PJ-다른부서 첨부불가', !TaskPolicy::canAttach($aDeptTask, $aPark));
check('부서PJ-담당자 내용수정',  TaskPolicy::canEdit($aDeptTask, $aKim));
check('부서PJ-담당자 삭제불가',  !TaskPolicy::canDelete($aDeptTask, $aKim));
check('부서PJ-부서없는직원 불가', !TaskPolicy::canView($aDeptTask, $aNoDept));
// 전사 프로젝트 업무
check('전사PJ-다른부서 드래그',  TaskPolicy::canMove($aCompTask, $aPark));
check('전사PJ-다른부서 내용수정불가', !TaskPolicy::canEdit($aCompTask, $aPark));
check('전사PJ-다른부서 첨부가능', TaskPolicy::canAttach($aCompTask, $aPark));
// 삭제된 프로젝트의 업무
check('삭제PJ-열람불가',         !TaskPolicy::canView($aDelPjTask, $aAdmin));
check('삭제PJ-요약제외',         !TaskPolicy::canSummary($aDelPjTask));
// 프로젝트 관리
check('PJ관리-만든사람',         TaskPolicy::canManageProject($aDeptPj, $aLee));
check('PJ관리-같은부서원 불가',  !TaskPolicy::canManageProject($aDeptPj, $aKim));
check('PJ관리-관리자',           TaskPolicy::canManageProject($aDeptPj, $aAdmin));
// 첨부·댓글 삭제
check('첨부삭제-올린사람',       TaskPolicy::canDeleteFile($aCompTask, ['nMemberIdx' => 3], $aPark));
check('첨부삭제-제3자 불가',     !TaskPolicy::canDeleteFile($aCompTask, ['nMemberIdx' => 1], $aPark));
check('댓글삭제-제3자 불가',     !TaskPolicy::canDeleteComment($aCompTask, ['nMemberIdx' => 1], $aPark));
// 지연 (오늘 2026-12-04)
check('지연-어제 진행중',        TaskPolicy::isOverdue(['emStatus'=>'DOING','dDue'=>'2026-12-03'], '2026-12-04'));
check('지연-오늘은 아님',        !TaskPolicy::isOverdue(['emStatus'=>'TODO','dDue'=>'2026-12-04'], '2026-12-04'));
check('지연-보류 아님',          !TaskPolicy::isOverdue(['emStatus'=>'HOLD','dDue'=>'2026-12-01'], '2026-12-04'));
check('지연-완료 아님',          !TaskPolicy::isOverdue(['emStatus'=>'DONE','dDue'=>'2026-12-01'], '2026-12-04'));
check('지연-마감없음 아님',      !TaskPolicy::isOverdue(['emStatus'=>'TODO','dDue'=>null], '2026-12-04'));

// 추가 확인 (판정 보완)
check('부서0 PJ-부서없는직원 불가', !TaskPolicy::canViewProject(['nIdx'=>5,'nMemberIdx'=>4,'emScope'=>'DEPT','nDeptIdx'=>0,'emDel'=>'N'], $aNoDept));
check('부서0 PJ-부서없는직원 편집불가', !TaskPolicy::canEditProject(['nIdx'=>5,'nMemberIdx'=>4,'emScope'=>'DEPT','nDeptIdx'=>0,'emDel'=>'N'], $aNoDept));
check('부서0 PJ-관리자 열람', TaskPolicy::canViewProject(['nIdx'=>5,'nMemberIdx'=>4,'emScope'=>'DEPT','nDeptIdx'=>0,'emDel'=>'N'], $aAdmin));
$aShareNoDept = array_merge( $aBase, [ 'nMemberIdx' => 4, 'nAssignIdx' => 4, 'nAssignDeptIdx' => 0, 'emShare' => 'Y' ] );
check('공개-부서없는 작성자, 부서없는 다른직원 불가', !TaskPolicy::canView($aShareNoDept, $aNoDept2));
check('공개-부서없는 작성자 본인 열람', TaskPolicy::canView($aShareNoDept, $aNoDept));
check('삭제된 업무 열람불가', !TaskPolicy::canView(array_merge($aShareKim, ['emDel'=>'Y']), $aKim));
check('삭제된 PJ 관리불가', !TaskPolicy::canManageProject(array_merge($aDeptPj, ['emDel'=>'Y']), $aAdmin));
check('projectOf 개인은 null', TaskPolicy::projectOf($aPrivKim) === null);
check('projectOf 프로젝트', TaskPolicy::projectOf($aDeptTask) === ['nIdx'=>5,'emScope'=>'DEPT','nDeptIdx'=>10,'emDel'=>'N']);
check('isPrivate 나만 보기', TaskPolicy::isPrivate($aPrivKim) && !TaskPolicy::isPrivate($aShareKim) && !TaskPolicy::isPrivate($aDeptTask));
check('개인 본인 내용수정', TaskPolicy::canEdit($aPrivKim, $aKim));
check('개인 본인 삭제', TaskPolicy::canDelete($aPrivKim, $aKim));
check('PJ 업무 관리자 삭제', TaskPolicy::canDelete($aDeptTask, $aAdmin));
check('첨부삭제-업무작성자', TaskPolicy::canDeleteFile($aDeptTask, ['nMemberIdx' => 3], $aLee));
check('댓글삭제-작성자', TaskPolicy::canDeleteComment($aCompTask, ['nMemberIdx' => 3], $aPark));

// 종료된 프로젝트 : 상태 변경만 허용 (내 할 일에서 완료 처리), 내용·첨부는 잠금
$aClosedTask = array_merge( $aCompTask, [ 'emProjectClose' => 'Y' ] );
check('종료PJ-열람 가능',          TaskPolicy::canView($aClosedTask, $aKim));
check('종료PJ-상태 변경 가능',     TaskPolicy::canMove($aClosedTask, $aKim));
check('종료PJ-내용 수정 불가',     !TaskPolicy::canEdit($aClosedTask, $aKim));
check('종료PJ-관리자도 수정 불가', !TaskPolicy::canEdit($aClosedTask, $aAdmin));
check('종료PJ-첨부 올리기 불가',   !TaskPolicy::canAttach($aClosedTask, $aKim));
check('종료PJ-첨부 삭제 불가',     !TaskPolicy::canDeleteFile($aClosedTask, ['nMemberIdx' => 1], $aKim));

echo $nFail > 0 ? "FAIL ({$nFail}/{$nTotal})\n" : "OK ({$nTotal}건)\n";
exit($nFail > 0 ? 1 : 0);
