<?php
namespace App;

use App\TplViewClass;
use App\func\CommonClass;
use App\member\MemberModel;
use App\member\LoginToken;
use App\admin\SettingModel;
use App\board\BoardModel;

/**
 * 모든 컨트롤러의 부모 (꿀파일 BaseController 구조 동일)
 * - 로그인 쿠키 확인 → member 공유
 * - 회사 설정(회사명·로고·대표색) → setting 공유 (header 에서 사용)
 */
Class BaseController extends TplViewClass
{
    public $viewClass;

    public function __construct()
    {
        $this->viewClass = new TplViewClass();

        // 회사 설정 (모든 화면 공통)
        $oSettingModel = new SettingModel();
        $this->viewClass->__setShareData( [ 'setting' => $oSettingModel->getSettingAll() ] );

        // 로그인 쿠키 확인 : 쿠키값 = 암호화(LoginToken)
        $nUserNo = 0;
        $aToken  = null;
        $cCookie = CommonClass::__getCookie('nUserNo');

        if ($cCookie != '') {
            $aToken = LoginToken::read( CommonClass::opensslDecrypt2( $cCookie ), time() );

            if ($aToken !== null) {
                $nUserNo = $aToken['nUserNo'];
            }
            else {
                // 만료·위조 쿠키 정리
                CommonClass::__deleteCookie('nUserNo');
            }
        }

        if ($nUserNo > 0) {
            $oMemberModel = new MemberModel();
            $aMember = $oMemberModel->getMember( $nUserNo );

            // 탈퇴·정지 회원, 비밀번호가 바뀐 뒤의 옛 쿠키는 즉시 로그아웃
            if (is_array($aMember) && $aMember['emUse'] == 'Y'
                && LoginToken::isSamePass( $aToken['cMark'], $oMemberModel->getPassHash( $nUserNo ) )) {
                $this->viewClass->__setShareData( [ 'nUserNo' => $nUserNo ] );
                $this->viewClass->__setShareData( [ 'member' => $aMember ] );

                // 왼쪽 메뉴에 보여줄 게시판 (읽기 권한 있는 것만)
                // ajax(메신저 폴링 등)는 화면을 그리지 않으므로 생략 → 2~3초마다 오는 요청의 쿼리 수 줄이기
                $aBoardMenu = [];
                if (!CommonClass::checkAjax()) {
                    $oBoardModel = new BoardModel();
                    $aBoardMenu  = $oBoardModel->getReadableList( $aMember );
                }
                $this->viewClass->__setShareData( [ 'aBoardMenu' => $aBoardMenu ] );

                // 임시 비밀번호 상태면 비밀번호 변경 화면 외에는 못 쓰게 함
                if ($aMember['emPassChange'] == 'Y') {
                    $this->forcePassChange();
                }
            }
            else {
                CommonClass::__deleteCookie('nUserNo');
            }
        }

        // CSRF 토큰 쿠키를 화면 출력 전에 미리 발급 (출력 후에는 쿠키를 보낼 수 없음)
        $this->viewClass->__setShareData( [ 'cCsrfToken' => CommonClass::csrfToken() ] );

        // 현재 메뉴 (sidebar 활성 표시용) : /board/list → board
        $aPath = explode( '/', parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) );
        $this->viewClass->__setShareData( [ 'cMenu' => isset($aPath[1]) && $aPath[1] != '' ? $aPath[1] : 'index' ] );
    }

    /**
     * 로그인 쿠키 발급 (로그인, 본인 비밀번호 변경 후)
     */
    protected function setLoginCookie( int $nUserNo, String $cPassHash ) : void
    {
        $nExpire = time() + CommonClass::getConfig('site')['nLoginExpire'];
        $cValue  = CommonClass::opensslEncrypt2( LoginToken::make( $nUserNo, $nExpire, $cPassHash ) );

        CommonClass::__setCookie( 'nUserNo', $cValue, $nExpire );
    }

    /**
     * 비밀번호 변경 강제 : 허용된 주소가 아니면 내 정보(비밀번호 변경)로 이동
     */
    protected function forcePassChange()
    {
        $cPath  = rtrim( parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ), '/' );
        $aAllow = [ '/mypage', '/mypage/index', '/mypage/passwordProc', '/member/logout' ];

        if (in_array( $cPath, $aAllow, true )) {
            return;
        }

        if (CommonClass::checkAjax()) {
            CommonClass::jsonOut( [ 'result' => false, 'msg' => '비밀번호를 먼저 변경해 주세요.' ] );
        }

        CommonClass::moveUrl('/mypage');
    }

    public function display( String $cPath, $values=[] )
    {
        if ($this->viewClass == '') {
            $this->viewClass = new TplViewClass();
        }

        return $this->viewClass->views( $cPath, $values );
    }

    /**
     * header + 본문 + bottom 출력 (관리자형 레이아웃)
     */
    public function layout( String $cPath, $values=[] )
    {
        // 뷰는 GET/POST 값도 변수로 풀기 때문에(꿀파일 방식), 선택 변수는 여기서 기본값을 꼭 채움
        // → ?aPageJs[]=외부스크립트 처럼 주소로 값을 끼워 넣는 것 차단 (컨트롤러 값이 요청값보다 우선)
        $values += [
            'cPageTitle'   => '',
            'aPageCss'     => [],
            'aPageJs'      => [],
            'nCurBoardIdx' => intval( $this->viewClass->__getShareDataVal('nCurBoardIdx') ),
        ];

        echo $this->viewClass->views('pc/inc/header', $values);
        echo $this->viewClass->views($cPath, $values);
        echo $this->viewClass->views('pc/inc/bottom', $values);
    }

    public function loginYN()
    {
        return intval($this->viewClass->__getShareDataVal('nUserNo')) > 0;
    }

    /**
     * 로그인 필수 페이지 : 미로그인 시 로그인 화면으로
     */
    public function checkLogin()
    {
        if (!$this->loginYN()) {
            if (CommonClass::checkAjax()) {
                CommonClass::jsonOut( [ 'result' => false, 'msg' => '로그인이 필요합니다.', 'login' => false ] );
            }
            CommonClass::moveUrl( '/member/login?ret='.urlencode( $_SERVER['REQUEST_URI'] ) );
        }
    }

    /**
     * 관리자 전용 페이지
     */
    public function checkAdmin()
    {
        $this->checkLogin();

        $aMember = $this->viewClass->__getShareDataVal('member');

        if (!is_array($aMember) || $aMember['emLevel'] != 'ADMIN') {
            CommonClass::alertMove( '관리자만 접근할 수 있습니다.', '/' );
        }
    }

    /**
     * POST + CSRF 확인 (등록·수정·삭제 처리 메서드 첫 줄에서 호출)
     */
    public function checkPost()
    {
        // post_max_size 를 넘으면 PHP 가 $_POST·$_FILES 를 통째로 비움 → 토큰 오류처럼 보이므로 따로 안내
        if ((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '') == 'POST' && empty($_POST) && empty($_FILES)
            && isset($_SERVER['CONTENT_LENGTH']) && intval($_SERVER['CONTENT_LENGTH']) > 0) {
            $cMsg = '전송 용량이 서버 제한(post_max_size '.ini_get('post_max_size').')을 넘었습니다. 파일 크기를 줄여 주세요.';
            if (CommonClass::checkAjax()) {
                CommonClass::jsonOut( [ 'result' => false, 'msg' => $cMsg ] );
            }
            CommonClass::alertMove( $cMsg );
        }

        if ((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '') != 'POST' || !CommonClass::checkCsrf()) {
            if (CommonClass::checkAjax()) {
                CommonClass::jsonOut( [ 'result' => false, 'msg' => '잘못된 요청입니다. 새로고침 후 다시 시도해 주세요.' ] );
            }
            CommonClass::alertMove( '잘못된 요청입니다. 새로고침 후 다시 시도해 주세요.' );
        }
    }

}
