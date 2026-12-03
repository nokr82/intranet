<?php
namespace App;

use App\BaseController;
use App\board\PostModel;

/**
 * 대시보드 ( / )
 * - 최근 공지 : 글쓰기 권한이 '관리자만'인 게시판(공지형)의 최신 글
 * - 최근 글   : 읽을 수 있는 모든 게시판의 최신 글
 * 캘린더·메신저 단계에서 오늘 일정 / 안 읽은 메시지 추가 예정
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

        $oPostModel = new PostModel();

        $this->layout( 'pc/index', [
            'cPageTitle'  => '대시보드',
            'aRecentNotice' => $oPostModel->getRecent( $aNoticeIdx, 5 ),
            'aRecentPost'   => $oPostModel->getRecent( $aAllIdx, 5 ),
        ] );
    }

}
