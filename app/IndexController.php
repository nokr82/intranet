<?php
namespace App;

use App\BaseController;
use App\board\PostModel;
use App\calendar\CalendarModel;

/**
 * 대시보드 ( / )
 * - 최근 공지 : 글쓰기 권한이 '관리자만'인 게시판(공지형)의 최신 글
 * - 최근 글   : 읽을 수 있는 모든 게시판의 최신 글
 * - 오늘 일정 : 오늘에 걸치는 내 개인·부서·전사 일정
 * 메신저 단계에서 안 읽은 메시지 추가 예정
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

        $this->layout( 'pc/index', [
            'cPageTitle'  => '대시보드',
            'aRecentNotice' => $oPostModel->getRecent( $aNoticeIdx, 5 ),
            'aRecentPost'   => $oPostModel->getRecent( $aAllIdx, 5 ),
            'aTodayEvent'   => $oCalendarModel->getRange( date('Y-m-d 00:00:00'), date('Y-m-d 00:00:00', strtotime('+1 day')), $aMember ),
            'aScopeColor'   => CalendarModel::$aScopeColor,
        ] );
    }

}
