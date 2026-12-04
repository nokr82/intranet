<?php
namespace App\task;

use App\BaseController;
use App\func\CommonClass;
use App\task\ProjectModel;
use App\task\TaskModel;
use App\task\TaskPolicy;

/**
 * 업무 관리
 *   /task                      내 할 일
 *   /task/project              프로젝트 목록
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
 */
Class TaskController extends BaseController
{
    protected $oProjectModel;
    protected $oTaskModel;
    protected $oCommentModel;
    protected $aMember;

    public function __construct()
    {
        parent::__construct();

        $this->checkLogin();

        $this->oProjectModel = new ProjectModel();
        $this->oTaskModel    = new TaskModel();
        $this->oCommentModel = new TaskCommentModel();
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

        if (!$this->oProjectModel->remove( intval( $aProject['nIdx'] ) )) {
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
            'aFile'      => [],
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
        if ($this->oCommentModel->insert( intval( $aTask['nIdx'] ), intval( $this->aMember['nIdx'] ), $txContent ) < 1) {
            $this->fail( '댓글 저장에 실패했습니다.' );
        }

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
        if (!$this->oCommentModel->remove( intval( $aComment['nIdx'] ) )) {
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

        $this->oTaskModel->reorder( intval( $aProject['nIdx'] ), $emStatus, $aOrder );

        CommonClass::jsonOut( [ 'result' => true ] );
    }
    /* =====================================================================
     * 내부 함수
     * ===================================================================== */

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
