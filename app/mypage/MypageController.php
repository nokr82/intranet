<?php
namespace App\mypage;

use App\BaseController;
use App\func\CommonClass;
use App\member\MemberModel;
use App\directory\ProfilePolicy;
use App\directory\ProfilePhoto;

/**
 * 내 정보
 *   /mypage               내 정보 + 비밀번호 변경 화면
 *   /mypage/passwordProc  비밀번호 변경 (POST)
 *   /mypage/profileProc   프로필 수정 : 사진·연락처·담당 업무·소개 (POST, 본인만)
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

        if (!$this->oMemberModel->setPassword( $nIdx, $cNewPass, 'N' )) {
            CommonClass::alertMove('비밀번호 변경에 실패했습니다.');
        }

        // 비밀번호가 바뀌면 기존 쿠키는 모두 무효 → 지금 이 브라우저만 새로 발급
        $this->setLoginCookie( $nIdx, $this->oMemberModel->getPassHash( $nIdx ) );

        CommonClass::alertMove( '비밀번호가 변경되었습니다.', $aMe['emPassChange'] == 'Y' ? '/' : '/mypage' );
    }

    /**
     * 프로필 수정 (직원 디렉터리에 보이는 정보)
     * - 로그인한 본인 번호로만 저장 (요청 값의 회원 번호는 쓰지 않음)
     * - 이름·부서·직급·이메일·권한은 관리자만 바꿈
     * - 새 사진을 올리거나 사진을 지우면 이전 파일 삭제
     */
    public function profileProc()
    {
        $this->checkPost();

        $aMe  = $this->viewClass->__getShareDataVal('member');
        $nIdx = intval( $aMe['nIdx'] );

        $aIn = [];
        foreach ([ 'cPhone', 'cDuty', 'cIntro' ] As $cKey) {
            $vVal = CommonClass::getRequest($cKey);
            $aIn[$cKey] = is_string($vVal) ? trim($vVal) : '';
        }

        $cRuleMsg = ProfilePolicy::checkProfile( $aIn['cPhone'], $aIn['cDuty'], $aIn['cIntro'] );
        if ($cRuleMsg != '') {
            CommonClass::alertMove( $cRuleMsg );
        }

        $aParam   = $aIn;
        $cOldFile = (string)$aMe['cPhoto'];

        // 새 사진 (파일을 고르지 않았으면 UPLOAD_ERR_NO_FILE)
        $cNewFile = '';
        if (isset($_FILES['cPhoto']) && is_array($_FILES['cPhoto']) && !is_array($_FILES['cPhoto']['error'])
            && $_FILES['cPhoto']['error'] != UPLOAD_ERR_NO_FILE) {
            $aUpload = ProfilePhoto::save( $_FILES['cPhoto'] );
            if (!$aUpload['result']) {
                CommonClass::alertMove( $aUpload['msg'] );
            }
            $cNewFile = $aParam['cPhoto'] = $aUpload['cFileName'];
        }
        else if (CommonClass::getRequest('emPhotoDel') === 'Y') {
            $aParam['cPhoto'] = '';
        }

        if (!$this->oMemberModel->updateMember( $nIdx, $aParam )) {
            ProfilePhoto::delete( $cNewFile );
            CommonClass::alertMove('저장에 실패했습니다.');
        }

        // 사진이 바뀌었으면 이전 파일 정리
        if (isset($aParam['cPhoto']) && $cOldFile != '' && $cOldFile !== $aParam['cPhoto']) {
            ProfilePhoto::delete( $cOldFile );
        }

        CommonClass::alertMove( '프로필을 저장했습니다.', '/mypage' );
    }

}
