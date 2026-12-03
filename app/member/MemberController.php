<?php
namespace App\member;

use App\BaseController;
use App\func\CommonClass;
use App\member\MemberModel;

/**
 * 로그인 / 로그아웃
 *   /member/login      로그인 화면
 *   /member/loginProc  로그인 처리 (POST)
 *   /member/logout     로그아웃
 */
Class MemberController extends BaseController
{
    protected $oMemberModel;

    public function __construct()
    {
        parent::__construct();

        $this->oMemberModel = new MemberModel();
    }

    public function index()
    {
        CommonClass::moveUrl('/member/login');
    }

    /**
     * 로그인 화면
     */
    public function login()
    {
        if ($this->loginYN()) {
            CommonClass::moveUrl('/');
        }

        echo $this->display( 'pc/member/login', [ 'cRet' => $this->getSafeRet() ] );
    }

    /**
     * 로그인 처리
     */
    public function loginProc()
    {
        $this->checkPost();

        $cUserId = CommonClass::getRequest('cUserId');
        $cPass   = CommonClass::getRequest('cPass');

        if (!is_string($cUserId) || !is_string($cPass) || $cUserId == '' || $cPass == '') {
            CommonClass::alertMove('아이디와 비밀번호를 입력해 주세요.');
        }

        $aLogin = $this->oMemberModel->login( $cUserId, $cPass );

        if ($aLogin['result'] !== true) {
            CommonClass::alertMove( $aLogin['msg'] );
        }

        // 로그인 쿠키 : 암호화("회원번호|만료시각")
        $nExpire = time() + CommonClass::getConfig('site')['nLoginExpire'];
        CommonClass::__setCookie( 'nUserNo', CommonClass::opensslEncrypt2( $aLogin['nUserNo'].'|'.$nExpire ), $nExpire );

        CommonClass::moveUrl( $this->getSafeRet() );
    }

    /**
     * 로그아웃 (토큰 확인 : 외부 링크로 강제 로그아웃 방지)
     */
    public function logout()
    {
        if (CommonClass::checkCsrf()) {
            CommonClass::__deleteCookie('nUserNo');
        }

        CommonClass::moveUrl('/member/login');
    }

    /**
     * 로그인 후 돌아갈 주소 (내부 경로만 허용 → 외부 사이트로 보내는 오픈 리다이렉트 차단)
     */
    protected function getSafeRet() : String
    {
        $cRet = CommonClass::getRequest('ret');

        if (!is_string($cRet) || $cRet == '' || $cRet[0] != '/' || strpos($cRet, '//') === 0 || strpos($cRet, '\\') !== false) {
            return '/';
        }

        return $cRet;
    }

}
