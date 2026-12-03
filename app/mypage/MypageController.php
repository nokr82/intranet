<?php
namespace App\mypage;

use App\BaseController;
use App\func\CommonClass;
use App\member\MemberModel;

/**
 * 내 정보
 *   /mypage               내 정보 + 비밀번호 변경 화면
 *   /mypage/passwordProc  비밀번호 변경 (POST)
 */
Class MypageController extends BaseController
{
    protected $oMemberModel;

    public function __construct()
    {
        parent::__construct();

        $this->checkLogin();

        $this->oMemberModel = new MemberModel();
    }

    /**
     * 내 정보 화면
     * - 임시 비밀번호 상태면 BaseController 가 다른 페이지 접근 시 여기로 보냄
     */
    public function index()
    {
        $this->layout( 'pc/mypage/index', [ 'cPageTitle' => '내 정보' ] );
    }

    /**
     * 비밀번호 변경
     */
    public function passwordProc()
    {
        $this->checkPost();

        $aMe   = $this->viewClass->__getShareDataVal('member');
        $nIdx  = intval( $aMe['nIdx'] );

        $cNowPass = CommonClass::getRequest('cNowPass');
        $cNewPass = CommonClass::getRequest('cNewPass');
        $cNewPass2 = CommonClass::getRequest('cNewPass2');

        if (!is_string($cNowPass) || !is_string($cNewPass) || !is_string($cNewPass2)) {
            CommonClass::alertMove('입력값이 올바르지 않습니다.');
        }

        // 현재 비밀번호 확인 (쿠키를 훔친 사람이 비밀번호까지 바꾸는 것 방지)
        $oCommon = new CommonClass();
        if (!$oCommon->verifyPass( $cNowPass, $this->oMemberModel->getPassHash( $nIdx ) )) {
            CommonClass::alertMove('현재 비밀번호가 올바르지 않습니다.');
        }

        if ($cNewPass !== $cNewPass2) {
            CommonClass::alertMove('새 비밀번호와 확인이 일치하지 않습니다.');
        }

        $cRuleMsg = CommonClass::checkPassRule( $cNewPass );
        if ($cRuleMsg != '') {
            CommonClass::alertMove( $cRuleMsg );
        }

        if ($cNewPass === $cNowPass) {
            CommonClass::alertMove('현재 비밀번호와 다른 비밀번호를 입력해 주세요.');
        }

        // 고정 임시 비밀번호는 모두가 아는 값이므로 본인 비밀번호로 쓸 수 없음
        if ($cNewPass === 'test1234') {
            CommonClass::alertMove('임시 비밀번호와 같은 비밀번호는 사용할 수 없습니다.');
        }

        if (strtolower($cNewPass) === strtolower($aMe['cUserId'])) {
            CommonClass::alertMove('아이디와 같은 비밀번호는 사용할 수 없습니다.');
        }

        if (!$this->oMemberModel->setPassword( $nIdx, $cNewPass, 'N' )) {
            CommonClass::alertMove('비밀번호 변경에 실패했습니다.');
        }

        CommonClass::alertMove( '비밀번호가 변경되었습니다.', $aMe['emPassChange'] == 'Y' ? '/' : '/mypage' );
    }

}
