<?php
namespace App\calendar;

use App\BaseController;
use App\func\CommonClass;
use App\func\DateUtil;
use App\calendar\CalendarModel;
use App\admin\DeptModel;

/**
 * 캘린더
 *   /calendar                 캘린더 화면
 *   /calendar/events          화면 범위 일정 JSON (FullCalendar 가 호출)
 *   /calendar/saveProc        일정 등록·수정 (ajax POST)
 *   /calendar/moveProc        드래그로 날짜·시간 변경 (ajax POST)
 *   /calendar/deleteProc      일정 삭제 (ajax POST)
 *
 * 날짜 규칙 (FullCalendar 와 동일)
 *   종일 일정 : 시작 = 첫날 00:00, 종료 = 마지막 날 "다음날" 00:00 (종료 미포함)
 *   예) 12/3~12/5 종일 → dtStart 2026-12-03 00:00:00 / dtEnd 2026-12-06 00:00:00
 */
Class CalendarController extends BaseController
{
    protected $oCalendarModel;
    protected $aMember;

    public function __construct()
    {
        parent::__construct();

        $this->checkLogin();

        $this->oCalendarModel = new CalendarModel();
        $this->aMember        = $this->viewClass->__getShareDataVal('member');
    }

    /**
     * 캘린더 화면
     */
    public function index()
    {
        $bAdmin = $this->aMember['emLevel'] == 'ADMIN';

        $this->layout( 'pc/calendar/index', [
            'cPageTitle'  => '캘린더',
            'aScopeColor' => CalendarModel::$aScopeColor,
            'aScopeName'  => CalendarModel::$aScopeName,
            'bIsAdmin'    => $bAdmin,
            'aDeptList'   => $bAdmin ? (new DeptModel())->getList(true) : [],   // 관리자 : 부서 일정 대상 부서 선택
            'aPageJs'     => [ '/plugins/fullcalendar/index.global.min.js', '/plugins/fullcalendar/ko.global.min.js' ],
        ] );
    }

    /**
     * 화면 범위 일정 (GET start, end, aScope[])
     */
    public function events()
    {
        $dtFrom = $this->parseDate( (string)CommonClass::getRequest('start') );
        $dtTo   = $this->parseDate( (string)CommonClass::getRequest('end') );

        // 범위가 이상하거나 너무 길면(1년 초과) 빈 결과
        if ($dtFrom === '' || $dtTo === '' || strtotime($dtTo) <= strtotime($dtFrom) || strtotime($dtTo) - strtotime($dtFrom) > 400 * 86400) {
            $this->jsonList( [] );
        }

        $aScope = CommonClass::getRequest('aScope');
        $aScope = is_array($aScope) ? array_values( array_intersect( $aScope, array_keys(CalendarModel::$aScopeColor) ) ) : [];

        $aRows   = $this->oCalendarModel->getRange( $dtFrom, $dtTo, $this->aMember, $aScope );
        $bAdmin  = $this->aMember['emLevel'] == 'ADMIN';
        $aResult = [];

        foreach ($aRows As $aRow) {
            $bAllDay = $aRow['emAllDay'] == 'Y';
            $bEdit   = $this->oCalendarModel->canEdit( $aRow, $this->aMember );
            $cColor  = $aRow['cColor'] != '' ? $aRow['cColor'] : CalendarModel::$aScopeColor[ $aRow['emScope'] ];

            // 관리자는 여러 부서 일정이 섞여 보이므로 제목 앞에 [부서명]
            $cTitle = $aRow['cTitle'];
            if ($bAdmin && $aRow['emScope'] == 'DEPT') {
                $cTitle = '['.( (string)$aRow['cDeptName'] !== '' ? $aRow['cDeptName'] : '부서 없음' ).'] '.$cTitle;
            }

            $aResult[] = [
                'id'              => intval($aRow['nIdx']),
                'title'           => $cTitle,                  // FullCalendar 가 글자로 출력 (HTML 해석 안 함)
                'start'           => $bAllDay ? substr($aRow['dtStart'], 0, 10) : str_replace(' ', 'T', $aRow['dtStart']),
                'end'             => $bAllDay ? substr($aRow['dtEnd'], 0, 10)   : str_replace(' ', 'T', $aRow['dtEnd']),
                'allDay'          => $bAllDay,
                'backgroundColor' => $cColor,
                'borderColor'     => $cColor,
                'editable'        => $bEdit,                   // 권한 있는 일정만 드래그 가능
                'extendedProps'   => [
                    'scope'    => $aRow['emScope'],
                    'deptIdx'  => intval($aRow['nDeptIdx']),
                    'deptName' => (string)$aRow['cDeptName'],
                    'rawTitle' => $aRow['cTitle'],            // 수정 창에는 [부서명] 없는 원래 제목
                    'memo'     => $aRow['txMemo'],
                    'color'    => $aRow['cColor'],
                    'author'   => trim( $aRow['cName'].' '.$aRow['cPosition'] ),
                    'canEdit'  => $bEdit,
                ],
            ];
        }

        $this->jsonList( $aResult );
    }

    /**
     * 일정 등록·수정
     * 입력 : nIdx(수정 시), cTitle, txMemo, emScope, emAllDay, cStartDate, cStartTime, cEndDate, cEndTime, cColor
     */
    public function saveProc()
    {
        $this->checkPost();

        $nIdx   = intval( CommonClass::getRequest('nIdx') );
        $bAdmin = $this->aMember['emLevel'] == 'ADMIN';
        $aEvent = [];

        if ($nIdx > 0) {
            $aEvent = $this->getEditableOrFail( $nIdx );
        }

        // ---- 입력값 ----
        $aIn = [];
        foreach ([ 'cTitle', 'txMemo', 'emScope', 'emAllDay', 'cStartDate', 'cStartTime', 'cEndDate', 'cEndTime', 'cColor' ] As $cKey) {
            $vVal = CommonClass::getRequest($cKey);
            $aIn[$cKey] = is_string($vVal) ? trim($vVal) : '';
        }

        if ($aIn['cTitle'] === '' || mb_strlen($aIn['cTitle']) > 100) {
            $this->fail('제목은 1~100자로 입력해 주세요.');
        }
        if (mb_strlen($aIn['txMemo']) > 2000) {
            $this->fail('메모는 2000자 이하로 입력해 주세요.');
        }
        if (!isset( CalendarModel::$aScopeColor[ $aIn['emScope'] ] )) {
            $this->fail('공개 범위가 올바르지 않습니다.');
        }
        // 전사 일정은 관리자만 (이미 전사인 일정을 작성자가 그대로 두는 것은 허용)
        if ($aIn['emScope'] == 'COMPANY' && !$bAdmin && !($nIdx > 0 && $aEvent['emScope'] == 'COMPANY')) {
            $this->fail('전사 일정은 관리자만 등록할 수 있습니다.');
        }
        if ($aIn['cColor'] !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $aIn['cColor'])) {
            $this->fail('색상 값이 올바르지 않습니다.');
        }

        // ---- 날짜 ----
        $bAllDay = $aIn['emAllDay'] == 'Y';
        $aRange  = $this->makeRange( $bAllDay, $aIn['cStartDate'], $aIn['cStartTime'], $aIn['cEndDate'], $aIn['cEndTime'] );

        if ($aRange['msg'] !== '') {
            $this->fail( $aRange['msg'] );
        }

        // 부서 일정의 대상 부서
        //   관리자 : 화면에서 고른 부서 (사용 중인 부서만)
        //   그 외   : 이미 부서 일정이면 유지, 새로 부서로 바꾸면 내 부서 (보낸 nDeptIdx 는 무시)
        $nDeptIdx = 0;
        if ($aIn['emScope'] == 'DEPT') {
            if ($bAdmin) {
                $nDeptIdx = intval( CommonClass::getRequest('nDeptIdx') );
                // 기존 부서 일정의 부서를 그대로 두는 것은 허용 (그 사이 사용 중지된 부서여도)
                $bKeep = $nIdx > 0 && $aEvent['emScope'] == 'DEPT' && $nDeptIdx == intval($aEvent['nDeptIdx']);
                if (!$bKeep && !(new DeptModel())->isUseDept( $nDeptIdx )) {
                    $this->fail('부서를 확인해 주세요.');
                }
            }
            else {
                $nDeptIdx = ($nIdx > 0 && $aEvent['emScope'] == 'DEPT') ? intval($aEvent['nDeptIdx']) : intval($this->aMember['nDeptIdx']);
            }
        }

        $aParam = [
            'emScope'  => $aIn['emScope'],
            'nDeptIdx' => $nDeptIdx,
            'cTitle'   => $aIn['cTitle'],
            'txMemo'   => $aIn['txMemo'],
            'dtStart'  => $aRange['dtStart'],
            'dtEnd'    => $aRange['dtEnd'],
            'emAllDay' => $bAllDay ? 'Y' : 'N',
            'cColor'   => $aIn['cColor'],
        ];

        if ($nIdx > 0) {
            $bResult = $this->oCalendarModel->updateEvent( $nIdx, $aParam );
        }
        else {
            $bResult = $this->oCalendarModel->insertEvent( $aParam + [ 'nMemberIdx' => intval($this->aMember['nIdx']) ] ) > 0;
        }

        if (!$bResult) {
            $this->fail('저장에 실패했습니다.');
        }

        CommonClass::jsonOut( [ 'result' => true ] );
    }

    /**
     * 드래그 이동 / 기간 늘리기
     * 입력 : nIdx, start, end (FullCalendar 가 준 ISO 문자열), allDay (Y/N)
     */
    public function moveProc()
    {
        $this->checkPost();

        $aEvent  = $this->getEditableOrFail( intval( CommonClass::getRequest('nIdx') ) );
        $bAllDay = CommonClass::getRequest('allDay') == 'Y';
        $dtStart = $this->parseDate( (string)CommonClass::getRequest('start') );
        $dtEnd   = $this->parseDate( (string)CommonClass::getRequest('end') );

        if ($dtStart === '') {
            $this->fail('날짜 값이 올바르지 않습니다.');
        }

        // 종료가 없으면(하루짜리 종일 → 시간 칸으로 옮긴 경우 등) 기본 길이 적용
        if ($dtEnd === '') {
            $dtEnd = date( 'Y-m-d H:i:s', strtotime($dtStart) + ($bAllDay ? 86400 : 3600) );
        }

        if ($bAllDay) {
            // 종일은 날짜 단위로 맞춤
            $dtStart = substr($dtStart, 0, 10).' 00:00:00';
            $dtEnd   = substr($dtEnd, 0, 10).' 00:00:00';
            if ($dtEnd <= $dtStart) {
                $dtEnd = date( 'Y-m-d 00:00:00', strtotime($dtStart) + 86400 );
            }
        }

        if (strtotime($dtEnd) <= strtotime($dtStart) || strtotime($dtEnd) - strtotime($dtStart) > 366 * 86400) {
            $this->fail('기간이 올바르지 않습니다. (최대 1년)');
        }

        if (!$this->oCalendarModel->updateEvent( intval($aEvent['nIdx']), [ 'dtStart' => $dtStart, 'dtEnd' => $dtEnd, 'emAllDay' => $bAllDay ? 'Y' : 'N' ] )) {
            $this->fail('저장에 실패했습니다.');
        }

        CommonClass::jsonOut( [ 'result' => true ] );
    }

    /**
     * 일정 삭제
     */
    public function deleteProc()
    {
        $this->checkPost();

        $aEvent = $this->getEditableOrFail( intval( CommonClass::getRequest('nIdx') ) );

        if (!$this->oCalendarModel->deleteEvent( intval($aEvent['nIdx']) )) {
            $this->fail('삭제에 실패했습니다.');
        }

        CommonClass::jsonOut( [ 'result' => true ] );
    }

    /* =====================================================================
     * 내부 함수
     * ===================================================================== */

    /**
     * 수정 권한 있는 일정 (없으면 JSON 실패 응답 후 종료)
     */
    protected function getEditableOrFail( int $nIdx ) : Array
    {
        $aEvent = $this->oCalendarModel->getEvent( $nIdx );

        if (!is_array($aEvent) || !$this->oCalendarModel->canEdit( $aEvent, $this->aMember )) {
            $this->fail('없는 일정이거나 수정 권한이 없습니다.');
        }

        return $aEvent;
    }

    /**
     * 화면 입력 → DB 저장용 시작·종료
     * return : [ 'dtStart' =>, 'dtEnd' =>, 'msg' => 오류 문구 (정상이면 빈 문자열) ]
     */
    protected function makeRange( bool $bAllDay, String $cStartDate, String $cStartTime, String $cEndDate, String $cEndTime ) : Array
    {
        $aFail = [ 'dtStart' => '', 'dtEnd' => '', 'msg' => '' ];

        if (!$this->isDate( $cStartDate ) || !$this->isDate( $cEndDate )) {
            $aFail['msg'] = '날짜를 확인해 주세요.';
            return $aFail;
        }

        if ($bAllDay) {
            $dtStart = $cStartDate.' 00:00:00';
            // 화면의 종료일은 "마지막 날" → 저장은 다음날 00:00
            $dtEnd   = date( 'Y-m-d 00:00:00', strtotime($cEndDate) + 86400 );
        }
        else {
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $cStartTime) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $cEndTime)) {
                $aFail['msg'] = '시간을 확인해 주세요.';
                return $aFail;
            }
            $dtStart = $cStartDate.' '.$cStartTime.':00';
            $dtEnd   = $cEndDate.' '.$cEndTime.':00';
        }

        if (strtotime($dtEnd) <= strtotime($dtStart)) {
            $aFail['msg'] = '종료가 시작보다 뒤여야 합니다.';
            return $aFail;
        }
        if (strtotime($dtEnd) - strtotime($dtStart) > 366 * 86400) {
            $aFail['msg'] = '일정 기간은 최대 1년입니다.';
            return $aFail;
        }

        return [ 'dtStart' => $dtStart, 'dtEnd' => $dtEnd, 'msg' => '' ];
    }

    /**
     * YYYY-MM-DD 이고 실제 있는 날짜인지 (DateUtil 로 옮김)
     */
    protected function isDate( String $cDate ) : bool
    {
        return DateUtil::isDate( $cDate );
    }

    /**
     * FullCalendar 날짜 문자열 → 'Y-m-d H:i:s' (DateUtil 로 옮김)
     */
    protected function parseDate( String $cIso ) : String
    {
        return DateUtil::parseIso( $cIso );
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
