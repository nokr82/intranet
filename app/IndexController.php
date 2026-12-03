<?php
namespace App;

use App\BaseController;

/**
 * 대시보드 ( / )
 * 게시판·캘린더·메신저 단계에서 최근 공지 / 오늘 일정 / 안 읽은 메시지 추가 예정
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

        $this->layout( 'pc/index', [ 'cPageTitle' => '대시보드' ] );
    }

}
