<?php
namespace App\admin;

use App\BaseController;
use App\func\CommonClass;
use App\admin\SettingModel;
use App\admin\DeptModel;
use App\member\MemberModel;
use App\board\BoardModel;
use App\resource\ResourceModel;
use App\mail\MailAddress;
use App\mail\MailQueue;
use App\directory\ProfilePolicy;
use App\directory\ProfilePhoto;

/**
 * 관리자
 *   /admin/setting          회사 설정 화면 (회사명·로고·파비콘·대표색)
 *   /admin/settingProc      회사 설정 저장 (POST)
 *   /admin/member           사용자 목록
 *   /admin/memberForm       사용자 등록·수정 화면 (?nIdx= 있으면 수정)
 *   /admin/memberProc       사용자 등록·수정 저장 (POST)
 *   /admin/memberPassReset  임시 비밀번호 발급 (POST)
 *   /admin/mailBulkCreate   사용 중인 직원 메일 계정 일괄 생성 요청 (POST)
 *   /admin/dept             부서 목록·등록·수정
 *   /admin/deptProc         부서 저장 (POST)
 *   /admin/resource         자원(회의실·장비) 목록·등록·수정
 *   /admin/resourceProc     자원 저장 (POST)
 *   /admin/resourceDelete   자원 삭제 (POST)
 *   /admin/board            게시판 목록
 *   /admin/boardForm        게시판 등록·수정 화면 (?nIdx= 있으면 수정)
 *   /admin/boardProc        게시판 저장 (POST)
 */
Class AdminController extends BaseController
{
    protected $oSettingModel;
    protected $oMemberModel;
    protected $oDeptModel;
    protected $oBoardModel;
    protected $oResourceModel;

    // 로고 저장 폴더 (웹에서 바로 보여야 하므로 public 안)
    protected $cLogoDir = __DIR__.'/../../public/upload/logo/';

    public function __construct()
    {
        parent::__construct();

        $this->checkAdmin();

        $this->oSettingModel = new SettingModel();
        $this->oMemberModel  = new MemberModel();
        $this->oDeptModel    = new DeptModel();
        $this->oBoardModel   = new BoardModel();
        $this->oResourceModel = new ResourceModel();
    }

    public function index()
    {
        CommonClass::moveUrl('/admin/setting');
    }

    /**
     * 회사 설정 화면
     */
    public function setting()
    {
        $this->layout( 'pc/admin/setting', [ 'cPageTitle' => '회사 설정' ] );
    }

    /**
     * 회사 설정 저장
     */
    public function settingProc()
    {
        $this->checkPost();

        $aSetting = $this->viewClass->__getShareDataVal('setting');

        // 회사명
        $cCompanyName = CommonClass::getRequest('cCompanyName');
        if (!is_string($cCompanyName) || $cCompanyName == '' || mb_strlen($cCompanyName) > 50) {
            CommonClass::alertMove('회사명은 1~50자로 입력해 주세요.');
        }

        // 대표색 (#RRGGBB 만 허용 → CSS 에 그대로 넣어도 안전)
        $cMainColor = CommonClass::getRequest('cMainColor');
        if (!is_string($cMainColor) || !preg_match('/^#[0-9a-fA-F]{6}$/', $cMainColor)) {
            CommonClass::alertMove('대표색 형식이 올바르지 않습니다.');
        }

        // 사내 메일 (기본 꺼짐)
        $cMailUse = CommonClass::getRequest('emMailUse');
        if (!in_array($cMailUse, [ 'Y', 'N' ], true)) {
            CommonClass::alertMove('메일 사용 여부 값이 올바르지 않습니다.');
        }

        $cMailDomain = CommonClass::getRequest('cMailDomain');
        $cMailDomain = is_string($cMailDomain) ? strtolower(trim($cMailDomain)) : '';
        if ($cMailDomain != '' && (strlen($cMailDomain) > 100 || !preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $cMailDomain))) {
            CommonClass::alertMove('메일 도메인 형식이 올바르지 않습니다. (예: example.com)');
        }

        $cWebmailUrl = CommonClass::getRequest('cWebmailUrl');
        $cWebmailUrl = is_string($cWebmailUrl) ? rtrim(trim($cWebmailUrl), '/') : '';
        if ($cWebmailUrl != '' && (strlen($cWebmailUrl) > 200 || !preg_match('#^https://[^\s/?\#]+(/[^\s?\#]*)?$#', $cWebmailUrl) || filter_var($cWebmailUrl, FILTER_VALIDATE_URL) === false)) {
            CommonClass::alertMove('웹메일 주소는 https:// 로 시작하는 주소로 입력해 주세요.');
        }

        if ($cMailUse == 'Y' && ($cMailDomain == '' || $cWebmailUrl == '')) {
            CommonClass::alertMove('메일을 사용하려면 메일 도메인과 웹메일 주소를 입력해 주세요.');
        }

        // 로고 / 파비콘 업로드 (선택)
        $aUpload = [];
        foreach ([ 'cLogoFile' => 'logo', 'cFaviconFile' => 'favicon' ] As $cKey => $cPrefix) {
            if (isset($_FILES[$cKey]) && $_FILES[$cKey]['error'] != UPLOAD_ERR_NO_FILE) {
                $aResult = CommonClass::uploadImage( $_FILES[$cKey], $this->cLogoDir, $cPrefix );

                if ($aResult['result'] !== true) {
                    CommonClass::alertMove( $aResult['msg'] );
                }
                $aUpload[$cKey] = $aResult['cFileName'];
            }
        }

        // 로고 삭제 체크
        if (CommonClass::getRequest('bLogoDel') == 'Y' && !isset($aUpload['cLogoFile'])) {
            $aUpload['cLogoFile'] = '';
        }

        // 저장
        $this->oSettingModel->setSetting( 'cCompanyName', $cCompanyName );
        $this->oSettingModel->setSetting( 'cMainColor', $cMainColor );
        $this->oSettingModel->setSetting( 'emMailUse', $cMailUse );
        $this->oSettingModel->setSetting( 'cMailDomain', $cMailDomain );
        $this->oSettingModel->setSetting( 'cWebmailUrl', $cWebmailUrl );

        foreach ($aUpload As $cKey => $cFileName) {
            $this->oSettingModel->setSetting( $cKey, $cFileName );

            // 예전 파일 삭제
            if (!empty($aSetting[$cKey]) && $aSetting[$cKey] != $cFileName) {
                $cOld = $this->cLogoDir.basename($aSetting[$cKey]);
                if (is_file($cOld)) { @unlink($cOld); }
            }
        }

        CommonClass::alertMove( '저장되었습니다.', '/admin/setting' );
    }

    /* =====================================================================
     * 사용자 관리
     * ===================================================================== */

    /**
     * 사용자 목록
     */
    public function member()
    {
        $aList = $this->oMemberModel->getList( [
            'nPage'    => CommonClass::getRequest('nPage'),
            'nDeptIdx' => CommonClass::getRequest('nDeptIdx'),
            'cUse'     => CommonClass::getRequest('cUse'),
            'sKeyword' => CommonClass::getRequest('sKeyword'),
        ] );

        $this->layout( 'pc/admin/member_list', [
            'cPageTitle' => '사용자 관리',
            'aList'      => $aList,
            'aDeptList'  => $this->oDeptModel->getList(),
        ] );
    }

    /**
     * 사용자 등록·수정 화면
     */
    public function memberForm()
    {
        $nIdx    = intval( CommonClass::getRequest('nIdx') );
        $aTarget = [];

        if ($nIdx > 0) {
            $aTarget = $this->oMemberModel->getMember( $nIdx );
            if (!is_array($aTarget)) {
                CommonClass::alertMove( '없는 사용자입니다.', '/admin/member' );
            }
        }

        $this->layout( 'pc/admin/member_form', [
            'cPageTitle' => $nIdx > 0 ? '사용자 수정' : '사용자 등록',
            'aTarget'    => $aTarget,
            'aDeptList'  => $this->oDeptModel->getList( true ),
        ] );
    }

    /**
     * 사용자 등록·수정 저장
     * - 등록 : 임시 비밀번호를 자동 발급해서 한 번만 보여줌 (관리자가 직원에게 전달)
     * - 수정 : 비밀번호는 건드리지 않음 (초기화는 memberPassReset)
     */
    public function memberProc()
    {
        $this->checkPost();

        $nIdx    = intval( CommonClass::getRequest('nIdx') );
        $aMe     = $this->viewClass->__getShareDataVal('member');
        $bIsSelf = $nIdx > 0 && $nIdx == intval($aMe['nIdx']);

        // 입력값 정리 (배열로 넘어오는 등 이상한 값은 빈 문자열)
        $aIn = [];
        foreach ([ 'cUserId', 'cName', 'cPosition', 'cPhone', 'cEmail', 'cDuty', 'cIntro', 'emLevel', 'emUse' ] As $cKey) {
            $vVal = CommonClass::getRequest($cKey);
            $aIn[$cKey] = is_string($vVal) ? trim($vVal) : '';
        }
        $nDeptIdx = intval( CommonClass::getRequest('nDeptIdx') );

        // ---- 검증 ----
        if ($aIn['cName'] == '' || mb_strlen($aIn['cName']) > 50) {
            CommonClass::alertMove('이름은 1~50자로 입력해 주세요.');
        }
        if (!$this->oDeptModel->isUseDept( $nDeptIdx )) {
            CommonClass::alertMove('부서를 선택해 주세요.');
        }
        if (mb_strlen($aIn['cPosition']) > 50) {
            CommonClass::alertMove('직급은 50자 이하로 입력해 주세요.');
        }
        if ($aIn['cPhone'] != '' && !preg_match('/^[0-9\-+ ]{1,20}$/', $aIn['cPhone'])) {
            CommonClass::alertMove('연락처는 숫자와 - 만 입력해 주세요.');
        }
        if ($aIn['cEmail'] != '' && (strlen($aIn['cEmail']) > 100 || !filter_var($aIn['cEmail'], FILTER_VALIDATE_EMAIL))) {
            CommonClass::alertMove('이메일 형식이 올바르지 않습니다.');
        }
        // 담당 업무·한 줄 소개 길이 (연락처 규칙도 같이 확인 : 내 정보와 같은 검증)
        $cProfileMsg = ProfilePolicy::checkProfile( $aIn['cPhone'], $aIn['cDuty'], $aIn['cIntro'] );
        if ($cProfileMsg != '') {
            CommonClass::alertMove( $cProfileMsg );
        }
        if (!in_array($aIn['emLevel'], [ 'ADMIN', 'USER' ], true) || !in_array($aIn['emUse'], [ 'Y', 'N' ], true)) {
            CommonClass::alertMove('권한 또는 사용 여부 값이 올바르지 않습니다.');
        }

        $aParam = [
            'cName'     => $aIn['cName'],
            'nDeptIdx'  => $nDeptIdx,
            'cPosition' => $aIn['cPosition'],
            'cPhone'    => $aIn['cPhone'],
            'cEmail'    => $aIn['cEmail'],
            'cDuty'     => $aIn['cDuty'],
            'cIntro'    => $aIn['cIntro'],
            'emLevel'   => $aIn['emLevel'],
            'emUse'     => $aIn['emUse'],
        ];

        // ---- 수정 ----
        if ($nIdx > 0) {
            $aTarget = $this->oMemberModel->getMember( $nIdx );
            if (!is_array($aTarget)) {
                CommonClass::alertMove( '없는 사용자입니다.', '/admin/member' );
            }

            // 본인 권한·사용 여부는 바꿀 수 없음 (실수로 스스로 잠기는 것 방지)
            if ($bIsSelf && ($aIn['emLevel'] != $aTarget['emLevel'] || $aIn['emUse'] != $aTarget['emUse'])) {
                CommonClass::alertMove('본인 계정의 권한·사용 여부는 바꿀 수 없습니다. 다른 관리자에게 요청하세요.');
            }

            // 마지막 관리자 보호 : 지금 사용 중인 관리자인데 관리자가 아니게 되는 경우
            $bWasActiveAdmin = $aTarget['emLevel'] == 'ADMIN' && $aTarget['emUse'] == 'Y';
            $bWillBeAdmin    = $aIn['emLevel'] == 'ADMIN' && $aIn['emUse'] == 'Y';

            if ($bWasActiveAdmin && !$bWillBeAdmin && $this->oMemberModel->countActiveAdmin( $nIdx ) == 0) {
                CommonClass::alertMove('마지막 관리자입니다. 다른 관리자를 먼저 지정해 주세요.');
            }

            // 프로필 사진 삭제 (부적절한 사진 내리기 : 사진 올리기는 본인만)
            $bPhotoDel = CommonClass::getRequest('emPhotoDel') === 'Y' && $aTarget['cPhoto'] != '';
            if ($bPhotoDel) {
                $aParam['cPhoto'] = '';
            }

            if (!$this->oMemberModel->updateMember( $nIdx, $aParam )) {
                CommonClass::alertMove('저장에 실패했습니다.');
            }
            if ($bPhotoDel) {
                ProfilePhoto::delete( (string)$aTarget['cPhoto'] );
            }

            // 사용 여부가 바뀌면 메일 계정 요청 (메일 꺼짐이면 아무것도 하지 않음)
            $cMailNote = $this->mailRequestNote( MailAddress::planUseChange( (string)$aTarget['emUse'], $aIn['emUse'] ), (string)$aTarget['cUserId'] );

            CommonClass::alertMove( '저장되었습니다.'.$cMailNote, '/admin/memberForm?nIdx='.$nIdx );
        }

        // ---- 등록 ----
        // 아이디 규칙은 메일 사용 여부와 상관없이 항상 적용 (메일 주소 앞부분으로 쓰일 수 있으므로)
        if (!MailAddress::isValidLocal($aIn['cUserId'])) {
            CommonClass::alertMove('아이디는 영문 소문자·숫자·_ . 로 3~30자이며, 점은 처음·끝·연속으로 쓸 수 없습니다.');
        }
        if ($this->oMemberModel->existUserId( $aIn['cUserId'] )) {
            CommonClass::alertMove('이미 사용 중인 아이디입니다.');
        }

        $cTempPass = 'test1234';
        $oCommon   = new CommonClass();

        $nNewIdx = $this->oMemberModel->insertMember( $aParam + [
            'cUserId'      => $aIn['cUserId'],
            'cPass'        => $oCommon->makeUserPass( $cTempPass ),
            'emPassChange' => 'Y',                  // 첫 로그인 때 변경 강제
            'dtDate'       => date('Y-m-d H:i:s'),
        ] );

        if ($nNewIdx < 1) {
            CommonClass::alertMove('등록에 실패했습니다.');
        }

        // 등록 직후 메일 계정 생성 요청 (사용 중인 직원만)
        $cMailNote = $aIn['emUse'] == 'Y' ? $this->mailRequestNote( 'add', $aIn['cUserId'] ) : '';

        CommonClass::alertMove(
            "등록되었습니다.\n\n아이디 : {$aIn['cUserId']}\n임시 비밀번호 : {$cTempPass}\n\n첫 로그인 때 비밀번호 변경 화면이 뜹니다.".$cMailNote,
            '/admin/memberForm?nIdx='.$nNewIdx
        );
    }

    /**
     * 메일 기능이 켜져 있고 도메인이 있으면 도메인, 아니면 빈 문자열
     */
    protected function getMailDomain() : string
    {
        $aSetting = $this->viewClass->__getShareDataVal('setting');

        if (!is_array($aSetting) || ($aSetting['emMailUse'] ?? 'N') !== 'Y') {
            return '';
        }

        return (string)($aSetting['cMailDomain'] ?? '');
    }

    /**
     * 직원 저장 후 메일 계정 요청을 큐에 남기고, alert 에 덧붙일 문구를 돌려준다.
     * - 메일 꺼짐이거나 요청할 게 없으면 빈 문자열 (큐 파일도 만들지 않음)
     * - 큐 쓰기 실패는 직원 저장을 막지 않고 안내 문구만 붙인다
     */
    protected function mailRequestNote( string $cAction, string $cUserId ) : string
    {
        $cDomain = $this->getMailDomain();

        if ($cAction == '' || $cDomain == '') {
            return '';
        }

        $cEmail = MailAddress::toAddress( $cUserId, $cDomain );

        if ($cEmail == '') {
            return "\n\n이 아이디는 메일 주소 규칙에 맞지 않아 메일 계정을 만들지 않았습니다.";
        }

        $oQueue = new MailQueue( MailQueue::defaultDir() );

        if (!$oQueue->request( $cAction, $cEmail )) {
            return "\n\n메일 계정 반영 실패, 일괄 생성 버튼으로 다시 시도";
        }

        return "\n\n메일 계정은 1분 안에 반영됩니다.";
    }

    /**
     * 사용 중인 직원 전체의 메일 계정 생성 요청 (이미 있는 계정은 서버 스크립트가 건너뜀)
     */
    public function mailBulkCreate()
    {
        $this->checkPost();

        $cDomain = $this->getMailDomain();
        if ($cDomain == '') {
            CommonClass::alertMove( '메일 기능이 꺼져 있거나 메일 도메인이 비어 있습니다.', '/admin/setting' );
        }

        $oQueue  = new MailQueue( MailQueue::defaultDir() );
        $nOk     = 0;
        $nFail   = 0;
        $aSkip   = [];

        foreach ($this->oMemberModel->getActiveUserIds() As $cUserId) {
            $cEmail = MailAddress::toAddress( $cUserId, $cDomain );

            if ($cEmail == '') {
                $aSkip[] = $cUserId;
            }
            elseif ($oQueue->request( 'add', $cEmail )) {
                $nOk++;
            }
            else {
                $nFail++;
            }
        }

        $cMsg = "요청 {$nOk}건";
        if (COUNT($aSkip) > 0) {
            $cMsg .= ', 건너뛴 아이디: '.implode(', ', array_slice($aSkip, 0, 30));
            if (COUNT($aSkip) > 30) { $cMsg .= ' 외 '.(COUNT($aSkip) - 30).'개'; }
        }
        if ($nFail > 0) {
            $cMsg .= "\n\n큐 쓰기에 실패한 요청이 {$nFail}건 있습니다. mailqueue 폴더 권한을 확인한 뒤 다시 시도해 주세요.";
        }

        CommonClass::alertMove( $cMsg, '/admin/setting' );
    }

    /**
     * 임시 비밀번호 발급 (비밀번호 초기화)
     */
    public function memberPassReset()
    {
        $this->checkPost();

        $nIdx    = intval( CommonClass::getRequest('nIdx') );
        $aTarget = $this->oMemberModel->getMember( $nIdx );

        if (!is_array($aTarget)) {
            CommonClass::alertMove( '없는 사용자입니다.', '/admin/member' );
        }

        $cTempPass = 'test1234';

        if (!$this->oMemberModel->setPassword( $nIdx, $cTempPass, 'Y' )) {
            CommonClass::alertMove('비밀번호 초기화에 실패했습니다.');
        }

        CommonClass::alertMove(
            "임시 비밀번호가 발급되었습니다.\n\n아이디 : {$aTarget['cUserId']}\n임시 비밀번호 : {$cTempPass}\n\n다음 로그인 때 비밀번호 변경 화면이 뜹니다.",
            '/admin/memberForm?nIdx='.$nIdx
        );
    }

    /* =====================================================================
     * 부서 관리
     * ===================================================================== */

    /**
     * 부서 목록 (같은 화면에서 등록·수정)
     */
    public function dept()
    {
        $this->layout( 'pc/admin/dept', [
            'cPageTitle' => '부서 관리',
            'aDeptList'  => $this->oDeptModel->getList(),
        ] );
    }

    /**
     * 부서 저장 (nIdx 없으면 등록, 있으면 수정)
     */
    public function deptProc()
    {
        $this->checkPost();

        $nIdx  = intval( CommonClass::getRequest('nIdx') );
        $cName = CommonClass::getRequest('cName');
        $cName = is_string($cName) ? trim($cName) : '';
        $nSort = intval( CommonClass::getRequest('nSort') );
        $cUse  = CommonClass::getRequest('emUse');

        if ($cName == '' || mb_strlen($cName) > 50) {
            CommonClass::alertMove('부서명은 1~50자로 입력해 주세요.');
        }
        if ($this->oDeptModel->existName( $cName, $nIdx )) {
            CommonClass::alertMove('이미 있는 부서명입니다.');
        }

        // 등록
        if ($nIdx < 1) {
            if (!$this->oDeptModel->insertDept( $cName, $nSort )) {
                CommonClass::alertMove('등록에 실패했습니다.');
            }
            CommonClass::alertMove( '등록되었습니다.', '/admin/dept' );
        }

        // 수정
        $aDept = $this->oDeptModel->getDept( $nIdx );
        if (!is_array($aDept)) {
            CommonClass::alertMove( '없는 부서입니다.', '/admin/dept' );
        }

        $cUse = in_array($cUse, [ 'Y', 'N' ], true) ? $cUse : $aDept['emUse'];

        // 소속 인원이 있으면 사용 중지 불가 (소속 없는 직원이 생기는 것 방지)
        if ($cUse == 'N' && $aDept['emUse'] == 'Y') {
            $nCnt = $this->oDeptModel->countMember( $nIdx );
            if ($nCnt > 0) {
                CommonClass::alertMove("소속 직원 {$nCnt}명이 있어 사용 중지할 수 없습니다. 먼저 다른 부서로 옮겨 주세요.");
            }
        }

        if (!$this->oDeptModel->updateDept( $nIdx, [ 'cName' => $cName, 'nSort' => $nSort, 'emUse' => $cUse ] )) {
            CommonClass::alertMove('저장에 실패했습니다.');
        }

        CommonClass::alertMove( '저장되었습니다.', '/admin/dept' );
    }

    /* =====================================================================
     * 자원 관리 (회의실·공용 장비)
     * ===================================================================== */

    /**
     * 자원 목록 (같은 화면에서 등록·수정)
     */
    public function resource()
    {
        $this->layout( 'pc/admin/resource', [
            'cPageTitle'    => '자원 관리',
            'aResourceList' => $this->oResourceModel->getList(),
            'aTypeName'     => ResourceModel::$aTypeName,
        ] );
    }

    /**
     * 자원 저장 (nIdx 없으면 등록, 있으면 수정)
     * 빼기 = 사용 중지 : 앞으로 남은 예약(사용 중 포함)이 있으면 불가
     */
    public function resourceProc()
    {
        $this->checkPost();

        $aIn = [];
        foreach ([ 'emType', 'cName', 'cDesc', 'cColor', 'emUse' ] As $cKey) {
            $vVal = CommonClass::getRequest($cKey);
            $aIn[$cKey] = is_string($vVal) ? trim($vVal) : '';
        }
        $nIdx  = intval( CommonClass::getRequest('nIdx') );
        $nSort = intval( CommonClass::getRequest('nSort') );

        if (!isset( ResourceModel::$aTypeName[ $aIn['emType'] ] )) {
            CommonClass::alertMove('종류를 확인해 주세요.');
        }
        if ($aIn['cName'] === '' || mb_strlen($aIn['cName']) > 50) {
            CommonClass::alertMove('이름은 1~50자로 입력해 주세요.');
        }
        if (mb_strlen($aIn['cDesc']) > 200) {
            CommonClass::alertMove('설명은 200자 이하로 입력해 주세요.');
        }
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $aIn['cColor'])) {
            CommonClass::alertMove('색상 값이 올바르지 않습니다.');
        }

        $aParam = [ 'emType' => $aIn['emType'], 'cName' => $aIn['cName'], 'cDesc' => $aIn['cDesc'], 'cColor' => $aIn['cColor'], 'nSort' => $nSort ];

        // 등록
        if ($nIdx < 1) {
            if ($this->oResourceModel->existName( $aIn['cName'], 0 )) {
                CommonClass::alertMove('이미 있는 이름입니다.');
            }
            if ($this->oResourceModel->insertResource( $aParam + [ 'emUse' => 'Y' ] ) < 1) {
                CommonClass::alertMove('등록에 실패했습니다.');
            }
            CommonClass::alertMove( '등록되었습니다.', '/admin/resource' );
        }

        // 수정
        $aRes = $this->oResourceModel->getResource( $nIdx );
        if (!is_array($aRes)) {
            CommonClass::alertMove( '없는 자원입니다.', '/admin/resource' );
        }

        $cUse = in_array($aIn['emUse'], [ 'Y', 'N' ], true) ? $aIn['emUse'] : $aRes['emUse'];

        // 사용 중인 것끼리만 이름 중복 확인 (중지 상태로 저장하면 확인 안 함)
        if ($cUse == 'Y' && $this->oResourceModel->existName( $aIn['cName'], $nIdx )) {
            CommonClass::alertMove('이미 있는 이름입니다.');
        }

        // 사용 중지 : 남은 예약이 있으면 불가 (예약 저장과 같은 잠금 안에서 확인·저장)
        if ($cUse == 'N' && $aRes['emUse'] == 'Y') {
            $aStop = $this->oResourceModel->disableLocked( $nIdx, $aParam, date('Y-m-d H:i:s') );
            if (!$aStop['result']) {
                CommonClass::alertMove( $aStop['msg'] );
            }
            CommonClass::alertMove( '저장되었습니다.', '/admin/resource' );
        }

        if (!$this->oResourceModel->updateResource( $nIdx, $aParam + [ 'emUse' => $cUse ] )) {
            CommonClass::alertMove('저장에 실패했습니다.');
        }

        CommonClass::alertMove( '저장되었습니다.', '/admin/resource' );
    }

    /**
     * 자원 삭제 (되돌릴 수 없음) : 앞으로 남은 예약(사용 중 포함)이 있으면 불가
     */
    public function resourceDelete()
    {
        $this->checkPost();

        $aDel = $this->oResourceModel->deleteLocked( intval( CommonClass::getRequest('nIdx') ), date('Y-m-d H:i:s') );
        if (!$aDel['result']) {
            CommonClass::alertMove( $aDel['msg'], '/admin/resource' );
        }

        CommonClass::alertMove( '삭제되었습니다.', '/admin/resource' );
    }

    /* =====================================================================
     * 게시판 관리
     * ===================================================================== */

    /**
     * 게시판 목록
     */
    public function board()
    {
        $this->layout( 'pc/admin/board_list', [
            'cPageTitle' => '게시판 관리',
            'aBoardList' => $this->oBoardModel->getAllList(),
        ] );
    }

    /**
     * 게시판 등록·수정 화면
     */
    public function boardForm()
    {
        $nIdx   = intval( CommonClass::getRequest('nIdx') );
        $aBoard = [];

        if ($nIdx > 0) {
            $aBoard = $this->oBoardModel->getBoard( $nIdx );
            if (!is_array($aBoard)) {
                CommonClass::alertMove( '없는 게시판입니다.', '/admin/board' );
            }
        }

        $this->layout( 'pc/admin/board_form', [
            'cPageTitle' => $nIdx > 0 ? '게시판 수정' : '게시판 만들기',
            'aBoard'     => $aBoard,
            'aDeptList'  => $this->oDeptModel->getList( true ),
        ] );
    }

    /**
     * 게시판 저장
     * - 삭제 기능 없음 : 글이 딸려 있으므로 '사용 안 함'으로 숨김
     */
    public function boardProc()
    {
        $this->checkPost();

        $nIdx = intval( CommonClass::getRequest('nIdx') );

        $aIn = [];
        foreach ([ 'cName', 'cDesc', 'emWriteLevel', 'emComment', 'emFile', 'emUse' ] As $cKey) {
            $vVal = CommonClass::getRequest($cKey);
            $aIn[$cKey] = is_string($vVal) ? trim($vVal) : '';
        }
        $nDeptIdx = intval( CommonClass::getRequest('nDeptIdx') );
        $nSort    = intval( CommonClass::getRequest('nSort') );

        if ($aIn['cName'] === '' || mb_strlen($aIn['cName']) > 50) {
            CommonClass::alertMove('게시판 이름은 1~50자로 입력해 주세요.');
        }
        if (mb_strlen($aIn['cDesc']) > 200) {
            CommonClass::alertMove('설명은 200자 이하로 입력해 주세요.');
        }
        if ($nDeptIdx > 0 && !$this->oDeptModel->isUseDept( $nDeptIdx )) {
            CommonClass::alertMove('공개 범위의 부서가 올바르지 않습니다.');
        }
        if (!in_array($aIn['emWriteLevel'], [ 'ALL', 'ADMIN' ], true)
            || !in_array($aIn['emComment'], [ 'Y', 'N' ], true)
            || !in_array($aIn['emFile'], [ 'Y', 'N' ], true)
            || !in_array($aIn['emUse'], [ 'Y', 'N' ], true)) {
            CommonClass::alertMove('설정 값이 올바르지 않습니다.');
        }

        $aParam = [
            'cName'        => $aIn['cName'],
            'cDesc'        => $aIn['cDesc'],
            'nDeptIdx'     => $nDeptIdx,
            'emWriteLevel' => $aIn['emWriteLevel'],
            'emComment'    => $aIn['emComment'],
            'emFile'       => $aIn['emFile'],
            'nSort'        => $nSort,
            'emUse'        => $aIn['emUse'],
        ];

        if ($nIdx > 0) {
            if (!is_array( $this->oBoardModel->getBoard( $nIdx ) )) {
                CommonClass::alertMove( '없는 게시판입니다.', '/admin/board' );
            }
            $bResult = $this->oBoardModel->updateBoard( $nIdx, $aParam );
        }
        else {
            $bResult = $this->oBoardModel->insertBoard( $aParam );
        }

        if (!$bResult) {
            CommonClass::alertMove('저장에 실패했습니다.');
        }

        CommonClass::alertMove( '저장되었습니다.', '/admin/board' );
    }

}
