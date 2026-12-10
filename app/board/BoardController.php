<?php
namespace App\board;

use App\BaseController;
use App\func\CommonClass;
use App\board\BoardModel;
use App\board\PostModel;
use App\board\CommentModel;
use App\board\LikeModel;
use App\board\PollModel;
use App\board\PollPolicy;

/**
 * 게시판
 *   /board                   첫 번째 게시판으로 이동
 *   /board/list?nBoardIdx=   글 목록
 *   /board/view?nIdx=        글 보기
 *   /board/write?nBoardIdx=  글쓰기 (?nIdx= 이면 수정)
 *   /board/writeProc         글 저장 (POST)
 *   /board/deleteProc        글 삭제 (POST)
 *   /board/download?nIdx=    첨부 다운로드
 *   /board/imageUpload       에디터 본문 이미지 업로드 (ajax POST)
 *   /board/commentProc       댓글 등록 (POST)
 *   /board/commentDelete     댓글 삭제 (POST)
 *   /board/likeProc          좋아요 누르기·취소 (ajax POST)
 *   /board/pollVoteProc      투표하기·바꾸기·취소 (ajax POST)
 *   /board/pollCloseProc     투표 지금 마감 (ajax POST)
 */
Class BoardController extends BaseController
{
    protected $oBoardModel;
    protected $oPostModel;
    protected $oCommentModel;
    protected $oLikeModel;
    protected $oPollModel;
    protected $aMember;

    // 첨부 저장 폴더 (웹 루트 밖 → 주소로 직접 접근 불가, download 로만 받음)
    protected $cFileDir;
    // 에디터 이미지 저장 폴더 (본문에 바로 보여야 하므로 public 안, 파일명은 추측 불가한 랜덤)
    protected $cImageDir;

    public function __construct()
    {
        parent::__construct();

        $this->checkLogin();

        $this->oBoardModel   = new BoardModel();
        $this->oPostModel    = new PostModel();
        $this->oCommentModel = new CommentModel();
        $this->oLikeModel    = new LikeModel();
        $this->oPollModel    = new PollModel();
        $this->aMember       = $this->viewClass->__getShareDataVal('member');

        $this->cFileDir  = __DIR__.'/../../files/board/';
        $this->cImageDir = __DIR__.'/../../public/upload/editor/';
    }

    /**
     * 첫 번째 게시판으로 이동
     */
    public function index()
    {
        $aList = $this->oBoardModel->getReadableList( $this->aMember );

        if (COUNT($aList) == 0) {
            CommonClass::alertMove( '볼 수 있는 게시판이 없습니다.', '/' );
        }

        CommonClass::moveUrl( '/board/list?nBoardIdx='.intval($aList[0]['nIdx']) );
    }

    /**
     * 글 목록
     */
    public function list()
    {
        $aBoard = $this->getReadableBoard( intval( CommonClass::getRequest('nBoardIdx') ) );

        $aList = $this->oPostModel->getList( intval($aBoard['nIdx']), [
            'nPage'    => CommonClass::getRequest('nPage'),
            'sKey'     => CommonClass::getRequest('sKey'),
            'sKeyword' => CommonClass::getRequest('sKeyword'),
        ] );

        // 상단 고정글은 검색하지 않을 때 1페이지에만
        $aNotice = ($aList['nPage'] == 1 && $aList['sKeyword'] == '') ? $this->oPostModel->getNoticeList( intval($aBoard['nIdx']) ) : [];

        $this->viewClass->__setShareData( [ 'nCurBoardIdx' => intval($aBoard['nIdx']) ] );

        $this->layout( 'pc/board/list', [
            'cPageTitle' => $aBoard['cName'],
            'aBoard'     => $aBoard,
            'aList'      => $aList,
            'aNotice'    => $aNotice,
            'aPollPost'  => $this->oPollModel->getPostIdxWithPoll( array_column( array_merge( $aList['rows'], $aNotice ), 'nIdx' ) ),
            'bCanWrite'  => $this->oBoardModel->canWrite( $aBoard, $this->aMember ),
        ] );
    }

    /**
     * 글 보기
     */
    public function view()
    {
        $aPost  = $this->getPostOrFail( intval( CommonClass::getRequest('nIdx') ) );
        $aBoard = $this->getReadableBoard( intval($aPost['nBoardIdx']) );

        // 본인 글은 조회수에 넣지 않음
        if (intval($aPost['nMemberIdx']) != intval($this->aMember['nIdx'])) {
            $this->oPostModel->addHit( intval($aPost['nIdx']) );
            $aPost['nHit']++;
        }

        $this->viewClass->__setShareData( [ 'nCurBoardIdx' => intval($aBoard['nIdx']) ] );

        $this->layout( 'pc/board/view', [
            'cPageTitle' => $aBoard['cName'],
            'aBoard'     => $aBoard,
            'aPost'      => $aPost,
            'aFiles'     => $this->oPostModel->getFiles( intval($aPost['nIdx']) ),
            'aComments'  => $aBoard['emComment'] == 'Y' ? $this->oCommentModel->getList( intval($aPost['nIdx']) ) : [],
            'aLike'      => $this->oLikeModel->getInfo( intval($aPost['nIdx']), intval($this->aMember['nIdx']) ),
            'aPrevNext'  => $this->oPostModel->getPrevNext( intval($aBoard['nIdx']), intval($aPost['nIdx']) ),
            'bCanEdit'   => $this->canEditPost( $aPost ),
            'aPollView'  => $this->buildPollView( $aPost ),
            'bIsAdmin'   => $this->aMember['emLevel'] == 'ADMIN',
        ] );
    }

    /**
     * 글쓰기 / 수정 화면
     */
    public function write()
    {
        $nIdx  = intval( CommonClass::getRequest('nIdx') );
        $aPost = [];

        if ($nIdx > 0) {
            // 수정
            $aPost  = $this->getPostOrFail( $nIdx );
            $aBoard = $this->getReadableBoard( intval($aPost['nBoardIdx']) );

            if (!$this->canEditPost( $aPost )) {
                CommonClass::alertMove('본인 글만 수정할 수 있습니다.');
            }
        }
        else {
            // 새 글
            $aBoard = $this->getReadableBoard( intval( CommonClass::getRequest('nBoardIdx') ) );

            if (!$this->oBoardModel->canWrite( $aBoard, $this->aMember )) {
                CommonClass::alertMove('이 게시판에 글을 쓸 권한이 없습니다.');
            }
        }

        $this->viewClass->__setShareData( [ 'nCurBoardIdx' => intval($aBoard['nIdx']) ] );

        $this->layout( 'pc/board/write', [
            'cPageTitle' => $aBoard['cName'].($nIdx > 0 ? ' - 글 수정' : ' - 글쓰기'),
            'aBoard'     => $aBoard,
            'aPost'      => $aPost,
            'aFiles'     => $nIdx > 0 ? $this->oPostModel->getFiles( $nIdx ) : [],
            'bIsAdmin'   => $this->aMember['emLevel'] == 'ADMIN',
            'aConf'      => CommonClass::getConfig('site'),
            'aPollForm'  => $this->buildPollForm( $nIdx ),
            // 이 화면에서만 쓰는 에디터 파일 (header / bottom 에서 출력)
            'aPageCss'   => [ '/plugins/summernote/summernote-bs4.min.css' ],
            'aPageJs'    => [ '/plugins/summernote/summernote-bs4.min.js', '/plugins/summernote/lang/summernote-ko-KR.min.js' ],
        ] );
    }

    /**
     * 글 저장 (등록·수정)
     */
    public function writeProc()
    {
        $this->checkPost();

        $nIdx   = intval( CommonClass::getRequest('nIdx') );
        $aConf  = CommonClass::getConfig('site');
        $bAdmin = $this->aMember['emLevel'] == 'ADMIN';
        $aPost  = [];

        if ($nIdx > 0) {
            $aPost  = $this->getPostOrFail( $nIdx );
            $aBoard = $this->getReadableBoard( intval($aPost['nBoardIdx']) );

            if (!$this->canEditPost( $aPost )) {
                CommonClass::alertMove('본인 글만 수정할 수 있습니다.');
            }
        }
        else {
            $aBoard = $this->getReadableBoard( intval( CommonClass::getRequest('nBoardIdx') ) );

            if (!$this->oBoardModel->canWrite( $aBoard, $this->aMember )) {
                CommonClass::alertMove('이 게시판에 글을 쓸 권한이 없습니다.');
            }
        }

        // ---- 제목·내용 ----
        $cTitle   = CommonClass::getRequest('cTitle');
        $cTitle   = is_string($cTitle) ? trim( strip_tags($cTitle) ) : '';
        $cContent = CommonClass::getRequest('txContent');
        $cContent = is_string($cContent) ? CommonClass::purifyHtml( $cContent ) : '';

        if ($cTitle === '' || mb_strlen($cTitle) > 200) {
            CommonClass::alertMove('제목은 1~200자로 입력해 주세요.');
        }

        // 글자도 이미지도 없는 내용은 빈 글로 봄
        if (trim( strip_tags( $cContent, '<img>' ) ) === '') {
            CommonClass::alertMove('내용을 입력해 주세요.');
        }
        if (strlen($cContent) > 5 * 1024 * 1024) {
            CommonClass::alertMove('내용이 너무 깁니다. (5MB 이하) 붙여 넣은 이미지는 사진 버튼으로 올려 주세요.');
        }

        // 상단 고정은 관리자만
        $emNotice = ($bAdmin && CommonClass::getRequest('emNotice') == 'Y') ? 'Y' : 'N';
        if (!$bAdmin && $nIdx > 0) {
            $emNotice = $aPost['emNotice'];
        }

        // ---- 첨부 검사 (저장 전에 전부 확인 : 하나라도 문제면 글도 저장 안 함) ----
        $aUpload = $aBoard['emFile'] == 'Y' ? $this->collectUploads( $aConf ) : [];

        $aDelFile = CommonClass::getRequest('aFileDel');
        $aDelFile = is_array($aDelFile) ? array_map( 'intval', $aDelFile ) : [];

        // 삭제 번호는 이 글의 첨부만 인정 (남의 번호·중복으로 개수 제한을 넘지 못하게)
        $aNowFile = $nIdx > 0 ? array_map( 'intval', array_column( $this->oPostModel->getFiles( $nIdx ), 'nIdx' ) ) : [];
        $aDelFile = array_values( array_intersect( $aNowFile, $aDelFile ) );

        if (COUNT($aNowFile) - COUNT($aDelFile) + COUNT($aUpload) > $aConf['nFileMaxCnt']) {
            CommonClass::alertMove( '첨부는 글 1개당 '.$aConf['nFileMaxCnt'].'개까지 올릴 수 있습니다.' );
        }

        // ---- 투표 검사 (글 저장 전에 확인 : 문제가 있으면 글도 저장 안 함) ----
        $aPollInput = $this->checkPollInput( $nIdx );

        // ---- 저장 ----
        if ($nIdx > 0) {
            $bSaved = $this->oPostModel->updatePost( $nIdx, [
                'cTitle'    => $cTitle,
                'txContent' => $cContent,
                'emNotice'  => $emNotice,
                'dtUpdate'  => date('Y-m-d H:i:s'),
            ] );

            if (!$bSaved) {
                CommonClass::alertMove('저장에 실패했습니다.');
            }
            $nPostIdx = $nIdx;

            // 체크한 첨부 삭제
            foreach ($aDelFile As $nFileIdx) {
                $cSave = $this->oPostModel->deleteFile( $nFileIdx, $nPostIdx );
                if ($cSave !== '' && is_file( $this->cFileDir.$cSave )) {
                    @unlink( $this->cFileDir.$cSave );
                }
            }
        }
        else {
            $nPostIdx = $this->oPostModel->insertPost( [
                'nBoardIdx'  => intval($aBoard['nIdx']),
                'nMemberIdx' => intval($this->aMember['nIdx']),
                'cTitle'     => $cTitle,
                'txContent'  => $cContent,
                'emNotice'   => $emNotice,
            ] );

            if ($nPostIdx < 1) {
                CommonClass::alertMove('저장에 실패했습니다.');
            }
        }

        // 첨부 저장 : files/board/YYYYMM/랜덤.dat (확장자를 .dat 로 바꿔 저장 → 실수로 웹에 노출돼도 실행 안 됨)
        $aFail = [];
        foreach ($aUpload As $aFile) {
            $cSub  = date('Ym');
            $cSave = $cSub.'/'.bin2hex( random_bytes(16) ).'.dat';

            if (!is_dir( $this->cFileDir.$cSub )) {
                @mkdir( $this->cFileDir.$cSub, 0755, true );
            }

            if (move_uploaded_file( $aFile['tmp_name'], $this->cFileDir.$cSave )) {
                $this->oPostModel->insertFile( $nPostIdx, $aFile['name'], $cSave, intval($aFile['size']) );
            }
            else {
                $aFail[] = $aFile['name'];
            }
        }
        $this->oPostModel->recountFile( $nPostIdx );

        // ---- 투표 저장 ----
        $cPollMsg = $this->savePollInput( $nPostIdx, $aPollInput );
        if ($cPollMsg !== '' && COUNT($aFail) == 0) {
            CommonClass::alertMove( "글은 저장됐습니다.\n".$cPollMsg, '/board/view?nIdx='.$nPostIdx );
        }

        if (COUNT($aFail) > 0) {
            CommonClass::alertMove( "글은 저장됐지만 첨부 저장에 실패했습니다.\n".implode("\n", $aFail)."\nfiles 폴더 권한을 확인하세요.", '/board/view?nIdx='.$nPostIdx );
        }

        CommonClass::moveUrl( '/board/view?nIdx='.$nPostIdx );
    }

    /**
     * 글 삭제
     */
    public function deleteProc()
    {
        $this->checkPost();

        $aPost = $this->getPostOrFail( intval( CommonClass::getRequest('nIdx') ) );
        $this->getReadableBoard( intval($aPost['nBoardIdx']) );

        if (!$this->canEditPost( $aPost )) {
            CommonClass::alertMove('본인 글만 삭제할 수 있습니다.');
        }

        $this->oPostModel->deletePost( intval($aPost['nIdx']) );

        CommonClass::moveUrl( '/board/list?nBoardIdx='.intval($aPost['nBoardIdx']) );
    }

    /**
     * 첨부 다운로드 (권한 확인 후 PHP 가 파일을 전달)
     */
    public function download()
    {
        $aFile = $this->oPostModel->getFile( intval( CommonClass::getRequest('nIdx') ) );

        if (!is_array($aFile) || $aFile['emDel'] == 'Y') {
            CommonClass::alertMove('파일을 찾을 수 없습니다.');
        }

        $this->getReadableBoard( intval($aFile['nBoardIdx']) );

        // 저장 경로 검증 (YYYYMM/32자리.dat 형식만) → ../ 경로 조작 차단
        if (!preg_match( '#^\d{6}/[a-f0-9]{32}\.dat$#', $aFile['cSaveName'] ) || !is_file( $this->cFileDir.$aFile['cSaveName'] )) {
            CommonClass::alertMove('파일이 서버에 없습니다. 관리자에게 문의하세요.');
        }

        $this->oPostModel->addDown( intval($aFile['nIdx']) );

        $cPath = $this->cFileDir.$aFile['cSaveName'];
        $cName = $aFile['cOrgName'];

        // 출력 버퍼 비우기 (파일 앞에 공백 등이 섞이면 파일이 깨짐)
        while (ob_get_level() > 0) { ob_end_clean(); }

        header('Content-Type: application/octet-stream');
        header('X-Content-Type-Options: nosniff');      // 브라우저가 내용을 보고 html 로 실행하는 것 방지
        // 한글 파일명 : filename*=UTF-8'' 방식 (최신 브라우저), filename 은 구형 호환용
        header("Content-Disposition: attachment; filename=\"".str_replace('"', '', rawurlencode($cName))."\"; filename*=UTF-8''".rawurlencode($cName));
        header('Content-Length: '.filesize($cPath));
        header('Cache-Control: private, no-cache');

        readfile( $cPath );
        exit;
    }

    /**
     * 에디터 본문 이미지 업로드 (Summernote → ajax)
     * 응답 : { result: true, url: '/upload/editor/202612/xxx.png' }
     */
    public function imageUpload()
    {
        $this->checkPost();

        $aConf  = CommonClass::getConfig('site');
        $aAllow = [ IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp' ];

        if (!isset($_FILES['image']) || $_FILES['image']['error'] != UPLOAD_ERR_OK || !is_uploaded_file($_FILES['image']['tmp_name'])) {
            CommonClass::jsonOut( [ 'result' => false, 'msg' => '이미지 업로드에 실패했습니다.'.$this->uploadErrorMsg( isset($_FILES['image']) ? $_FILES['image']['error'] : -1 ) ] );
        }

        if ($_FILES['image']['size'] > $aConf['nImageMaxSize']) {
            CommonClass::jsonOut( [ 'result' => false, 'msg' => '이미지는 '.round($aConf['nImageMaxSize'] / 1048576).'MB 이하만 올릴 수 있습니다.' ] );
        }

        // 확장자가 아니라 실제 내용으로 이미지인지 확인 (SVG 는 스크립트 위험으로 제외)
        $aInfo = @getimagesize( $_FILES['image']['tmp_name'] );
        if ($aInfo === false || !isset($aAllow[ $aInfo[2] ])) {
            CommonClass::jsonOut( [ 'result' => false, 'msg' => 'png, jpg, gif, webp 이미지만 올릴 수 있습니다.' ] );
        }

        $cSub  = date('Ym');
        $cName = bin2hex( random_bytes(16) ).'.'.$aAllow[ $aInfo[2] ];

        if (!is_dir( $this->cImageDir.$cSub )) {
            @mkdir( $this->cImageDir.$cSub, 0755, true );
        }

        if (!move_uploaded_file( $_FILES['image']['tmp_name'], $this->cImageDir.$cSub.'/'.$cName )) {
            CommonClass::jsonOut( [ 'result' => false, 'msg' => '이미지 저장에 실패했습니다. upload 폴더 권한을 확인하세요.' ] );
        }

        CommonClass::jsonOut( [ 'result' => true, 'url' => '/upload/editor/'.$cSub.'/'.$cName ] );
    }

    /**
     * 댓글 등록
     */
    public function commentProc()
    {
        $this->checkPost();

        $aPost  = $this->getPostOrFail( intval( CommonClass::getRequest('nPostIdx') ) );
        $aBoard = $this->getReadableBoard( intval($aPost['nBoardIdx']) );

        if ($aBoard['emComment'] != 'Y') {
            CommonClass::alertMove('댓글을 쓸 수 없는 게시판입니다.');
        }

        $cContent = CommonClass::getRequest('txContent');
        $cContent = is_string($cContent) ? trim($cContent) : '';

        if ($cContent === '' || mb_strlen($cContent) > 1000) {
            CommonClass::alertMove('댓글은 1~1000자로 입력해 주세요.');
        }

        // 댓글은 일반 텍스트로 저장 → 출력할 때 h() + nl2br
        if (!$this->oCommentModel->insertComment( intval($aPost['nIdx']), intval($this->aMember['nIdx']), $cContent )) {
            CommonClass::alertMove('댓글 저장에 실패했습니다.');
        }

        CommonClass::moveUrl( '/board/view?nIdx='.intval($aPost['nIdx']).'#comments' );
    }

    /**
     * 댓글 삭제 (작성자 본인 또는 관리자)
     */
    public function commentDelete()
    {
        $this->checkPost();

        $aComment = $this->oCommentModel->getComment( intval( CommonClass::getRequest('nIdx') ) );

        if (!is_array($aComment) || $aComment['emDel'] == 'Y') {
            CommonClass::alertMove('없는 댓글입니다.');
        }

        $aPost = $this->getPostOrFail( intval($aComment['nPostIdx']) );
        $this->getReadableBoard( intval($aPost['nBoardIdx']) );

        if (intval($aComment['nMemberIdx']) != intval($this->aMember['nIdx']) && $this->aMember['emLevel'] != 'ADMIN') {
            CommonClass::alertMove('본인 댓글만 삭제할 수 있습니다.');
        }

        $this->oCommentModel->deleteComment( intval($aComment['nIdx']), intval($aPost['nIdx']) );

        CommonClass::moveUrl( '/board/view?nIdx='.intval($aPost['nIdx']).'#comments' );
    }

    /**
     * 좋아요 누르기·취소 (ajax)
     * 응답 : { result: true, bLiked: true, nCnt: 3 }
     */
    public function likeProc()
    {
        $this->checkPost();

        $aPost = $this->oPostModel->getPost( intval( CommonClass::getRequest('nPostIdx') ) );

        if (!is_array($aPost)) {
            CommonClass::jsonOut( [ 'result' => false, 'msg' => '없거나 삭제된 글입니다.' ] );
        }

        // 볼 수 없는 게시판의 글에는 누를 수 없음
        if (!$this->oBoardModel->canRead( $this->oBoardModel->getBoard( intval($aPost['nBoardIdx']) ), $this->aMember )) {
            CommonClass::jsonOut( [ 'result' => false, 'msg' => '볼 권한이 없는 글입니다.' ] );
        }

        $aLike = $this->oLikeModel->toggle( intval($aPost['nIdx']), intval($this->aMember['nIdx']) );

        CommonClass::jsonOut( [ 'result' => true, 'bLiked' => $aLike['bLiked'], 'nCnt' => $aLike['nCnt'] ] );
    }

    /**
     * 투표하기·바꾸기·취소 (ajax)
     * 입력 : nPostIdx, aItem[] (비우면 취소) / 응답 : { result, msg, html(투표 영역) }
     */
    public function pollVoteProc()
    {
        $this->checkPost();

        $aPost = $this->getPollPostOrFail();
        $aPoll = $this->oPollModel->getByPost( intval($aPost['nIdx']) );
        if ($aPoll === null) {
            CommonClass::jsonOut( [ 'result' => false, 'msg' => '없는 투표입니다.' ] );
        }

        $vItem   = CommonClass::getRequest('aItem');
        $aChosen = is_array($vItem) ? array_values( array_unique( array_map( 'intval', $vItem ) ) ) : [];

        $aSave = $this->oPollModel->vote( intval($aPoll['nIdx']), intval($this->aMember['nIdx']), $aChosen, date('Y-m-d H:i:s') );

        // 실패해도(그 사이 마감 등) 최신 상태를 함께 돌려줌
        CommonClass::jsonOut( $aSave + [ 'html' => $this->renderPoll( $aPost ) ] );
    }

    /**
     * 투표 지금 마감 (ajax, 글쓴이·관리자)
     */
    public function pollCloseProc()
    {
        $this->checkPost();

        $aPost = $this->getPollPostOrFail();
        $aPoll = $this->oPollModel->getByPost( intval($aPost['nIdx']) );

        if ($aPoll === null || !$this->canEditPost( $aPost )) {
            CommonClass::jsonOut( [ 'result' => false, 'msg' => '마감할 권한이 없습니다.' ] );
        }

        $bOk = $this->oPollModel->close( intval($aPoll['nIdx']), date('Y-m-d H:i:s') );

        CommonClass::jsonOut( [ 'result' => $bOk, 'msg' => $bOk ? '' : '마감에 실패했습니다.', 'html' => $this->renderPoll( $aPost ) ] );
    }

    /* =====================================================================
     * 투표 내부 함수
     * ===================================================================== */

    /**
     * ajax 투표 요청의 글 (삭제됐거나 볼 수 없는 게시판이면 실패 응답)
     */
    protected function getPollPostOrFail() : Array
    {
        $aPost = $this->oPostModel->getPost( intval( CommonClass::getRequest('nPostIdx') ) );

        if (!is_array($aPost) || !$this->oPollModel->isReady()) {
            CommonClass::jsonOut( [ 'result' => false, 'msg' => '없거나 삭제된 글입니다.' ] );
        }
        if (!$this->oBoardModel->canRead( $this->oBoardModel->getBoard( intval($aPost['nBoardIdx']) ), $this->aMember )) {
            CommonClass::jsonOut( [ 'result' => false, 'msg' => '볼 권한이 없는 글입니다.' ] );
        }

        return $aPost;
    }

    /**
     * 글 보기의 투표 정보 (투표 없으면 null)
     */
    protected function buildPollView( Array $aPost ) : ?Array
    {
        if (!$this->oPollModel->isReady()) {
            return null;
        }
        $aPoll = $this->oPollModel->getByPost( intval($aPost['nIdx']) );
        if ($aPoll === null) {
            return null;
        }

        $nPollIdx = intval($aPoll['nIdx']);
        $bPublic  = $aPoll['emAnonymous'] === 'N';
        $aSum     = PollPolicy::summarize( $aPoll, $this->oPollModel->getItems($nPollIdx), $this->oPollModel->getVotes($nPollIdx, $bPublic), intval($this->aMember['nIdx']) );

        return $aSum + [
            'nPostIdx'   => intval($aPost['nIdx']),
            'bMulti'     => $aPoll['emMulti'] === 'Y',
            'bPublic'    => $bPublic,
            'dtEnd'      => (string)$aPoll['dtEnd'],
            'bClosed'    => PollPolicy::isClosed( $aPoll, date('Y-m-d H:i:s') ),
            'bCanManage' => $this->canEditPost( $aPost ),
        ];
    }

    /**
     * 투표 영역 HTML (ajax 응답용)
     */
    protected function renderPoll( Array $aPost ) : String
    {
        $aView = $this->buildPollView( $aPost );

        return $aView === null ? '' : $this->viewClass->views( 'pc/board/inc/poll', [ 'aPollView' => $aView ] );
    }

    /**
     * 글쓰기 화면의 투표 칸 정보 (테이블이 없으면 null → 칸을 숨김)
     * cMode : full(전부 수정) / end(마감 일시만) / none(수정 불가)
     */
    protected function buildPollForm( int $nPostIdx ) : ?Array
    {
        if (!$this->oPollModel->isReady()) {
            return null;
        }

        $aPoll = $nPostIdx > 0 ? $this->oPollModel->getByPost( $nPostIdx ) : null;
        $aForm = [ 'cMode' => 'full', 'bUse' => false, 'aItems' => [], 'emMulti' => 'N', 'emAnonymous' => 'Y', 'dtEnd' => '' ];

        if ($aPoll === null) {
            return $aForm;
        }

        $nPollIdx = intval($aPoll['nIdx']);
        if ($this->oPollModel->countVote($nPollIdx) !== 0) {
            $aForm['cMode'] = PollPolicy::isClosed( $aPoll, date('Y-m-d H:i:s') ) ? 'none' : 'end';
        }

        return array_merge( $aForm, [
            'bUse'        => true,
            'aItems'      => array_column( $this->oPollModel->getItems($nPollIdx), 'cName' ),
            'emMulti'     => $aPoll['emMulti'],
            'emAnonymous' => $aPoll['emAnonymous'],
            'dtEnd'       => (string)$aPoll['dtEnd'],
        ] );
    }

    /**
     * 글 저장 요청의 투표 입력 검사 (문제 있으면 알림 후 종료)
     * return : [ cMode, aNew(투표 내용 또는 null), dtEnd ] / 투표를 건드리지 않으면 null
     */
    protected function checkPollInput( int $nPostIdx ) : ?Array
    {
        $cMode = CommonClass::getRequest('cPollMode');

        if (!in_array($cMode, [ 'full', 'end' ], true) || !$this->oPollModel->isReady()) {
            return null;
        }

        $aOld     = $nPostIdx > 0 ? $this->oPollModel->getByPost( $nPostIdx ) : null;
        $dtOldEnd = $aOld !== null && $aOld['dtEnd'] !== null ? $aOld['dtEnd'] : null;
        $dtNow    = date('Y-m-d H:i:s');

        $aRaw = [];
        foreach ([ 'aPollItem', 'emPollMulti', 'emPollAnonymous', 'cPollEndDate', 'cPollEndTime' ] As $cKey) {
            $aRaw[$cKey] = CommonClass::getRequest($cKey);
        }

        if ($cMode === 'end') {
            if ($aOld === null) {
                return null;
            }
            $aEnd = PollPolicy::parseEnd( (string)$aRaw['cPollEndDate'], (string)$aRaw['cPollEndTime'], $dtOldEnd, $dtNow );
            if ($aEnd['msg'] !== '') {
                CommonClass::alertMove( $aEnd['msg'] );
            }
            return [ 'cMode' => 'end', 'aNew' => null, 'dtEnd' => $aEnd['dtEnd'] ];
        }

        // 투표 넣기를 끈 경우 : 기존 투표가 있으면 없애기
        if (CommonClass::getRequest('emPollUse') !== 'Y') {
            return $aOld === null ? null : [ 'cMode' => 'full', 'aNew' => null, 'dtEnd' => null ];
        }

        $aNew = PollPolicy::parseInput( $aRaw, $dtOldEnd, $dtNow );
        if ($aNew['msg'] !== '') {
            CommonClass::alertMove( $aNew['msg'] );
        }

        return [ 'cMode' => 'full', 'aNew' => $aNew, 'dtEnd' => $aNew['dtEnd'] ];
    }

    /**
     * 검사한 투표 입력 저장 → 오류 문구 (정상이면 빈 문자열)
     */
    protected function savePollInput( int $nPostIdx, ?Array $aInput ) : String
    {
        if ($aInput === null) {
            return '';
        }

        if ($aInput['cMode'] === 'end') {
            $aPoll = $this->oPollModel->getByPost( $nPostIdx );
            return $aPoll === null ? '' : $this->oPollModel->saveEnd( intval($aPoll['nIdx']), $aInput['dtEnd'], date('Y-m-d H:i:s') )['msg'];
        }

        return $this->oPollModel->savePoll( $nPostIdx, $aInput['aNew'] )['msg'];
    }

    /* =====================================================================
     * 내부 함수
     * ===================================================================== */

    /**
     * 읽기 권한 있는 게시판 (없으면 알림 후 종료)
     */
    protected function getReadableBoard( int $nBoardIdx ) : Array
    {
        $aBoard = $this->oBoardModel->getBoard( $nBoardIdx );

        if (!$this->oBoardModel->canRead( $aBoard, $this->aMember )) {
            CommonClass::alertMove( '없는 게시판이거나 볼 권한이 없습니다.', '/' );
        }

        return $aBoard;
    }

    /**
     * 글 (없거나 삭제됐으면 알림 후 종료)
     */
    protected function getPostOrFail( int $nIdx ) : Array
    {
        $aPost = $this->oPostModel->getPost( $nIdx );

        if (!is_array($aPost)) {
            CommonClass::alertMove( '없거나 삭제된 글입니다.', '/board' );
        }

        return $aPost;
    }

    /**
     * 글 수정·삭제 권한 (작성자 본인 또는 관리자)
     */
    protected function canEditPost( Array $aPost ) : bool
    {
        return intval($aPost['nMemberIdx']) == intval($this->aMember['nIdx']) || $this->aMember['emLevel'] == 'ADMIN';
    }

    /**
     * 첨부 파일 모으기 + 검사 (input name="aFile[]" multiple)
     * 문제가 하나라도 있으면 알림 후 종료
     */
    protected function collectUploads( Array $aConf ) : Array
    {
        $aResult = [];

        if (!isset($_FILES['aFile']) || !is_array($_FILES['aFile']['name'])) {
            return $aResult;
        }

        $nCnt = COUNT( $_FILES['aFile']['name'] );

        for ($i = 0; $i < $nCnt; $i++) {
            $nError = $_FILES['aFile']['error'][$i];

            if ($nError == UPLOAD_ERR_NO_FILE) {
                continue;
            }

            $cName = CommonClass::cleanFileName( (string)$_FILES['aFile']['name'][$i] );

            if ($nError != UPLOAD_ERR_OK || !is_uploaded_file( $_FILES['aFile']['tmp_name'][$i] )) {
                CommonClass::alertMove( "[{$cName}] 업로드에 실패했습니다.".$this->uploadErrorMsg( $nError ) );
            }

            if ($_FILES['aFile']['size'][$i] > $aConf['nFileMaxSize']) {
                CommonClass::alertMove( "[{$cName}] 파일은 ".round($aConf['nFileMaxSize'] / 1048576).'MB 이하만 올릴 수 있습니다.' );
            }

            // 확장자 검사 : 이름에 들어간 모든 점 뒤 조각 확인 (file.php.jpg 같은 이중 확장자 대비)
            $aPart = explode( '.', strtolower($cName) );
            array_shift( $aPart );
            foreach ($aPart As $cExt) {
                if (in_array( $cExt, $aConf['aFileDenyExt'], true )) {
                    CommonClass::alertMove( "[{$cName}] 올릴 수 없는 파일 형식입니다." );
                }
            }

            $aResult[] = [
                'name'     => $cName,
                'tmp_name' => $_FILES['aFile']['tmp_name'][$i],
                'size'     => $_FILES['aFile']['size'][$i],
            ];
        }

        return $aResult;
    }

    /**
     * 업로드 에러 코드 → 안내 문구
     */
    protected function uploadErrorMsg( $nError ) : String
    {
        switch ($nError) {
            case UPLOAD_ERR_INI_SIZE  :
            case UPLOAD_ERR_FORM_SIZE : return ' (서버 업로드 용량 제한 초과 : php.ini upload_max_filesize 확인)';
            case UPLOAD_ERR_PARTIAL   : return ' (전송이 중간에 끊겼습니다)';
            case UPLOAD_ERR_NO_TMP_DIR:
            case UPLOAD_ERR_CANT_WRITE: return ' (서버 임시 폴더 문제)';
        }
        return '';
    }

}
