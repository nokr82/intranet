<?php
namespace App\directory;

use App\BaseController;
use App\func\CommonClass;
use App\admin\DeptModel;
use App\member\MemberModel;

/**
 * 직원 디렉터리 (조직도)
 *   /directory                         부서별 직원 목록 + 검색 (?nDeptIdx=&sKeyword=)
 *   /directory/photo?nIdx=             프로필 사진 (로그인한 사람에게만)
 *
 * 모든 직원이 같은 정보를 봄 (직급별 권한 없음), 사용 중지된 직원은 보이지 않음
 */
Class DirectoryController extends BaseController
{
    protected $oDirectoryModel;

    public function __construct()
    {
        parent::__construct();

        $this->checkLogin();

        $this->oDirectoryModel = new DirectoryModel();
    }

    /**
     * 직원 목록
     */
    public function index()
    {
        $nDeptIdx = max( 0, intval( CommonClass::getRequest('nDeptIdx') ) );
        $sKeyword = ProfilePolicy::cleanKeyword( CommonClass::getRequest('sKeyword') );

        $oDeptModel = new DeptModel();

        $this->layout( 'pc/directory/index', [
            'cPageTitle' => '직원 디렉터리',
            'aDeptList'  => $oDeptModel->getList( true ),
            'aMembers'   => $this->oDirectoryModel->getMembers( $nDeptIdx, $sKeyword ),
            'nDeptIdx'   => $nDeptIdx,
            'sKeyword'   => $sKeyword,
            'nTotal'     => $this->oDirectoryModel->countActive(),
        ] );
    }

    /**
     * 프로필 사진 보내기
     * - 사용 중지된 직원의 사진도 보냄 (관리자 화면 미리보기용), 없으면 404
     */
    public function photo()
    {
        $oMemberModel = new MemberModel();
        $aTarget      = $oMemberModel->getMember( intval( CommonClass::getRequest('nIdx') ) );
        $cPath        = is_array($aTarget) ? ProfilePhoto::path( (string)$aTarget['cPhoto'] ) : '';
        $aInfo        = $cPath != '' ? @getimagesize( $cPath ) : false;

        if ($aInfo === false) {
            http_response_code(404);
            exit;
        }

        header( 'Content-Type: '.$aInfo['mime'] );
        header( 'Content-Length: '.filesize( $cPath ) );
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Cache-Control: private, max-age=3600' );
        readfile( $cPath );
        exit;
    }
}
