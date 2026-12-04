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
 */
Class TaskController extends BaseController
{
    protected $oProjectModel;
    protected $oTaskModel;
    protected $aMember;

    public function __construct()
    {
        parent::__construct();

        $this->checkLogin();

        $this->oProjectModel = new ProjectModel();
        $this->oTaskModel    = new TaskModel();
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

        // 지연 업무를 맨 위로 (같은 묶음 안에서는 SQL 정렬 순서 유지)
        usort( $aOpen, function ( $aA, $aB ) {
            return ( $aB['bOverdue'] <=> $aA['bOverdue'] );
        } );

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

        $nIdx     = intval( CommonClass::getRequest('nIdx') );
        $emStatus = CommonClass::getRequest('emStatus');
        $aTask    = $this->oTaskModel->getTask( $nIdx );

        if (!is_string( $emStatus ) || !isset( TaskModel::$aStatusName[ $emStatus ] )) {
            $this->fail( '상태 값이 올바르지 않습니다.' );
        }
        if ($aTask === null || !TaskPolicy::canMove( $aTask, $this->aMember )) {
            $this->fail( '없는 업무이거나 상태를 바꿀 권한이 없습니다.' );
        }

        if ($this->oTaskModel->changeStatus( $nIdx, $emStatus )) {
            // DONE 으로 새로 바뀐 경우 : 완료 알림 (Task 6)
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

    /* =====================================================================
     * 내부 함수
     * ===================================================================== */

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
