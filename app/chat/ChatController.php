<?php
namespace App\chat;

use App\BaseController;
use App\func\CommonClass;
use App\chat\ChatModel;

/**
 * 메신저 (폴링 방식)
 *   /chat                 메신저 화면 (?nRoomIdx= 로 특정 방 열기)
 *   /chat/rooms           내 방 목록 + 안 읽은 수 (ajax)
 *   /chat/poll            열린 방의 새 메시지 + 참여자 읽음 위치 (ajax, 2~3초마다)
 *   /chat/history         이전 메시지 50개 (ajax, 위로 스크롤)
 *   /chat/send            글 보내기 (ajax POST)
 *   /chat/upload          파일·이미지 보내기 (ajax POST)
 *   /chat/download?nIdx=  파일 받기
 *   /chat/image?nIdx=     이미지 보기 (참여자만)
 *   /chat/memberList      대화 상대 목록 (ajax)
 *   /chat/createRoom      1:1 / 그룹방 만들기 (ajax POST)
 *   /chat/invite          그룹방 초대 (ajax POST)
 *   /chat/rename          그룹방 이름 변경 (ajax POST)
 *   /chat/leave           방 나가기 (ajax POST)
 *   /chat/unreadCount     전체 안 읽은 수 (ajax, 상단 배지 10초마다). nAfter 가 있으면 크롬 알림용 새 메시지도
 */
Class ChatController extends BaseController
{
    protected $oChatModel;
    protected $nMe;

    // 메신저 파일 저장 폴더 (웹 루트 밖 → 참여자 확인 후 PHP 로 전달)
    protected $cFileDir;

    public function __construct()
    {
        parent::__construct();

        $this->checkLogin();

        $this->oChatModel = new ChatModel();
        $aMember          = $this->viewClass->__getShareDataVal('member');
        $this->nMe        = intval($aMember['nIdx']);
        $this->cFileDir   = __DIR__.'/../../files/chat/';
    }

    /**
     * 메신저 화면
     */
    public function index()
    {
        $aConf = CommonClass::getConfig('site');

        $this->layout( 'pc/chat/index', [
            'cPageTitle'   => '메신저',
            'nOpenRoomIdx' => intval( CommonClass::getRequest('nRoomIdx') ),
            'nFileMaxSize' => intval($aConf['nFileMaxSize']),
        ] );
    }

    /**
     * 방 목록
     */
    public function rooms()
    {
        $aList = [];

        foreach ($this->oChatModel->getRoomList( $this->nMe ) As $aRow) {
            $aList[] = [
                'nIdx'       => intval($aRow['nIdx']),
                'emType'     => $aRow['emType'],
                'cName'      => $aRow['cName'],
                'nMemberCnt' => intval($aRow['nMemberCnt']),
                'nUnread'    => intval($aRow['nUnread']),
                'cPreview'   => $this->makePreview( $aRow['emLastType'], $aRow['cLastContent'], $aRow['cLastFile'] ),
                'dtLastMsg'  => (string)$aRow['dtLastMsg'],
            ];
        }

        CommonClass::jsonOut( [ 'result' => true, 'rows' => $aList ] );
    }

    /**
     * 새 메시지 폴링
     * 입력 : nRoomIdx, nAfterIdx(화면에 있는 마지막 메시지 번호), bRead(Y : 화면을 보고 있음 → 읽음 처리)
     * 응답 : 새 메시지 + 참여자별 읽음 위치 (안 읽은 사람 수는 화면에서 계산)
     */
    public function poll()
    {
        $aRoom     = $this->getRoomOrFail( intval( CommonClass::getRequest('nRoomIdx') ) );
        $nRoomIdx  = intval($aRoom['nIdx']);
        $nAfterIdx = intval( CommonClass::getRequest('nAfterIdx') );

        $aMsg = $this->oChatModel->getMessagesAfter( $nRoomIdx, $nAfterIdx );

        // 사용자가 이 방을 보고 있을 때만 읽음 처리 (다른 탭에 있으면 안 읽은 상태 유지)
        if (CommonClass::getRequest('bRead') == 'Y') {
            $this->oChatModel->markRead( $nRoomIdx, $this->nMe, COUNT($aMsg) > 0 ? intval($aMsg[COUNT($aMsg) - 1]['nIdx']) : intval($aRoom['nLastMsgIdx']) );
        }

        CommonClass::jsonOut( [
            'result'  => true,
            'msgs'    => $this->formatMessages( $aMsg ),
            'reads'   => $this->getReads( $nRoomIdx ),
        ] );
    }

    /**
     * 이전 메시지 (처음 열 때 nBeforeIdx=0 → 최근 50개)
     */
    public function history()
    {
        $aRoom      = $this->getRoomOrFail( intval( CommonClass::getRequest('nRoomIdx') ) );
        $nRoomIdx   = intval($aRoom['nIdx']);
        $nBeforeIdx = intval( CommonClass::getRequest('nBeforeIdx') );

        $aMsg = $this->oChatModel->getMessagesBefore( $nRoomIdx, $nBeforeIdx, 50 );

        $aResult = [
            'result' => true,
            'msgs'   => $this->formatMessages( $aMsg ),
            'reads'  => $this->getReads( $nRoomIdx ),
            'bMore'  => COUNT($aMsg) == 50,
        ];

        // 처음 열 때는 방 정보도 같이
        if ($nBeforeIdx == 0) {
            $aMembers = [];
            foreach ($this->oChatModel->getRoomMembers( $nRoomIdx ) As $aMem) {
                if ($aMem['emLeave'] == 'N' || $aRoom['emType'] == 'DIRECT') {
                    $aMembers[] = [ 'nIdx' => intval($aMem['nMemberIdx']), 'cName' => trim($aMem['cName'].' '.$aMem['cPosition']), 'cDeptName' => (string)$aMem['cDeptName'] ];
                }
            }

            $aResult['room'] = [
                'nIdx'    => $nRoomIdx,
                'emType'  => $aRoom['emType'],
                'cName'   => $aRoom['cName'],
                'members' => $aMembers,
            ];
        }

        CommonClass::jsonOut( $aResult );
    }

    /**
     * 글 보내기
     */
    public function send()
    {
        $this->checkPost();

        $aRoom    = $this->getRoomOrFail( intval( CommonClass::getRequest('nRoomIdx') ) );
        $cContent = CommonClass::getRequest('txContent');
        $cContent = is_string($cContent) ? trim($cContent) : '';

        if ($cContent === '') {
            $this->fail('내용을 입력해 주세요.');
        }
        if (mb_strlen($cContent) > 2000) {
            $this->fail('메시지는 2000자까지 보낼 수 있습니다.');
        }

        $this->checkDirectAlive( $aRoom );

        $nMsgIdx = $this->oChatModel->addMessage( intval($aRoom['nIdx']), $this->nMe, 'TEXT', $cContent );

        if ($nMsgIdx < 1) {
            $this->fail('전송에 실패했습니다.');
        }

        CommonClass::jsonOut( [ 'result' => true, 'nMsgIdx' => $nMsgIdx ] );
    }

    /**
     * 파일·이미지 보내기 (input name="file")
     * - 이미지(png/jpg/gif/webp)는 대화창에 미리보기, 그 외는 파일 카드
     * - 저장 : files/chat/YYYYMM/랜덤.dat (웹에서 직접 접근 불가)
     */
    public function upload()
    {
        $this->checkPost();

        $aRoom = $this->getRoomOrFail( intval( CommonClass::getRequest('nRoomIdx') ) );
        $aConf = CommonClass::getConfig('site');

        $this->checkDirectAlive( $aRoom );

        if (!isset($_FILES['file']) || $_FILES['file']['error'] != UPLOAD_ERR_OK || !is_uploaded_file($_FILES['file']['tmp_name'])) {
            $nErr = isset($_FILES['file']) ? $_FILES['file']['error'] : -1;
            $this->fail( '파일 전송에 실패했습니다.'.(in_array($nErr, [ UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ]) ? ' (서버 업로드 용량 제한 초과)' : '') );
        }

        $cName = CommonClass::cleanFileName( (string)$_FILES['file']['name'] );
        $nSize = intval( $_FILES['file']['size'] );

        if ($nSize > $aConf['nFileMaxSize']) {
            $this->fail( '파일은 '.round($aConf['nFileMaxSize'] / 1048576).'MB 이하만 보낼 수 있습니다.' );
        }

        // 실행 가능한 확장자 차단 (이중 확장자 포함)
        $aPart = explode( '.', strtolower($cName) );
        array_shift( $aPart );
        foreach ($aPart As $cExt) {
            if (in_array( $cExt, $aConf['aFileDenyExt'], true )) {
                $this->fail('보낼 수 없는 파일 형식입니다.');
            }
        }

        // 실제 내용이 이미지인지 확인 (SVG 제외)
        $aImageType = [ IMAGETYPE_PNG => 'image/png', IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_GIF => 'image/gif', IMAGETYPE_WEBP => 'image/webp' ];
        $aInfo      = @getimagesize( $_FILES['file']['tmp_name'] );
        $bImage     = $aInfo !== false && isset($aImageType[ $aInfo[2] ]);

        $cSub  = date('Ym');
        $cSave = $cSub.'/'.bin2hex( random_bytes(16) ).'.dat';

        if (!is_dir( $this->cFileDir.$cSub )) {
            @mkdir( $this->cFileDir.$cSub, 0755, true );
        }

        if (!move_uploaded_file( $_FILES['file']['tmp_name'], $this->cFileDir.$cSave )) {
            $this->fail('파일 저장에 실패했습니다. files 폴더 권한을 확인하세요.');
        }

        $nMsgIdx = $this->oChatModel->addMessage( intval($aRoom['nIdx']), $this->nMe, $bImage ? 'IMAGE' : 'FILE', '', [
            'cOrgName'  => $cName,
            'cSaveName' => $cSave,
            'cMime'     => $bImage ? $aImageType[ $aInfo[2] ] : '',
            'nSize'     => $nSize,
        ] );

        if ($nMsgIdx < 1) {
            @unlink( $this->cFileDir.$cSave );
            $this->fail('전송에 실패했습니다.');
        }

        CommonClass::jsonOut( [ 'result' => true, 'nMsgIdx' => $nMsgIdx ] );
    }

    /**
     * 파일 받기
     */
    public function download()
    {
        $aMsg = $this->getFileMessageOrFail( intval( CommonClass::getRequest('nIdx') ) );
        $this->sendFile( $aMsg, true );
    }

    /**
     * 이미지 보기 (대화창 미리보기)
     */
    public function image()
    {
        $aMsg = $this->getFileMessageOrFail( intval( CommonClass::getRequest('nIdx') ) );

        if ($aMsg['emType'] != 'IMAGE') {
            http_response_code(404);
            exit;
        }

        $this->sendFile( $aMsg, false );
    }

    /**
     * 대화 상대 목록
     */
    public function memberList()
    {
        $aList = [];

        foreach ($this->oChatModel->getMemberList( $this->nMe ) As $aRow) {
            $aList[] = [ 'nIdx' => intval($aRow['nIdx']), 'cName' => trim($aRow['cName'].' '.$aRow['cPosition']), 'cDeptName' => (string)$aRow['cDeptName'] ];
        }

        CommonClass::jsonOut( [ 'result' => true, 'rows' => $aList ] );
    }

    /**
     * 방 만들기
     * - 1명 선택 → 1:1 방 (이미 있으면 그 방)
     * - 2명 이상 → 그룹방 (이름 비우면 참여자 이름으로)
     */
    public function createRoom()
    {
        $this->checkPost();

        $aIdx = CommonClass::getRequest('aMemberIdx');
        $aIdx = $this->oChatModel->filterActiveMember( is_array($aIdx) ? $aIdx : [] );
        $aIdx = array_values( array_diff( $aIdx, [ $this->nMe ] ) );

        if (COUNT($aIdx) == 0) {
            $this->fail('대화 상대를 선택해 주세요.');
        }
        if (COUNT($aIdx) > 100) {
            $this->fail('한 방에 100명까지 초대할 수 있습니다.');
        }

        if (COUNT($aIdx) == 1) {
            $nRoomIdx = $this->oChatModel->getOrCreateDirect( $this->nMe, $aIdx[0] );
        }
        else {
            $cName = CommonClass::getRequest('cName');
            $cName = is_string($cName) ? trim($cName) : '';

            if (mb_strlen($cName) > 100) {
                $this->fail('방 이름은 100자 이하로 입력해 주세요.');
            }

            $nRoomIdx = $this->oChatModel->createGroup( $this->nMe, $cName, $aIdx );

            if ($nRoomIdx > 0) {
                $aMe = $this->viewClass->__getShareDataVal('member');
                $this->oChatModel->addMessage( $nRoomIdx, 0, 'SYSTEM', $aMe['cName'].'님이 대화방을 만들었습니다.' );
            }
        }

        if ($nRoomIdx < 1) {
            $this->fail('대화방을 만들지 못했습니다.');
        }

        CommonClass::jsonOut( [ 'result' => true, 'nRoomIdx' => $nRoomIdx ] );
    }

    /**
     * 그룹방 초대
     */
    public function invite()
    {
        $this->checkPost();

        $aRoom = $this->getRoomOrFail( intval( CommonClass::getRequest('nRoomIdx') ) );

        if ($aRoom['emType'] != 'GROUP') {
            $this->fail('1:1 대화에는 초대할 수 없습니다. 새 그룹 대화를 만들어 주세요.');
        }

        $aIdx = CommonClass::getRequest('aMemberIdx');
        $aIdx = $this->oChatModel->filterActiveMember( is_array($aIdx) ? $aIdx : [] );

        // 이미 참여 중인 사람 제외
        $aNow = [];
        foreach ($this->oChatModel->getRoomMembers( intval($aRoom['nIdx']) ) As $aMem) {
            if ($aMem['emLeave'] == 'N') { $aNow[] = intval($aMem['nMemberIdx']); }
        }
        $aIdx = array_values( array_diff( $aIdx, $aNow ) );

        if (COUNT($aIdx) == 0) {
            $this->fail('초대할 사람을 선택해 주세요.');
        }
        if (COUNT($aNow) + COUNT($aIdx) > 100) {
            $this->fail('한 방에 100명까지 참여할 수 있습니다.');
        }

        $aNames = [];
        foreach ($this->oChatModel->getMemberList( $this->nMe ) As $aRow) {
            if (in_array( intval($aRow['nIdx']), $aIdx, true )) { $aNames[] = $aRow['cName']; }
        }

        foreach ($aIdx As $nIdx) {
            // 초대 전 메시지는 읽은 것으로 → 예전 메시지 안 읽은 수에 안 잡힘
            $this->oChatModel->addMember( intval($aRoom['nIdx']), $nIdx, intval($aRoom['nLastMsgIdx']) );
        }

        $aMe = $this->viewClass->__getShareDataVal('member');
        $this->oChatModel->addMessage( intval($aRoom['nIdx']), 0, 'SYSTEM', $aMe['cName'].'님이 '.implode(', ', $aNames).'님을 초대했습니다.' );

        CommonClass::jsonOut( [ 'result' => true ] );
    }

    /**
     * 그룹방 이름 변경 (참여자 누구나)
     */
    public function rename()
    {
        $this->checkPost();

        $aRoom = $this->getRoomOrFail( intval( CommonClass::getRequest('nRoomIdx') ) );
        $cName = CommonClass::getRequest('cName');
        $cName = is_string($cName) ? trim($cName) : '';

        if ($aRoom['emType'] != 'GROUP') {
            $this->fail('그룹 대화만 이름을 바꿀 수 있습니다.');
        }
        if ($cName === '' || mb_strlen($cName) > 100) {
            $this->fail('방 이름은 1~100자로 입력해 주세요.');
        }

        $this->oChatModel->renameRoom( intval($aRoom['nIdx']), $cName );

        $aMe = $this->viewClass->__getShareDataVal('member');
        $this->oChatModel->addMessage( intval($aRoom['nIdx']), 0, 'SYSTEM', $aMe['cName'].'님이 방 이름을 "'.$cName.'"(으)로 바꿨습니다.' );

        CommonClass::jsonOut( [ 'result' => true ] );
    }

    /**
     * 방 나가기
     * - 그룹 : 나감 안내 남기고 참여 종료 (다시 들어오려면 초대 필요)
     * - 1:1  : 목록에서 숨김 (상대가 새 메시지를 보내면 다시 보임)
     */
    public function leave()
    {
        $this->checkPost();

        $aRoom = $this->getRoomOrFail( intval( CommonClass::getRequest('nRoomIdx') ) );

        $this->oChatModel->leaveRoom( intval($aRoom['nIdx']), $this->nMe );

        if ($aRoom['emType'] == 'GROUP') {
            $aMe = $this->viewClass->__getShareDataVal('member');
            $this->oChatModel->addMessage( intval($aRoom['nIdx']), 0, 'SYSTEM', $aMe['cName'].'님이 나갔습니다.' );
        }

        CommonClass::jsonOut( [ 'result' => true ] );
    }

    /**
     * 전체 안 읽은 수 (상단 배지) + 크롬 알림용 새 메시지
     * 입력 : nAfter (크롬 알림을 켠 브라우저만 보냄. 어디까지 알렸는지, 0 이면 기준 번호 nLast 만 돌려줌)
     */
    public function unreadCount()
    {
        $aOut = [ 'result' => true, 'nCnt' => $this->oChatModel->getUnreadTotal( $this->nMe ) ];

        if (isset($_GET['nAfter'])) {
            $nAfter        = intval( CommonClass::getRequest('nAfter') );
            $nLast         = $this->oChatModel->getNotifyLastIdx();
            $aOut['nLast'] = $nLast;
            $aOut['aNew']  = [];

            if ($nAfter > 0 && $nLast > $nAfter && $aOut['nCnt'] > 0) {
                $aOut['aNew'] = array_map( [ $this, 'formatNotify' ], $this->oChatModel->getNotifyRows( $this->nMe, $nAfter, $nLast ) );
            }
        }

        CommonClass::jsonOut( $aOut );
    }

    /* =====================================================================
     * 내부 함수
     * ===================================================================== */

    /**
     * 내가 참여 중인 방 (없으면 실패 응답)
     */
    protected function getRoomOrFail( int $nRoomIdx ) : Array
    {
        $aRoom = $this->oChatModel->getMyRoom( $nRoomIdx, $this->nMe );

        if (!is_array($aRoom)) {
            $this->fail('없는 대화방이거나 참여하고 있지 않습니다.');
        }

        return $aRoom;
    }

    /**
     * 1:1 상대가 퇴사(사용 중지)했으면 보내기 막음
     */
    protected function checkDirectAlive( Array $aRoom ) : void
    {
        if ($aRoom['emType'] != 'DIRECT') {
            return;
        }

        $aIdx = [];
        foreach ($this->oChatModel->getRoomMembers( intval($aRoom['nIdx']) ) As $aMem) {
            if (intval($aMem['nMemberIdx']) != $this->nMe) { $aIdx[] = intval($aMem['nMemberIdx']); }
        }

        if (COUNT( $this->oChatModel->filterActiveMember( $aIdx ) ) == 0) {
            $this->fail('대화 상대가 사용 중지된 계정이라 메시지를 보낼 수 없습니다.');
        }
    }

    /**
     * 파일 메시지 + 참여자 확인 (없으면 404)
     */
    protected function getFileMessageOrFail( int $nIdx ) : Array
    {
        $aMsg = $this->oChatModel->getMessage( $nIdx );

        if (!is_array($aMsg) || !in_array( $aMsg['emType'], [ 'IMAGE', 'FILE' ], true )
            || !is_array( $this->oChatModel->getMyRoom( intval($aMsg['nRoomIdx']), $this->nMe ) )) {
            http_response_code(404);
            exit;
        }

        // 저장 경로 형식 검증 (../ 경로 조작 차단)
        if (!preg_match( '#^\d{6}/[a-f0-9]{32}\.dat$#', $aMsg['cSaveName'] ) || !is_file( $this->cFileDir.$aMsg['cSaveName'] )) {
            http_response_code(404);
            exit;
        }

        return $aMsg;
    }

    /**
     * 파일 전달
     * bAttach : true = 다운로드, false = 브라우저에 이미지로 표시
     */
    protected function sendFile( Array $aMsg, bool $bAttach ) : void
    {
        $cPath = $this->cFileDir.$aMsg['cSaveName'];
        $cName = $aMsg['cOrgName'];

        while (ob_get_level() > 0) { ob_end_clean(); }

        header('X-Content-Type-Options: nosniff');
        header('Content-Length: '.filesize($cPath));

        if ($bAttach) {
            header('Content-Type: application/octet-stream');
            header("Content-Disposition: attachment; filename=\"".rawurlencode($cName)."\"; filename*=UTF-8''".rawurlencode($cName));
            header('Cache-Control: private, no-cache');
        }
        else {
            // 업로드 때 getimagesize 로 확인한 MIME 만 사용
            header('Content-Type: '.(in_array($aMsg['cMime'], [ 'image/png', 'image/jpeg', 'image/gif', 'image/webp' ], true) ? $aMsg['cMime'] : 'application/octet-stream'));
            header('Cache-Control: private, max-age=86400');   // 같은 이미지는 브라우저가 하루 동안 다시 안 받음
        }

        readfile( $cPath );
        exit;
    }

    /**
     * 화면에 보낼 메시지 형식
     */
    protected function formatMessages( Array $aRows ) : Array
    {
        $aResult = [];
        $oCommon = new CommonClass();

        foreach ($aRows As $aRow) {
            $aResult[] = [
                'nIdx'       => intval($aRow['nIdx']),
                'nMemberIdx' => intval($aRow['nMemberIdx']),
                'cName'      => trim( $aRow['cName'].' '.$aRow['cPosition'] ),
                'emType'     => $aRow['emType'],
                'txContent'  => $aRow['txContent'],
                'cOrgName'   => $aRow['cOrgName'],
                'cSize'      => $aRow['emType'] == 'FILE' ? $oCommon->getFileConvert( intval($aRow['nSize']) ) : '',
                'dtDate'     => $aRow['dtDate'],
                'bMine'      => intval($aRow['nMemberIdx']) == $this->nMe,
            ];
        }

        return $aResult;
    }

    /**
     * 참여자 읽음 위치 목록 (나간 사람 제외) → 화면에서 메시지별 안 읽은 수 계산
     */
    protected function getReads( int $nRoomIdx ) : Array
    {
        $aReads = [];

        foreach ($this->oChatModel->getRoomMembers( $nRoomIdx ) As $aMem) {
            if ($aMem['emLeave'] == 'N') {
                $aReads[] = intval($aMem['nLastReadIdx']);
            }
        }

        return $aReads;
    }

    /**
     * 크롬 알림 한 건 (제목 : 1:1 은 보낸 사람, 그룹은 방 이름)
     * - 업무 알림처럼 맨 끝에 업무 링크가 있으면 누를 때 그 업무를 열고, 아니면 대화방을 엶
     */
    protected function formatNotify( Array $aRow ) : Array
    {
        $cSender = trim( $aRow['cName'].' '.$aRow['cPosition'] );
        $cText   = (string)$aRow['txContent'];
        $cUrl    = '/chat?nRoomIdx='.intval($aRow['nRoomIdx']);

        if ($aRow['emType'] == 'TEXT' && preg_match( '#^(.+\S)\s+(/task/view\?nIdx=\d+)\s*$#su', $cText, $aHit )) {
            $cText = $aHit[1];
            $cUrl  = $aHit[2];
        }

        $cBody  = $this->makePreview( $aRow['emType'], $cText, $aRow['cOrgName'], 150 );
        $bGroup = $aRow['emRoomType'] == 'GROUP';

        return [
            'nRoomIdx' => intval($aRow['nRoomIdx']),
            'nMsgIdx'  => intval($aRow['nMsgIdx']),
            'nCnt'     => intval($aRow['nCnt']),
            'cTitle'   => $bGroup ? (string)$aRow['cRoomName'] : $cSender,
            'cBody'    => $bGroup ? $cSender.' : '.$cBody : $cBody,
            'cUrl'     => $cUrl,
        ];
    }

    /**
     * 방 목록·크롬 알림 미리보기 문구
     */
    protected function makePreview( $emType, $cContent, $cFile, int $nLen = 40 ) : String
    {
        switch ((string)$emType) {
            case 'IMAGE' : return '사진';
            case 'FILE'  : return '파일 : '.$cFile;
            case ''      : return '';
        }

        return mb_substr( preg_replace('/\s+/u', ' ', (string)$cContent), 0, $nLen );
    }

    protected function fail( String $cMsg ) : void
    {
        CommonClass::jsonOut( [ 'result' => false, 'msg' => $cMsg ] );
    }

}
