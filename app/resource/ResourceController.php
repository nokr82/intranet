<?php
namespace App\resource;

use App\BaseController;
use App\func\CommonClass;
use App\func\DateUtil;
use App\resource\ResourceModel;
use App\resource\BookingModel;
use App\resource\ResourcePolicy;

/**
 * 자원 예약 (회의실·공용 장비)
 *   /resource              예약 화면 (자원별 주간 달력)
 *   /resource/events       자원의 화면 범위 예약 JSON (FullCalendar 가 호출)
 *   /resource/saveProc     예약 등록·수정 (ajax POST)
 *   /resource/moveProc     드래그로 이동·늘리기 (ajax POST)
 *   /resource/cancelProc   취소 / 사용 중이면 지금 종료 (ajax POST)
 *
 * 예약은 먼저 잡은 사람이 바로 확정 (승인 없음), 겹침은 BookingModel::saveLocked 가 막음
 * 시간·권한 규칙은 ResourcePolicy
 */
Class ResourceController extends BaseController
{
    protected $oResourceModel;
    protected $oBookingModel;
    protected $aMember;

    public function __construct()
    {
        parent::__construct();

        $this->checkLogin();

        $this->oResourceModel = new ResourceModel();
        $this->oBookingModel  = new BookingModel();
        $this->aMember        = $this->viewClass->__getShareDataVal('member');
    }

    /**
     * 예약 화면
     */
    public function index()
    {
        $this->layout( 'pc/resource/index', [
            'cPageTitle'    => '자원 예약',
            'aResourceList' => $this->oResourceModel->getList(true),
            'aTypeName'     => ResourceModel::$aTypeName,
            'aInUseIdx'     => $this->oResourceModel->getInUseIdx( date('Y-m-d H:i:s') ),
            'bIsAdmin'      => $this->aMember['emLevel'] == 'ADMIN',
            'aPageJs'       => [ '/plugins/fullcalendar/index.global.min.js', '/plugins/fullcalendar/ko.global.min.js' ],
        ] );
    }

    /**
     * 자원의 화면 범위 예약 (GET nResourceIdx, start, end)
     */
    public function events()
    {
        $nResourceIdx = intval( CommonClass::getRequest('nResourceIdx') );
        $dtFrom       = DateUtil::parseIso( (string)CommonClass::getRequest('start') );
        $dtTo         = DateUtil::parseIso( (string)CommonClass::getRequest('end') );

        // 범위가 이상하거나 너무 길면 빈 결과
        if ($nResourceIdx < 1 || $dtFrom === '' || $dtTo === '' || strtotime($dtTo) <= strtotime($dtFrom) || strtotime($dtTo) - strtotime($dtFrom) > 400 * 86400) {
            $this->jsonList( [] );
        }

        $aRes = $this->oResourceModel->getResource( $nResourceIdx );
        if (!is_array($aRes)) {
            $this->jsonList( [] );
        }

        $dtNow   = date('Y-m-d H:i:s');
        $aResult = [];

        foreach ($this->oBookingModel->getRange( $nResourceIdx, $dtFrom, $dtTo ) As $aRow) {
            $bEdit  = ResourcePolicy::canEdit( $aRow, $this->aMember );
            $cState = ResourcePolicy::stateOf( $aRow, $dtNow );
            $bMine  = intval($aRow['nMemberIdx']) == intval($this->aMember['nIdx']);

            $aResult[] = [
                'id'               => intval($aRow['nIdx']),
                'title'            => $aRow['cTitle'],                   // FullCalendar 가 글자로 출력 (HTML 해석 안 함)
                'start'            => str_replace(' ', 'T', $aRow['dtStart']),
                'end'              => str_replace(' ', 'T', $aRow['dtEnd']),
                'backgroundColor'  => $aRes['cColor'],
                'borderColor'      => $aRes['cColor'],
                'classNames'       => $bMine ? [ 'bk-mine' ] : [],
                'editable'         => $bEdit && $cState != 'ENDED',
                'startEditable'    => $bEdit && $cState == 'BEFORE',     // 사용 중이면 시작 고정
                'durationEditable' => $bEdit && $cState != 'ENDED',
                'extendedProps'    => [
                    'author'  => trim( $aRow['cName'].' '.$aRow['cPosition'] ),
                    'canEdit' => $bEdit,
                    'state'   => $cState,
                    'mine'    => $bMine,
                ],
            ];
        }

        $this->jsonList( $aResult );
    }

    /**
     * 예약 등록·수정
     * 입력 : nIdx(수정 시), nResourceIdx(등록 시), cTitle, cStartDate, cStartTime, cEndDate, cEndTime
     */
    public function saveProc()
    {
        $this->checkPost();

        $nIdx  = intval( CommonClass::getRequest('nIdx') );
        $dtNow = date('Y-m-d H:i:s');

        $aIn = [];
        foreach ([ 'cTitle', 'cStartDate', 'cStartTime', 'cEndDate', 'cEndTime' ] As $cKey) {
            $vVal = CommonClass::getRequest($cKey);
            $aIn[$cKey] = is_string($vVal) ? trim($vVal) : '';
        }

        if ($aIn['cTitle'] === '' || mb_strlen($aIn['cTitle']) > 100) {
            $this->fail('용도는 1~100자로 입력해 주세요.');
        }

        $dtStart = $this->joinDateTime( $aIn['cStartDate'], $aIn['cStartTime'] );
        $dtEnd   = $this->joinDateTime( $aIn['cEndDate'], $aIn['cEndTime'] );
        if ($dtStart === '' || $dtEnd === '') {
            $this->fail('날짜와 시간을 확인해 주세요.');
        }

        // 수정
        if ($nIdx > 0) {
            $aOld = $this->getEditableOrFail( $nIdx );

            $cMsg = ResourcePolicy::checkChange( $aOld, $dtStart, $dtEnd, $dtNow );
            if ($cMsg !== '') {
                $this->fail( $cMsg );
            }

            $aSave = $this->oBookingModel->saveLocked( $nIdx, [ 'cTitle' => $aIn['cTitle'], 'dtStart' => $dtStart, 'dtEnd' => $dtEnd ] );
        }
        // 등록
        else {
            $cMsg = ResourcePolicy::checkNew( $dtStart, $dtEnd, $dtNow );
            if ($cMsg !== '') {
                $this->fail( $cMsg );
            }

            // 자원 존재·사용 여부는 saveLocked 가 잠금 후 확인
            $aSave = $this->oBookingModel->saveLocked( 0, [
                'nResourceIdx' => intval( CommonClass::getRequest('nResourceIdx') ),
                'nMemberIdx'   => intval( $this->aMember['nIdx'] ),
                'cTitle'       => $aIn['cTitle'],
                'dtStart'      => $dtStart,
                'dtEnd'        => $dtEnd,
            ] );
        }

        if (!$aSave['result']) {
            $this->fail( $aSave['msg'] );
        }

        CommonClass::jsonOut( [ 'result' => true ] );
    }

    /**
     * 드래그 이동 / 늘리기
     * 입력 : nIdx, start, end (화면에서 보낸 'Y-m-d\TH:i:s')
     */
    public function moveProc()
    {
        $this->checkPost();

        $aOld    = $this->getEditableOrFail( intval( CommonClass::getRequest('nIdx') ) );
        $dtStart = DateUtil::parseIso( (string)CommonClass::getRequest('start') );
        $dtEnd   = DateUtil::parseIso( (string)CommonClass::getRequest('end') );

        if ($dtStart === '' || $dtEnd === '') {
            $this->fail('날짜 값이 올바르지 않습니다.');
        }

        $cMsg = ResourcePolicy::checkChange( $aOld, $dtStart, $dtEnd, date('Y-m-d H:i:s') );
        if ($cMsg !== '') {
            $this->fail( $cMsg );
        }

        $aSave = $this->oBookingModel->saveLocked( intval($aOld['nIdx']), [ 'cTitle' => $aOld['cTitle'], 'dtStart' => $dtStart, 'dtEnd' => $dtEnd ] );
        if (!$aSave['result']) {
            $this->fail( $aSave['msg'] );
        }

        CommonClass::jsonOut( [ 'result' => true ] );
    }

    /**
     * 취소 : 시작 전이면 취소, 사용 중이면 지금 종료, 끝났으면 불가
     */
    public function cancelProc()
    {
        $this->checkPost();

        $aOld  = $this->getEditableOrFail( intval( CommonClass::getRequest('nIdx') ) );
        $dtNow = date('Y-m-d H:i:s');

        switch (ResourcePolicy::stateOf( $aOld, $dtNow )) {
            case 'BEFORE' :
                if (!$this->oBookingModel->cancel( intval($aOld['nIdx']) )) {
                    $this->fail('취소에 실패했습니다.');
                }
                CommonClass::jsonOut( [ 'result' => true, 'mode' => 'cancel' ] );
                break;

            case 'ONGOING' :
                if (!$this->oBookingModel->endNow( intval($aOld['nIdx']), ResourcePolicy::endNow( $dtNow ) )) {
                    $this->fail('종료 처리에 실패했습니다.');
                }
                CommonClass::jsonOut( [ 'result' => true, 'mode' => 'end' ] );
                break;
        }

        $this->fail('이미 끝난 예약은 바꿀 수 없습니다.');
    }

    /* =====================================================================
     * 내부 함수
     * ===================================================================== */

    /**
     * 수정 권한 있는 예약 (없으면 JSON 실패 응답 후 종료)
     */
    protected function getEditableOrFail( int $nIdx ) : Array
    {
        $aBooking = $this->oBookingModel->getBooking( $nIdx );

        if (!is_array($aBooking) || !ResourcePolicy::canEdit( $aBooking, $this->aMember )) {
            $this->fail('없는 예약이거나 수정 권한이 없습니다.');
        }

        return $aBooking;
    }

    /**
     * 화면의 날짜(YYYY-MM-DD) + 시간(HH:MM) → 'Y-m-d H:i:s' (잘못되면 빈 문자열)
     */
    protected function joinDateTime( String $cDate, String $cTime ) : String
    {
        if (!DateUtil::isDate( $cDate ) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $cTime)) {
            return '';
        }
        return $cDate.' '.$cTime.':00';
    }

    /**
     * 실패 JSON 후 종료
     */
    protected function fail( String $cMsg ) : void
    {
        CommonClass::jsonOut( [ 'result' => false, 'msg' => $cMsg ] );
    }

    /**
     * 배열 그대로 JSON (FullCalendar 이벤트 피드 형식)
     */
    protected function jsonList( Array $aList ) : void
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode( $aList, JSON_UNESCAPED_UNICODE );
        exit;
    }

}
