<?php
namespace App\calendar;

use App\Model As models;
use Exception;

/**
 * 캘린더 일정 (TBL_CALENDAR)
 *
 * 보이는 일정
 *   개인 : 본인 것만 (관리자도 남의 개인 일정은 못 봄)
 *   부서 : 내 부서 일정 (관리자는 모든 부서)
 *   전사 : 전체
 * 수정·삭제 : 작성자 | 관리자
 */
Class CalendarModel extends models
{
    // 공개 범위별 기본 색
    public static $aScopeColor = [
        'PERSONAL' => '#3b82f6',
        'DEPT'     => '#16a34a',
        'COMPANY'  => '#dc2626',
    ];

    public static $aScopeName = [
        'PERSONAL' => '개인',
        'DEPT'     => '부서',
        'COMPANY'  => '전사',
    ];

    public function __construct()
    {
    }

    /**
     * 기간 안에 걸치는 일정 (FullCalendar 가 보는 화면 범위)
     * - 겹침 조건 : 시작 < 범위 끝  AND  종료 > 범위 시작
     * aScope : 보여줄 공개 범위 (화면 체크박스)
     */
    public function getRange( String $dtFrom, String $dtTo, Array $aMember, Array $aScope = [ 'PERSONAL', 'DEPT', 'COMPANY' ] ) : Array
    {
        $oDB      = $this->connection();
        $dtFrom   = $oDB->escapeString( $dtFrom );
        $dtTo     = $oDB->escapeString( $dtTo );
        $nMemIdx  = intval( $aMember['nIdx'] );
        $nDeptIdx = intval( $aMember['nDeptIdx'] );
        $bAdmin   = $aMember['emLevel'] == 'ADMIN';

        // 공개 범위 조건 (체크한 것만) - 관리자는 모든 부서 일정
        $aOr = [];
        if (in_array('PERSONAL', $aScope, true)) { $aOr[] = "(C.`emScope` = 'PERSONAL' AND C.`nMemberIdx` = {$nMemIdx})"; }
        if (in_array('DEPT', $aScope, true))     { $aOr[] = $bAdmin ? "(C.`emScope` = 'DEPT')" : "(C.`emScope` = 'DEPT' AND C.`nDeptIdx` = {$nDeptIdx})"; }
        if (in_array('COMPANY', $aScope, true))  { $aOr[] = "(C.`emScope` = 'COMPANY')"; }

        if (COUNT($aOr) == 0) {
            return [];
        }

        try {
            return $oDB->getAll( "
                SELECT    C.`nIdx`, C.`nMemberIdx`, C.`emScope`, C.`nDeptIdx`, C.`cTitle`, C.`txMemo`,
                          C.`dtStart`, C.`dtEnd`, C.`emAllDay`, C.`cColor`,
                          M.`cName`, M.`cPosition`, D.`cName` As `cDeptName`
                FROM      `TBL_CALENDAR` C
                LEFT JOIN `TBL_MEMBER` M ON M.`nIdx` = C.`nMemberIdx`
                LEFT JOIN `TBL_DEPT` D ON D.`nIdx` = C.`nDeptIdx`
                WHERE     C.`emDel` = 'N'
                  AND     C.`dtStart` < '{$dtTo}' AND C.`dtEnd` > '{$dtFrom}'
                  AND     ( ".implode( ' OR ', $aOr )." )
                ORDER BY  C.`emAllDay` = 'N', C.`dtStart`
                LIMIT     2000
            " );
        } catch (Exception $e) { }

        return [];
    }

    /**
     * 일정 하나
     */
    public function getEvent( int $nIdx )
    {
        if ($nIdx < 1) {
            return '';
        }

        return $this->connection()->getRow( "
            SELECT * FROM `TBL_CALENDAR` WHERE `nIdx` = {$nIdx} AND `emDel` = 'N'
        " );
    }

    /**
     * 볼 수 있는 일정인지
     */
    public function canView( Array $aEvent, Array $aMember ) : bool
    {
        switch ($aEvent['emScope']) {
            case 'PERSONAL' : return intval($aEvent['nMemberIdx']) == intval($aMember['nIdx']);
            case 'DEPT'     : return $aMember['emLevel'] == 'ADMIN' || intval($aEvent['nDeptIdx']) == intval($aMember['nDeptIdx']);
            case 'COMPANY'  : return true;
        }
        return false;
    }

    /**
     * 수정·삭제 가능한지 (볼 수 있고 + 작성자 또는 관리자)
     */
    public function canEdit( Array $aEvent, Array $aMember ) : bool
    {
        if (!$this->canView( $aEvent, $aMember )) {
            return false;
        }

        return intval($aEvent['nMemberIdx']) == intval($aMember['nIdx']) || $aMember['emLevel'] == 'ADMIN';
    }

    /**
     * 일정 등록 → 새 번호
     */
    public function insertEvent( Array $aParam ) : int
    {
        $oDB = $this->connection();

        $aParam['dtDate'] = date('Y-m-d H:i:s');

        if ($oDB->insert( 'TBL_CALENDAR', $aParam )) {
            return intval( $oDB->getLastNo() );
        }

        return 0;
    }

    /**
     * 일정 수정
     */
    public function updateEvent( int $nIdx, Array $aParam ) : bool
    {
        if ($nIdx < 1 || COUNT($aParam) == 0) {
            return false;
        }

        $aParam['dtUpdate'] = date('Y-m-d H:i:s');

        return $this->connection()->update( 'TBL_CALENDAR', [ 'param' => $aParam, 'where' => [ 'nIdx' => $nIdx ] ] );
    }

    /**
     * 일정 삭제 (표시만)
     */
    public function deleteEvent( int $nIdx ) : bool
    {
        return $this->updateEvent( $nIdx, [ 'emDel' => 'Y' ] );
    }

}
