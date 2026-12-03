<?php
namespace App;

use App\BaseController;
use App\board\PostModel;
use App\calendar\CalendarModel;
use App\chat\ChatModel;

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

        $this->layout( 'pc/index', [
            'cPageTitle'  => '대시보드',
            'aRecentNotice' => $oPostModel->getRecent( $aNoticeIdx, 5 ),
            'aRecentPost'   => $oPostModel->getRecent( $aAllIdx, 5 ),
            'aTodayEvent'   => $oCalendarModel->getRange( date('Y-m-d 00:00:00'), date('Y-m-d 00:00:00', strtotime('+1 day')), $aMember ),
            'aScopeColor'   => CalendarModel::$aScopeColor,
            'aUnreadRoom'   => $aUnreadRoom,
        ] );
    }

}
