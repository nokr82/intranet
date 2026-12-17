<?php
namespace App\task;

use App\admin\DeptModel;
use App\BaseController;
use App\func\CommonClass;
use App\task\ProjectModel;
use App\task\TaskFileModel;
use App\task\TaskModel;
use App\task\TaskPolicy;

/**
 * 업무 관리
 *   /task                      내 할 일
 *   /task/project              프로젝트 목록
 *   /task/dept                 부서 현황
 *   /task/memberTasks          한 사람의 업무 요약 JSON (부서 현황)
 *   /task/quickAddProc         빠른 입력 → 개인 할 일 (ajax POST)
 *   /task/statusProc           상태 변경 (ajax POST)
 *   /task/projectSaveProc      프로젝트 등록·수정 (ajax POST)
 *   /task/projectCloseProc     프로젝트 종료·재개 (ajax POST)
 *   /task/projectDeleteProc    프로젝트 삭제 (ajax POST)
 *   /task/myCount              내 미완료 업무 수 JSON (사이드바 배지)
 *   /task/get                  업무 상세 JSON (모달)
 *   /task/saveProc             업무 등록·수정 (ajax POST)
 *   /task/deleteProc           업무 삭제 (ajax POST)
 *   /task/commentProc          댓글 등록 (ajax POST)
 *   /task/commentDeleteProc    댓글 삭제 (ajax POST)
 *   /task/memberList           담당자·알림 후보 JSON
 *   /task/view                 알림 링크 : 업무가 열린 화면으로 이동
 *   /task/board                프로젝트 칸반
 *   /task/boardData            칸반 데이터 JSON
 *   /task/moveProc             칸반 카드 이동 (ajax POST)
 *   /task/fileUpload           첨부 올리기 (ajax POST, multipart)
 *   /task/fileDelete           첨부 삭제 (ajax POST)
 *   /task/download             첨부 내려받기
 */
Class TaskController extends BaseController
{
    protected $oProjectModel;
    protected $oTaskModel;
    protected $oCommentModel;
    protected $oFileModel;
    protected $aMember;
    protected $cFileDir;

    public function __construct()
    {
        parent::__construct();

        $this->checkLogin();

        $this->oProjectModel = new ProjectModel();
        $this->oTaskModel    = new TaskModel();
        $this->oCommentModel = new TaskCommentModel();
        $this->oFileModel    = new TaskFileModel();
        $this->cFileDir      = __DIR__.'/../../files/task/';
        $this->aMember       = $this->viewClass->__getShareDataVal('member');
    }

    /**
     * 내 할 일
     */
    public function index()
    {
        $nMemIdx = intval( $this->aMember['nIdx'] );
        $dToday  = date( 'Y-m-d' );
        $aOpen   = [];
        $aHold   = [];

        foreach ($this->oTaskModel->getMyList( $nMemIdx, false ) As $aTask) {
            // 볼 수 없게 된 업무(부서 이동 등)는 목록에서 뺌
            if (!TaskPolicy::canView( $aTask, $this->aMember )) {
                continue;
            }
            $aTask['bOverdue'] = TaskPolicy::isOverdue( $aTask, $dToday );
            $aTask['bMove']    = TaskPolicy::canMove( $aTask, $this->aMember );

            if ($aTask['emStatus'] == 'HOLD') {
                $aHold[] = $aTask;
            }
            else {
                $aOpen[] = $aTask;
            }
        }

        // 지연 업무를 맨 위로 (usort 는 안정 정렬이 아니므로 두 묶음으로 나눠 SQL 순서 유지)
        $aLate   = [];
        $aNormal = [];
        foreach ($aOpen As $aTask) {
            if ($aTask['bOverdue']) {
                $aLate[] = $aTask;
            }
            else {
                $aNormal[] = $aTask;
            }
        }
        $aOpen = array_merge( $aLate, $aNormal );

        $aDone = [];
        foreach ($this->oTaskModel->getMyList( $nMemIdx, true ) As $aTask) {
            if (TaskPolicy::canView( $aTask, $this->aMember )) {
                $aDone[] = $aTask;
            }
        }

        $this->layout( 'pc/task/index', [
            'cPageTitle'   => '업무',
            'cTab'         => 'my',
            'aOpen'        => $aOpen,
            'aHold'        => $aHold,
            'aDone'        => $aDone,
            'dToday'       => $dToday,
            'aPriorityName' => TaskModel::$aPriorityName,
            'aPageJs'      => [ '/js/task.js?v=1' ],
        ] );
    }

    /**
     * 프로젝트 목록 (GET cFilter = OPEN | CLOSE)
     */
    public function project()
    {
        $cFilter = CommonClass::getRequest('cFilter') == 'CLOSE' ? 'CLOSE' : 'OPEN';
        $aList   = $this->oProjectModel->getList( $this->aMember, $cFilter );

        foreach ($aList As $nKey => $aProject) {
            $aList[$nKey]['bManage'] = TaskPolicy::canManageProject( $aProject, $this->aMember );
        }

        $this->layout( 'pc/task/project', [
            'cPageTitle' => '업무',
            'cTab'       => 'project',
            'cFilter'    => $cFilter,
            'aProjectList' => $aList,
        ] );
    }

    /**
     * 부서 현황 (GET nDeptIdx : 없거나 사용 중 부서가 아니면 내 부서, 내 부서가 없으면 첫 부서)
     * 부서 선택은 전 직원 가능 (읽기 전용 요약)
     */
    public function dept()
    {
        $aDeptList = ( new DeptModel() )->getList( true );
        $nDeptIdx  = intval( CommonClass::getRequest('nDeptIdx') );
        $aDeptIdx  = array_map( 'intval', array_column( $aDeptList, 'nIdx' ) );

        if (!in_array( $nDeptIdx, $aDeptIdx, true )) {
            $nMyDept  = intval( $this->aMember['nDeptIdx'] ?? 0 );
            $nDeptIdx = in_array( $nMyDept, $aDeptIdx, true ) ? $nMyDept : ( COUNT( $aDeptIdx ) > 0 ? $aDeptIdx[0] : 0 );
        }

        $cDeptName = '';
        foreach ($aDeptList As $aDept) {
            if (intval( $aDept['nIdx'] ) == $nDeptIdx) {
                $cDeptName = $aDept['cName'];
            }
        }

        $aStat     = $this->oTaskModel->getDeptStat( $nDeptIdx, date( 'Y-m-d' ), date( 'Y-m-d', strtotime( 'monday this week' ) ) );
        $aProgress = $this->oProjectModel->getDeptProgress( $nDeptIdx );

        // 프로젝트명 링크는 볼 권한이 있을 때만
        foreach ($aProgress As $nKey => $aProject) {
            $aProgress[$nKey]['bLink'] = TaskPolicy::canViewProject( $aProject, $this->aMember );
        }

        $this->layout( 'pc/task/dept', [
            'cPageTitle' => '업무',
            'cTab'       => 'dept',
            'aDeptList'  => $aDeptList,
            'nDeptIdx'   => $nDeptIdx,
            'cDeptName'  => $cDeptName,
            'aStat'      => $aStat,
            'aProgress'  => $aProgress,
            'aPageJs'    => [ '/js/task.js?v=1' ],
        ] );
    }

    /**
     * 대시보드 "최근 완료된 업무" 목록 JSON (GET nDeptIdx : 0 = 전체, 아니면 사용 중 부서)
     * 최근 7일 · 10건 / 요약 공개 업무만 (나만 보기는 제외)
     */
    public function recentDone()
    {
        $nDeptIdx = $this->reqInt( 'nDeptIdx' );

        if ($nDeptIdx != 0) {
            $aDeptIdx = array_map( 'intval', array_column( ( new DeptModel() )->getList( true ), 'nIdx' ) );
            if (!in_array( $nDeptIdx, $aDeptIdx, true )) {
                $this->fail( '부서를 찾을 수 없습니다.' );
            }
        }

        CommonClass::jsonOut( [
            'result' => true,
            'aList'  => $this->oTaskModel->getRecentDoneRows( $nDeptIdx, $this->aMember ),
        ] );
    }

    /**
     * 그 사람의 업무 목록 JSON (부서 현황 이름 클릭용, 요약 공개 업무만)
     * 입력 : nMemberIdx
     * 각 행 : nIdx, cTitle, cProjectName, emStatus, dDue, dtDone, bOverdue, bLink(상세 볼 권한)
     */
    public function memberTasks()
    {
        $aTarget = $this->oTaskModel->getActiveMember( $this->reqInt( 'nMemberIdx' ) );
        if ($aTarget === null) {
            $this->fail( '없는 직원이거나 사용 중이 아닙니다.' );
        }

        $dToday = date( 'Y-m-d' );
        $aRows  = [];

        foreach ($this->oTaskModel->getMemberSummary( intval( $aTarget['nIdx'] ) ) As $aTask) {
            $aRows[] = [
                'nIdx'         => intval( $aTask['nIdx'] ),
                'cTitle'       => $aTask['cTitle'],
                'cProjectName' => $aTask['cProjectName'] != '' ? $aTask['cProjectName'] : '개인',
                'emStatus'     => $aTask['emStatus'],
                'cStatusName'  => TaskModel::$aStatusName[ $aTask['emStatus'] ] ?? '',
                'dDue'         => $aTask['dDue'] ? $aTask['dDue'] : '',
                'dtDone'       => $aTask['dtDone'] ? $aTask['dtDone'] : '',
                'bOverdue'     => TaskPolicy::isOverdue( $aTask, $dToday ),
                'bLink'        => TaskPolicy::canView( $aTask, $this->aMember ),
            ];
        }

        CommonClass::jsonOut( [
            'result'  => true,
            'cName'   => $aTarget['cName'],
            'aTask'   => $aRows,
        ] );
    }

    /**
     * 빠른 입력 : 제목만으로 개인 할 일 (담당자 = 나, 나만 보기)
     * 입력 : cTitle
     */
    public function quickAddProc()
    {
        $this->checkPost();

        $cTitle = CommonClass::getRequest('cTitle');
        $cTitle = is_string( $cTitle ) ? trim( $cTitle ) : '';

        if ($cTitle === '' || mb_strlen( $cTitle ) > 200) {
            $this->fail( '제목은 1~200자로 입력해 주세요.' );
        }

        $nMemIdx = intval( $this->aMember['nIdx'] );
        $nIdx    = $this->oTaskModel->insertTask( [
            'nProjectIdx' => 0,
            'nMemberIdx'  => $nMemIdx,
            'nAssignIdx'  => $nMemIdx,
            'emShare'     => 'N',
            'cTitle'      => $cTitle,
            'emStatus'    => 'TODO',
            'emPriority'  => 'NORMAL',
        ] );

        if ($nIdx < 1) {
            $this->fail( '저장에 실패했습니다.' );
        }

        CommonClass::jsonOut( [ 'result' => true, 'nIdx' => $nIdx ] );
    }

    /**
     * 상태 변경 (체크박스 완료 등)
     * 입력 : nIdx, emStatus
     */
    public function statusProc()
    {
        $this->checkPost();

        $nIdx     = $this->reqInt( 'nIdx' );
        $emStatus = $this->reqStr( 'emStatus' );
        $aTask    = $this->oTaskModel->getTask( $nIdx );

        if (!isset( TaskModel::$aStatusName[ $emStatus ] )) {
            $this->fail( '상태 값이 올바르지 않습니다.' );
        }
        if ($aTask === null || !TaskPolicy::canMove( $aTask, $this->aMember )) {
            $this->fail( '없는 업무이거나 상태를 바꿀 권한이 없습니다.' );
        }

        if ($this->oTaskModel->changeStatus( $nIdx, $emStatus )) {
            $this->notifyDone( $nIdx, $emStatus );
        }

        CommonClass::jsonOut( [ 'result' => true ] );
    }

    /**
     * 프로젝트 등록·수정
     * 입력 : nIdx(수정 시), cName, txDesc, emScope(등록 시 DEPT | COMPANY)
     */
    public function projectSaveProc()
    {
        $this->checkPost();

        $nIdx = intval( CommonClass::getRequest('nIdx') );

        $aIn = [];
        foreach ([ 'cName', 'txDesc', 'emScope' ] As $cKey) {
            $vVal = CommonClass::getRequest( $cKey );
            $aIn[$cKey] = is_string( $vVal ) ? trim( $vVal ) : '';
        }

        if ($aIn['cName'] === '' || mb_strlen( $aIn['cName'] ) > 100) {
            $this->fail( '프로젝트명은 1~100자로 입력해 주세요.' );
        }
        if (mb_strlen( $aIn['txDesc'] ) > 2000) {
            $this->fail( '설명은 2000자 이하로 입력해 주세요.' );
        }

        if ($nIdx > 0) {
            // 수정 : 만든 사람 · 관리자만, 범위는 바꾸지 않음
            $aProject = $this->oProjectModel->getProject( $nIdx );
            if ($aProject === null || !TaskPolicy::canManageProject( $aProject, $this->aMember )) {
                $this->fail( '없는 프로젝트이거나 수정 권한이 없습니다.' );
            }
        }
        else {
            if (!in_array( $aIn['emScope'], [ 'DEPT', 'COMPANY' ], true )) {
                $this->fail( '공개 범위가 올바르지 않습니다.' );
            }
            if ($aIn['emScope'] == 'DEPT' && intval( $this->aMember['nDeptIdx'] ) < 1) {
                $this->fail( '부서가 없는 직원은 부서 프로젝트를 만들 수 없습니다.' );
            }
        }

        $nResult = $this->oProjectModel->save( $this->aMember, $nIdx, $aIn );

        if ($nResult < 1) {
            $this->fail( '저장에 실패했습니다.' );
        }

        CommonClass::jsonOut( [ 'result' => true, 'nIdx' => $nResult ] );
    }

    /**
     * 프로젝트 종료·재개
     * 입력 : nIdx, emClose (Y | N)
     */
    public function projectCloseProc()
    {
        $this->checkPost();

        $aProject = $this->getManageableOrFail( intval( CommonClass::getRequest('nIdx') ) );
        $emClose  = CommonClass::getRequest('emClose') == 'Y' ? 'Y' : 'N';

        if (!$this->oProjectModel->setClose( intval( $aProject['nIdx'] ), $emClose )) {
            $this->fail( '저장에 실패했습니다.' );
        }

        CommonClass::jsonOut( [ 'result' => true ] );
    }

    /**
     * 프로젝트 삭제 (논리 삭제)
     * 입력 : nIdx
     */
    public function projectDeleteProc()
    {
        $this->checkPost();

        $aProject = $this->getManageableOrFail( intval( CommonClass::getRequest('nIdx') ) );

        if (!$this->oProjectModel->removeProject( intval( $aProject['nIdx'] ) )) {
            $this->fail( '삭제에 실패했습니다.' );
        }

        CommonClass::jsonOut( [ 'result' => true ] );
    }

    /**
     * 내 미완료 업무 수 (사이드바 배지)
     */
    public function myCount()
    {
        CommonClass::jsonOut( [
            'result' => true,
            'nCnt'   => $this->oTaskModel->countMyOpen( intval( $this->aMember['nIdx'] ) ),
        ] );
    }

    /**
     * 업무 상세 JSON (모달)
     * 입력 : nIdx
     */
    public function get()
    {
        $aTask = $this->getViewableOrFail( $this->reqInt( 'nIdx' ) );

        CommonClass::jsonOut( [
            'result'     => true,
            'aTask'      => [
                'nIdx'         => intval( $aTask['nIdx'] ),
                'nProjectIdx'  => intval( $aTask['nProjectIdx'] ),
                'cProjectName' => $aTask['cProjectName'],
                'nMemberIdx'   => intval( $aTask['nMemberIdx'] ),
                'nAssignIdx'   => intval( $aTask['nAssignIdx'] ),
                'cAssignName'  => $aTask['cAssignName'],
                'emShare'      => $aTask['emShare'],
                'cTitle'       => $aTask['cTitle'],
                'txContent'    => $aTask['txContent'],
                'emStatus'     => $aTask['emStatus'],
                'emPriority'   => $aTask['emPriority'],
                'dDue'         => $aTask['dDue'] ? $aTask['dDue'] : '',
                'dtDate'       => $aTask['dtDate'],
            ],
            'aComment'   => $this->commentList( $aTask ),
            'aNotify'    => $this->oTaskModel->getNotifyIdx( intval( $aTask['nIdx'] ) ),
            'aCandidate' => $this->oTaskModel->getCandidates( intval( $aTask['nProjectIdx'] ) ),
            'aFile'      => $this->fileList( $aTask ),
            'bEdit'      => TaskPolicy::canEdit( $aTask, $this->aMember ),
            'bMove'      => TaskPolicy::canMove( $aTask, $this->aMember ),
            'bDelete'    => TaskPolicy::canDelete( $aTask, $this->aMember ),
            'bAttach'    => TaskPolicy::canAttach( $aTask, $this->aMember ),
        ] );
    }

    /**
     * 담당자·알림 후보 (새 업무 등록 창용)
     * 입력 : nProjectIdx (0 = 개인 할 일)
     */
    public function memberList()
    {
        $nProjectIdx = $this->reqInt( 'nProjectIdx' );
        $cProjectName = '';

        if ($nProjectIdx > 0) {
            $aProject = $this->oProjectModel->getProject( $nProjectIdx );
            if ($aProject === null || !TaskPolicy::canViewProject( $aProject, $this->aMember )) {
                $this->fail( '없는 프로젝트이거나 볼 권한이 없습니다.' );
            }
            $cProjectName = $aProject['cName'];
        }

        CommonClass::jsonOut( [
            'result'       => true,
            'cProjectName' => $cProjectName,
            'aCandidate'   => $this->oTaskModel->getCandidates( $nProjectIdx ),
        ] );
    }

    /**
     * 업무 등록·수정
     * 입력 : nIdx(수정 시), nProjectIdx(등록 시), cTitle, txContent, emStatus, emPriority, dDue,
     *        nAssignIdx(프로젝트 업무), emShare(개인 할 일), aNotify[]
     * 내용 수정 권한이 없고 상태 변경 권한만 있으면 상태만 바꾼다
     */
    public function saveProc()
    {
        $this->checkPost();

        $nIdx     = $this->reqInt( 'nIdx' );
        $emStatus = $this->reqStr( 'emStatus' );
        $aTask    = null;

        if ($nIdx > 0) {
            $aTask = $this->oTaskModel->getTask( $nIdx );
            if ($aTask === null || !TaskPolicy::canView( $aTask, $this->aMember )) {
                $this->fail( '없는 업무이거나 볼 권한이 없습니다.' );
            }
            $bEdit = TaskPolicy::canEdit( $aTask, $this->aMember );
            $bMove = TaskPolicy::canMove( $aTask, $this->aMember );

            if (!$bEdit && !$bMove) {
                $this->fail( '수정 권한이 없습니다.' );
            }
            if (!isset( TaskModel::$aStatusName[ $emStatus ] ) && $emStatus !== '') {
                $this->fail( '상태 값이 올바르지 않습니다.' );
            }

            // 상태만 바꿀 수 있는 경우 : 다른 항목은 무시
            if (!$bEdit) {
                $this->applyStatus( $aTask, $emStatus, $bMove );
                CommonClass::jsonOut( [ 'result' => true, 'nIdx' => $nIdx ] );
            }

            $nProjectIdx = intval( $aTask['nProjectIdx'] );    // 수정 시 프로젝트는 고정
        }
        else {
            if (!isset( TaskModel::$aStatusName[ $emStatus ] )) {
                $this->fail( '상태 값이 올바르지 않습니다.' );
            }
            $nProjectIdx = $this->reqInt( 'nProjectIdx' );

            if ($nProjectIdx > 0) {
                $aProject = $this->oProjectModel->getProject( $nProjectIdx );
                if ($aProject === null || $aProject['emDel'] == 'Y' || $aProject['emClose'] == 'Y') {
                    $this->fail( '종료되었거나 삭제된 프로젝트에는 업무를 등록할 수 없습니다.' );
                }
                if (!TaskPolicy::canEditProject( $aProject, $this->aMember )) {
                    $this->fail( '이 프로젝트에 업무를 등록할 권한이 없습니다.' );
                }
            }
        }

        // 공통 항목 검증
        $cTitle     = $this->reqStr( 'cTitle' );
        $txContent  = $this->reqStr( 'txContent' );
        $emPriority = $this->reqStr( 'emPriority' );
        $dDue       = $this->reqStr( 'dDue' );

        if ($cTitle === '' || mb_strlen( $cTitle ) > 200) {
            $this->fail( '제목은 1~200자로 입력해 주세요.' );
        }
        if (mb_strlen( $txContent ) > 20000) {
            $this->fail( '내용은 20000자 이하로 입력해 주세요.' );
        }
        if (!isset( TaskModel::$aPriorityName[ $emPriority ] )) {
            $this->fail( '우선순위 값이 올바르지 않습니다.' );
        }
        if ($dDue !== '') {
            $oDue = \DateTime::createFromFormat( '!Y-m-d', $dDue );
            if ($oDue === false || $oDue->format( 'Y-m-d' ) !== $dDue) {
                $this->fail( '마감일 형식이 올바르지 않습니다.' );
            }
        }

        $nMemIdx    = intval( $this->aMember['nIdx'] );
        $aCandidate = $this->oTaskModel->getCandidates( $nProjectIdx );
        $aCandIdx   = array_map( 'intval', array_column( $aCandidate, 'nIdx' ) );

        // 담당자 · 공개 여부
        if ($nProjectIdx == 0) {
            // 개인 할 일 : 담당자 = 작성자 고정, 공개 여부는 작성자만 바꿈
            $nAssignIdx = $aTask === null ? $nMemIdx : intval( $aTask['nAssignIdx'] );
            $emShare    = $this->reqStr( 'emShare' ) == 'Y' ? 'Y' : 'N';
            if ($aTask !== null && intval( $aTask['nMemberIdx'] ) != $nMemIdx) {
                $emShare = $aTask['emShare'];
            }
        }
        else {
            $nAssignIdx = $this->reqInt( 'nAssignIdx' );
            $emShare    = 'N';
            // 기존 담당자를 그대로 두는 경우(퇴사 등)는 허용, 바꿀 때만 후보 확인
            $bSame = $aTask !== null && $nAssignIdx == intval( $aTask['nAssignIdx'] );
            if ($nAssignIdx != 0 && !$bSame && !in_array( $nAssignIdx, $aCandIdx, true )) {
                $this->fail( '담당자로 지정할 수 없는 사람입니다.' );
            }
        }

        // 알림 대상 : 후보 안의 사람만
        $vNotify = isset( $_POST['aNotify'] ) ? $_POST['aNotify'] : ( isset( $_GET['aNotify'] ) ? $_GET['aNotify'] : [] );
        if (!is_array( $vNotify )) {
            $this->fail( '요청 값이 올바르지 않습니다.' );
        }
        $aNotify = [];
        foreach ($vNotify As $vVal) {
            if (!is_scalar( $vVal )) {
                $this->fail( '요청 값이 올바르지 않습니다.' );
            }
            $nVal = intval( $vVal );
            if ($nVal > 0 && in_array( $nVal, $aCandIdx, true )) {
                $aNotify[$nVal] = $nVal;
            }
        }
        $aNotify = array_values( $aNotify );

        if ($aTask === null) {
            $aParam = [
                'nProjectIdx' => $nProjectIdx,
                'nMemberIdx'  => $nMemIdx,
                'nAssignIdx'  => $nAssignIdx,
                'emShare'     => $emShare,
                'cTitle'      => $cTitle,
                'txContent'   => $txContent,
                'emStatus'    => $emStatus,
                'emPriority'  => $emPriority,
                'dDue'        => $dDue === '' ? null : $dDue,
            ];
            if ($emStatus == 'DONE') {
                $aParam['dtDone'] = date( 'Y-m-d H:i:s' );
            }

            $nNew = $this->oTaskModel->insertTask( $aParam );
            if ($nNew < 1) {
                $this->fail( '저장에 실패했습니다.' );
            }
            $this->oTaskModel->setNotify( $nNew, $aNotify );
            $this->notifyAssign( $nNew, 0 );

            CommonClass::jsonOut( [ 'result' => true, 'nIdx' => $nNew ] );
        }

        $bResult = $this->oTaskModel->updateTask( $nIdx, [
            'cTitle'     => $cTitle,
            'txContent'  => $txContent,
            'emPriority' => $emPriority,
            'dDue'       => $dDue === '' ? null : $dDue,
            'nAssignIdx' => $nAssignIdx,
            'emShare'    => $emShare,
        ] );
        if (!$bResult) {
            $this->fail( '저장에 실패했습니다.' );
        }
        $this->oTaskModel->setNotify( $nIdx, $aNotify );
        $this->notifyAssign( $nIdx, intval( $aTask['nAssignIdx'] ) );
        $this->applyStatus( $aTask, $emStatus, TaskPolicy::canMove( $aTask, $this->aMember ) );

        CommonClass::jsonOut( [ 'result' => true, 'nIdx' => $nIdx ] );
    }

    /**
     * 업무 삭제 (논리 삭제)
     * 입력 : nIdx
     */
    public function deleteProc()
    {
        $this->checkPost();

        $aTask = $this->oTaskModel->getTask( $this->reqInt( 'nIdx' ) );
        if ($aTask === null || !TaskPolicy::canDelete( $aTask, $this->aMember )) {
            $this->fail( '없는 업무이거나 삭제 권한이 없습니다. (작성자 또는 관리자만 가능)' );
        }
        if (!$this->oTaskModel->removeTask( intval( $aTask['nIdx'] ) )) {
            $this->fail( '삭제에 실패했습니다.' );
        }

        CommonClass::jsonOut( [ 'result' => true ] );
    }

    /**
     * 댓글 등록 (업무를 볼 수 있는 사람)
     * 입력 : nTaskIdx, txContent
     */
    public function commentProc()
    {
        $this->checkPost();

        $aTask     = $this->getViewableOrFail( $this->reqInt( 'nTaskIdx' ) );
        $txContent = $this->reqStr( 'txContent' );

        if ($txContent === '' || mb_strlen( $txContent ) > 2000) {
            $this->fail( '댓글은 1~2000자로 입력해 주세요.' );
        }
        if ($this->oCommentModel->insertComment( intval( $aTask['nIdx'] ), intval( $this->aMember['nIdx'] ), $txContent ) < 1) {
            $this->fail( '댓글 저장에 실패했습니다.' );
        }
        TaskNotifier::sendComment( $aTask, $this->aMember, $txContent );

        CommonClass::jsonOut( [ 'result' => true, 'aComment' => $this->commentList( $aTask ) ] );
    }

    /**
     * 댓글 삭제 (댓글 작성자 · 관리자)
     * 입력 : nIdx (댓글 번호)
     */
    public function commentDeleteProc()
    {
        $this->checkPost();

        $aComment = $this->oCommentModel->getComment( $this->reqInt( 'nIdx' ) );
        if ($aComment === null || $aComment['emDel'] == 'Y') {
            $this->fail( '없는 댓글입니다.' );
        }

        $aTask = $this->oTaskModel->getTask( intval( $aComment['nTaskIdx'] ) );
        if ($aTask === null || !TaskPolicy::canDeleteComment( $aTask, $aComment, $this->aMember )) {
            $this->fail( '댓글을 삭제할 권한이 없습니다.' );
        }
        if (!$this->oCommentModel->removeComment( intval( $aComment['nIdx'] ) )) {
            $this->fail( '삭제에 실패했습니다.' );
        }

        CommonClass::jsonOut( [ 'result' => true, 'aComment' => $this->commentList( $aTask ) ] );
    }

    /**
     * 알림 링크 : 업무가 열린 화면으로 이동
     * 입력 : nIdx
     */
    public function view()
    {
        $nIdx  = intval( CommonClass::getRequest('nIdx') );
        $aTask = $this->oTaskModel->getTask( $nIdx );

        if ($aTask === null || !TaskPolicy::canView( $aTask, $this->aMember )) {
            CommonClass::alertMove( '업무를 볼 수 없습니다.', '/task' );
        }

        if (intval( $aTask['nProjectIdx'] ) > 0) {
            CommonClass::moveUrl( '/task/board?nProjectIdx='.intval( $aTask['nProjectIdx'] ).'&nOpen='.$nIdx );
        }

        CommonClass::moveUrl( '/task?nOpen='.$nIdx );
    }

    /**
     * 프로젝트 칸반 화면 (GET nProjectIdx, nOpen)
     */
    public function board()
    {
        $nProjectIdx = intval( CommonClass::getRequest('nProjectIdx') );
        $aProject    = $this->oProjectModel->getProject( $nProjectIdx );

        if ($aProject === null || !TaskPolicy::canViewProject( $aProject, $this->aMember )) {
            CommonClass::alertMove( '없는 프로젝트이거나 볼 권한이 없습니다.', '/task/project' );
        }

        $this->layout( 'pc/task/board', [
            'cPageTitle'    => '업무',
            'cTab'          => 'project',
            'aProject'      => $aProject,
            'bClosed'       => $aProject['emClose'] == 'Y',
            'bEditable'     => $aProject['emClose'] != 'Y' && TaskPolicy::canEditProject( $aProject, $this->aMember ),
            'aCandidate'    => $this->oTaskModel->getCandidates( $nProjectIdx ),
            'aPriorityName' => TaskModel::$aPriorityName,
            'aStatusName'   => TaskModel::$aStatusName,
            'aPageJs'       => [ '/plugins/sortablejs/Sortable.min.js', '/js/task.js?v=1' ],
        ] );
    }

    /**
     * 칸반 데이터 JSON
     * 입력 : nProjectIdx, nAssignIdx(선택), emPriority(선택), nDoneLimit(기본 50)
     */
    public function boardData()
    {
        $aProject = $this->getBoardProjectOrFail( $this->reqInt( 'nProjectIdx' ) );

        $nAssignIdx = $this->reqInt( 'nAssignIdx' );
        $emPriority = $this->reqStr( 'emPriority' );
        $nDoneLimit = $this->reqInt( 'nDoneLimit' );
        if ($nDoneLimit < 1) {
            $nDoneLimit = 50;
        }
        if ($emPriority !== '' && !isset( TaskModel::$aPriorityName[ $emPriority ] )) {
            $this->fail( '우선순위 값이 올바르지 않습니다.' );
        }

        $aBoard  = $this->oTaskModel->getBoard( intval( $aProject['nIdx'] ), $nAssignIdx, $emPriority, $nDoneLimit );
        $dToday  = date( 'Y-m-d' );
        $aResult = [];

        foreach ([ 'TODO', 'DOING', 'HOLD', 'DONE' ] As $emStatus) {
            $aResult[$emStatus] = [];
            foreach ($aBoard[$emStatus] As $aTask) {
                $aResult[$emStatus][] = [
                    'nIdx'        => intval( $aTask['nIdx'] ),
                    'cTitle'      => $aTask['cTitle'],
                    'cAssignName' => $aTask['cAssignName'],
                    'emPriority'  => $aTask['emPriority'],
                    'dDue'        => $aTask['dDue'] ? $aTask['dDue'] : '',
                    'bOverdue'    => TaskPolicy::isOverdue( $aTask, $dToday ),
                    'nFileCnt'    => intval( $aTask['nFileCnt'] ),
                ];
            }
        }

        CommonClass::jsonOut( [
            'result'     => true,
            'aBoard'     => $aResult,
            'nDoneTotal' => intval( $aBoard['nDoneTotal'] ),
            'bMove'      => $aProject['emClose'] != 'Y' && TaskPolicy::canEditProject( $aProject, $this->aMember ),
        ] );
    }

    /**
     * 칸반 카드 이동 : 칸(상태) 바꾸기 + 그 칸의 순서 저장
     * 입력 : nIdx, emStatus, aOrder[] (옮긴 칸의 새 순서, 업무 번호)
     */
    public function moveProc()
    {
        $this->checkPost();

        $nIdx     = $this->reqInt( 'nIdx' );
        $emStatus = $this->reqStr( 'emStatus' );
        $aTask    = $this->oTaskModel->getTask( $nIdx );

        if (!in_array( $emStatus, [ 'TODO', 'DOING', 'HOLD', 'DONE' ], true )) {
            $this->fail( '상태 값이 올바르지 않습니다.' );
        }

        $vOrder = isset( $_POST['aOrder'] ) ? $_POST['aOrder'] : ( isset( $_GET['aOrder'] ) ? $_GET['aOrder'] : [] );
        if (!is_array( $vOrder ) || COUNT( $vOrder ) > 500) {
            $this->fail( '요청 값이 올바르지 않습니다.' );
        }
        $aOrder = [];
        foreach ($vOrder As $vVal) {
            if (!is_scalar( $vVal )) {
                $this->fail( '요청 값이 올바르지 않습니다.' );
            }
            $aOrder[] = intval( $vVal );
        }

        if ($aTask === null || intval( $aTask['nProjectIdx'] ) < 1 || !TaskPolicy::canMove( $aTask, $this->aMember )) {
            $this->fail( '없는 업무이거나 상태를 바꿀 권한이 없습니다.' );
        }

        $aProject = $this->oProjectModel->getProject( intval( $aTask['nProjectIdx'] ) );
        if ($aProject === null || !TaskPolicy::canViewProject( $aProject, $this->aMember )) {
            $this->fail( '없는 프로젝트이거나 볼 권한이 없습니다.' );
        }
        if ($aProject['emClose'] == 'Y') {
            $this->fail( '종료된 프로젝트입니다.' );
        }

        if ($emStatus != $aTask['emStatus']) {
            if ($this->oTaskModel->changeStatus( $nIdx, $emStatus )) {
                $this->notifyDone( $nIdx, $emStatus );
            }
        }

        // 필터로 일부 카드만 보이는 상태에서는 aOrder 가 비어 옴 → 순서 저장 생략
        if (COUNT( $aOrder ) > 0) {
            $this->oTaskModel->reorder( intval( $aProject['nIdx'] ), $emStatus, $aOrder );
        }

        CommonClass::jsonOut( [ 'result' => true ] );
    }

    /**
     * 첨부 올리기 (업무 내용을 수정할 수 있는 사람) — 즉시 업로드, 실패도 JSON
     * 입력 : nTaskIdx, aFile[] (multipart)
     */
    public function fileUpload()
    {
        $this->checkPost();

        $aTask = $this->getViewableOrFail( $this->reqInt( 'nTaskIdx' ) );
        if (!TaskPolicy::canAttach( $aTask, $this->aMember )) {
            $this->fail( '첨부를 올릴 권한이 없습니다.' );
        }

        $aConf   = CommonClass::getConfig( 'site' );
        $aUpload = $this->collectUploads( $aConf );
        $nTask   = intval( $aTask['nIdx'] );

        if (COUNT( $aUpload ) < 1) {
            $this->fail( '올릴 파일을 선택해 주세요.' );
        }
        if ($this->oFileModel->count( $nTask ) + COUNT( $aUpload ) > $aConf['nFileMaxCnt']) {
            $this->fail( '첨부는 업무 1개당 '.$aConf['nFileMaxCnt'].'개까지 올릴 수 있습니다.' );
        }

        // 저장 : files/task/YYYYMM/랜덤.dat (확장자를 .dat 로 바꿔 저장)
        $aFail = [];
        foreach ($aUpload As $aFile) {
            $cSub  = date( 'Ym' );
            $cSave = $cSub.'/'.bin2hex( random_bytes( 16 ) ).'.dat';

            if (!is_dir( $this->cFileDir.$cSub )) {
                @mkdir( $this->cFileDir.$cSub, 0755, true );
            }

            if (move_uploaded_file( $aFile['tmp_name'], $this->cFileDir.$cSave )
                && $this->oFileModel->insertFile( $nTask, intval( $this->aMember['nIdx'] ), $aFile['name'], $cSave, intval( $aFile['size'] ) ) > 0) {
                continue;
            }
            if (is_file( $this->cFileDir.$cSave )) {
                @unlink( $this->cFileDir.$cSave );
            }
            $aFail[] = $aFile['name'];
        }

        if (COUNT( $aFail ) > 0) {
            $this->fail( '첨부 저장에 실패했습니다. files 폴더 권한을 확인하세요. ('.implode( ', ', $aFail ).')' );
        }

        CommonClass::jsonOut( [ 'result' => true, 'aFile' => $this->fileList( $aTask ) ] );
    }

    /**
     * 첨부 삭제 (올린 사람 · 업무 작성자 · 관리자)
     * 입력 : nIdx (첨부 번호)
     */
    public function fileDelete()
    {
        $this->checkPost();

        $aFile = $this->oFileModel->getFile( $this->reqInt( 'nIdx' ) );
        if ($aFile === null) {
            $this->fail( '없는 파일입니다.' );
        }

        $aTask = $this->oTaskModel->getTask( intval( $aFile['nTaskIdx'] ) );
        if ($aTask === null || !TaskPolicy::canView( $aTask, $this->aMember ) || !TaskPolicy::canDeleteFile( $aTask, $aFile, $this->aMember )) {
            $this->fail( '파일을 삭제할 권한이 없습니다.' );
        }
        if (!$this->oFileModel->removeFile( intval( $aFile['nIdx'] ) )) {
            $this->fail( '삭제에 실패했습니다.' );
        }

        CommonClass::jsonOut( [ 'result' => true, 'aFile' => $this->fileList( $aTask ) ] );
    }

    /**
     * 첨부 내려받기 (업무를 볼 수 있는 사람, PHP 가 파일을 전달)
     * 입력 : nIdx (첨부 번호)
     */
    public function download()
    {
        $aFile = $this->oFileModel->getFile( intval( CommonClass::getRequest( 'nIdx' ) ) );
        if ($aFile === null) {
            CommonClass::alertMove( '파일을 찾을 수 없습니다.' );
        }

        $aTask = $this->oTaskModel->getTask( intval( $aFile['nTaskIdx'] ) );
        if ($aTask === null || !TaskPolicy::canView( $aTask, $this->aMember )) {
            CommonClass::alertMove( '파일을 받을 권한이 없습니다.' );
        }

        // 저장 경로 검증 (YYYYMM/32자리.dat 형식만) → ../ 경로 조작 차단
        if (!preg_match( '#^\d{6}/[a-f0-9]{32}\.dat$#', $aFile['cSaveName'] ) || !is_file( $this->cFileDir.$aFile['cSaveName'] )) {
            CommonClass::alertMove( '파일이 서버에 없습니다. 관리자에게 문의하세요.' );
        }

        $this->oFileModel->addDown( intval( $aFile['nIdx'] ) );

        $cPath = $this->cFileDir.$aFile['cSaveName'];
        $cName = $aFile['cOrgName'];

        // 출력 버퍼 비우기 (파일 앞에 공백 등이 섞이면 파일이 깨짐)
        while (ob_get_level() > 0) { ob_end_clean(); }

        header( 'Content-Type: application/octet-stream' );
        header( 'X-Content-Type-Options: nosniff' );      // 브라우저가 내용을 보고 html 로 실행하는 것 방지
        // 한글 파일명 : filename*=UTF-8'' 방식 (최신 브라우저), filename 은 구형 호환용
        header( "Content-Disposition: attachment; filename=\"".str_replace( '"', '', rawurlencode( $cName ) )."\"; filename*=UTF-8''".rawurlencode( $cName ) );
        header( 'Content-Length: '.filesize( $cPath ) );
        header( 'Cache-Control: private, no-cache' );

        readfile( $cPath );
        exit;
    }

    /* =====================================================================
     * 내부 함수
     * ===================================================================== */

    /**
     * 첨부 목록 + 삭제 가능 여부 (bDelete)
     */
    protected function fileList( Array $aTask ) : Array
    {
        $aList = $this->oFileModel->getList( intval( $aTask['nIdx'] ) );

        foreach ($aList As $nKey => $aFile) {
            $aList[$nKey]['nIdx']       = intval( $aFile['nIdx'] );
            $aList[$nKey]['nSize']      = intval( $aFile['nSize'] );
            $aList[$nKey]['nMemberIdx'] = intval( $aFile['nMemberIdx'] );
            $aList[$nKey]['bDelete']    = TaskPolicy::canDeleteFile( $aTask, $aFile, $this->aMember );
        }

        return $aList;
    }

    /**
     * 첨부 파일 모으기 + 검사 (BoardController::collectUploads 와 같은 규칙, 문제 시 JSON 실패)
     */
    protected function collectUploads( Array $aConf ) : Array
    {
        $aResult = [];

        if (!isset( $_FILES['aFile'] ) || !is_array( $_FILES['aFile']['name'] )) {
            return $aResult;
        }

        $nCnt = COUNT( $_FILES['aFile']['name'] );

        for ($i = 0; $i < $nCnt; $i++) {
            $nError = $_FILES['aFile']['error'][$i];

            if ($nError == UPLOAD_ERR_NO_FILE) {
                continue;
            }

            $cName = CommonClass::cleanFileName( (string)$_FILES['aFile']['name'][$i] );

            if ($nError != UPLOAD_ERR_OK || !is_uploaded_file( $_FILES['aFile']['tmp_name'][$i] )) {
                $this->fail( "[{$cName}] 업로드에 실패했습니다.".$this->uploadErrorMsg( $nError ) );
            }

            if ($_FILES['aFile']['size'][$i] > $aConf['nFileMaxSize']) {
                $this->fail( "[{$cName}] 파일은 ".round( $aConf['nFileMaxSize'] / 1048576 ).'MB 이하만 올릴 수 있습니다.' );
            }

            // 확장자 검사 : 이름에 들어간 모든 점 뒤 조각 확인 (file.php.jpg 같은 이중 확장자 대비)
            $aPart = explode( '.', strtolower( $cName ) );
            array_shift( $aPart );
            foreach ($aPart As $cExt) {
                if (in_array( $cExt, $aConf['aFileDenyExt'], true )) {
                    $this->fail( "[{$cName}] 올릴 수 없는 파일 형식입니다." );
                }
            }

            $aResult[] = [
                'name'     => $cName,
                'tmp_name' => $_FILES['aFile']['tmp_name'][$i],
                'size'     => $_FILES['aFile']['size'][$i],
            ];
        }

        return $aResult;
    }

    /**
     * 업로드 에러 코드 → 안내 문구
     */
    protected function uploadErrorMsg( $nError ) : String
    {
        switch ($nError) {
            case UPLOAD_ERR_INI_SIZE  :
            case UPLOAD_ERR_FORM_SIZE : return ' (서버 업로드 용량 제한 초과 : php.ini upload_max_filesize 확인)';
            case UPLOAD_ERR_PARTIAL   : return ' (전송이 중간에 끊겼습니다)';
            case UPLOAD_ERR_NO_TMP_DIR:
            case UPLOAD_ERR_CANT_WRITE: return ' (서버 임시 폴더 문제)';
        }
        return '';
    }

    /**
     * 문자열 요청 값 (배열 등 문자열이 아니면 실패 응답 후 종료)
     */
    protected function reqStr( String $cKey ) : String
    {
        $vVal = CommonClass::getRequest( $cKey );

        if (!is_string( $vVal )) {
            $this->fail( '요청 값이 올바르지 않습니다.' );
        }

        return $vVal;
    }

    /**
     * 정수 요청 값 (배열 등 문자열이 아니면 실패 응답 후 종료)
     */
    protected function reqInt( String $cKey ) : int
    {
        return intval( $this->reqStr( $cKey ) );
    }

    /**
     * 볼 수 있는 업무 (없거나 권한 없으면 JSON 실패 응답 후 종료)
     */
    protected function getViewableOrFail( int $nIdx ) : Array
    {
        $aTask = $this->oTaskModel->getTask( $nIdx );

        if ($aTask === null || !TaskPolicy::canView( $aTask, $this->aMember )) {
            $this->fail( '없는 업무이거나 볼 권한이 없습니다.' );
        }

        return $aTask;
    }

    /**
     * 댓글 목록 + 삭제 가능 여부 (bDelete)
     */
    protected function commentList( Array $aTask ) : Array
    {
        $aList = $this->oCommentModel->getList( intval( $aTask['nIdx'] ) );

        foreach ($aList As $nKey => $aComment) {
            $aList[$nKey]['nIdx']       = intval( $aComment['nIdx'] );
            $aList[$nKey]['nMemberIdx'] = intval( $aComment['nMemberIdx'] );
            $aList[$nKey]['bDelete']    = TaskPolicy::canDeleteComment( $aTask, $aComment, $this->aMember );
        }

        return $aList;
    }

    /**
     * 수정 중 상태 반영 : 바뀐 경우에만, 상태 변경 권한이 있을 때만 (changeStatus 공유)
     */
    protected function applyStatus( Array $aTask, String $emStatus, bool $bMove ) : void
    {
        if (!$bMove || $emStatus === '' || $emStatus == $aTask['emStatus']) {
            return;
        }

        if ($this->oTaskModel->changeStatus( intval( $aTask['nIdx'] ), $emStatus )) {
            $this->notifyDone( intval( $aTask['nIdx'] ), $emStatus );
        }
    }

    /**
     * DONE 으로 새로 바뀐 경우 완료 알림 (실패해도 상태 변경 결과에는 영향 없음)
     */
    protected function notifyDone( int $nIdx, String $emStatus ) : void
    {
        if ($emStatus != 'DONE') {
            return;
        }

        try {
            $aTask = $this->oTaskModel->getTask( $nIdx );
            if ($aTask !== null) {
                TaskNotifier::sendDone( $aTask, $this->aMember );
            }
        }
        catch (\Throwable $e) {
            // 알림 실패는 무시
        }
    }

    /**
     * 담당자가 새로 바뀐 경우 그 사람에게 알림 (실패해도 저장 결과에는 영향 없음)
     * nOldAssign : 저장 전 담당자 (새 업무면 0)
     */
    protected function notifyAssign( int $nIdx, int $nOldAssign ) : void
    {
        try {
            $aTask = $this->oTaskModel->getTask( $nIdx );
            if ($aTask !== null && intval( $aTask['nAssignIdx'] ) != $nOldAssign) {
                TaskNotifier::sendAssign( $aTask, $this->aMember );
            }
        }
        catch (\Throwable $e) {
            // 알림 실패는 무시
        }
    }

    /**
     * 볼 수 있는 프로젝트 (없거나 권한 없으면 JSON 실패 응답 후 종료)
     */
    protected function getBoardProjectOrFail( int $nIdx ) : Array
    {
        $aProject = $this->oProjectModel->getProject( $nIdx );

        if ($aProject === null || !TaskPolicy::canViewProject( $aProject, $this->aMember )) {
            $this->fail( '없는 프로젝트이거나 볼 권한이 없습니다.' );
        }

        return $aProject;
    }

    /**
     * 종료·삭제 권한 있는 프로젝트 (없으면 JSON 실패 응답 후 종료)
     */
    protected function getManageableOrFail( int $nIdx ) : Array
    {
        $aProject = $this->oProjectModel->getProject( $nIdx );

        if ($aProject === null || !TaskPolicy::canManageProject( $aProject, $this->aMember )) {
            $this->fail( '없는 프로젝트이거나 권한이 없습니다. (만든 사람 또는 관리자만 가능)' );
        }

        return $aProject;
    }

    /**
     * 실패 JSON 후 종료
     */
    protected function fail( String $cMsg ) : void
    {
        CommonClass::jsonOut( [ 'result' => false, 'msg' => $cMsg ] );
    }
}
