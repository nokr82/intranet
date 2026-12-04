<?php
namespace App;

use App\BaseController;
use App\board\PostModel;
use App\calendar\CalendarModel;
use App\chat\ChatModel;
use App\admin\DeptModel;
use App\task\TaskModel;

/**
 * 대시보드 ( / )
 * - 최근 공지 : 글쓰기 권한이 '관리자만'인 게시판(공지형)의 최신 글
 * - 최근 글   : 읽을 수 있는 모든 게시판의 최신 글
 * - 오늘 일정 : 오늘에 걸치는 내 개인·부서·전사 일정
 * - 안 읽은 메시지 : 안 읽은 메시지가 있는 대화방 (최대 5개)
 */
Class IndexController extends BaseController
{
    public function __construct()
    {
        parent::__construct();
    }

    public function index()
    {
        $this->checkLogin();

        $aBoardMenu  = $this->viewClass->__getShareDataVal('aBoardMenu');
        $aBoardMenu  = is_array($aBoardMenu) ? $aBoardMenu : [];
        $aNoticeIdx  = [];
        $aAllIdx     = [];

        foreach ($aBoardMenu As $aBoard) {
            $aAllIdx[] = intval($aBoard['nIdx']);
            if ($aBoard['emWriteLevel'] == 'ADMIN') {
                $aNoticeIdx[] = intval($aBoard['nIdx']);
            }
        }

        $oPostModel     = new PostModel();
        $oCalendarModel = new CalendarModel();
        $aMember        = $this->viewClass->__getShareDataVal('member');

        $oChatModel  = new ChatModel();
        $aUnreadRoom = array_slice( array_values( array_filter( $oChatModel->getRoomList( intval($aMember['nIdx']) ), function ($a) {
            return intval($a['nUnread']) > 0;
        } ) ), 0, 5 );

        // 최근 완료된 업무 : 직원 = 내 부서, 관리자 = 전체 (업무 테이블이 없는 서버에서도 대시보드는 떠야 함)
        $aRecentDone = [];
        $aDeptList   = [];
        $nDoneDept   = 0;
        try {
            $aDeptList = ( new DeptModel() )->getList( true );
            $aDeptList = is_array( $aDeptList ) ? $aDeptList : [];
            $nMyDept   = intval( $aMember['nDeptIdx'] ?? 0 );
            $nDoneDept = ( ( $aMember['emLevel'] ?? '' ) != 'ADMIN' ) ? $nMyDept : 0;

            // 내 부서를 맨 앞으로
            $aMine = [];
            $aEtc  = [];
            foreach ($aDeptList As $aDept) {
                if (intval($aDept['nIdx']) == $nMyDept) { $aMine[] = $aDept; } else { $aEtc[] = $aDept; }
            }
            $aDeptList = array_merge( $aMine, $aEtc );
            // 사용 중 부서가 아니면 전체
            if ($nDoneDept > 0 && !in_array( $nDoneDept, array_map( 'intval', array_column( $aDeptList, 'nIdx' ) ), true )) {
                $nDoneDept = 0;
            }
            $aRecentDone = ( new TaskModel() )->getRecentDoneRows( $nDoneDept, $aMember );
        } catch (\Throwable $e) {
            $aRecentDone = [];
        }

        $this->layout( 'pc/index', [
            'aRecentDone'   => $aRecentDone,
            'nDoneDept'     => $nDoneDept,
            'aDeptList'     => $aDeptList,
            'cPageTitle'  => '대시보드',
            'aRecentNotice' => $oPostModel->getRecent( $aNoticeIdx, 5 ),
            'aRecentPost'   => $oPostModel->getRecent( $aAllIdx, 5 ),
            'aTodayEvent'   => $oCalendarModel->getRange( date('Y-m-d 00:00:00'), date('Y-m-d 00:00:00', strtotime('+1 day')), $aMember ),
            'aScopeColor'   => CalendarModel::$aScopeColor,
            'aUnreadRoom'   => $aUnreadRoom,
        ] );
    }

}
