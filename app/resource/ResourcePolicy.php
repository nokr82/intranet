<?php
namespace App\resource;

/**
 * 자원 예약 시간·겹침·권한 판정 (DB 를 쓰지 않는 순수 함수 모음)
 *
 * 일시는 모두 'Y-m-d H:i:s' (한국 시간), 종료 시각은 포함하지 않음
 *   → 10:00~11:00 다음에 11:00~12:00 예약 가능
 *
 * 예약 상태 (지금 기준)
 *   BEFORE  : 시작 전    → 용도·시간 자유롭게 변경, 취소 가능
 *   ONGOING : 사용 중    → 시작 고정, 종료·용도만 변경, 취소 대신 "지금 종료"
 *   ENDED   : 끝남       → 변경 불가
 */
Class ResourcePolicy
{
    const MIN_MINUTES        = 10;   // 최소 예약 길이 (분)
    const MAX_DAYS           = 14;   // 최대 예약 길이 (일)
    const PAST_GRACE_MINUTES = 30;   // 시작을 지금보다 이만큼 앞까지 허용 (지금 칸을 드래그해서 잡을 수 있게)

    /**
     * 두 기간이 겹치는지 (맞닿는 것은 겹침 아님)
     */
    public static function isOverlap( String $dtAStart, String $dtAEnd, String $dtBStart, String $dtBEnd ) : bool
    {
        return strtotime($dtAStart) < strtotime($dtBEnd) && strtotime($dtAEnd) > strtotime($dtBStart);
    }

    /**
     * 예약 목록 중 새 기간과 처음 겹치는 예약 (취소된 것, nExceptIdx 는 제외) / 없으면 null
     */
    public static function findConflict( Array $aBookings, String $dtStart, String $dtEnd, int $nExceptIdx ) : ?Array
    {
        foreach ($aBookings As $aRow) {
            if (( $aRow['emDel'] ?? 'N' ) == 'Y' || intval($aRow['nIdx']) == $nExceptIdx) {
                continue;
            }
            if (self::isOverlap( $aRow['dtStart'], $aRow['dtEnd'], $dtStart, $dtEnd )) {
                return $aRow;
            }
        }

        return null;
    }

    /**
     * 겹침 안내 문구 : "이미 예약됨: 12/08 10:00~11:00 홍길동 (영업팀 주간회의)"
     * 종료 날짜가 시작과 다르면 종료에도 월/일 표시
     */
    public static function conflictMessage( Array $aBooking ) : String
    {
        $nStart = strtotime( $aBooking['dtStart'] );
        $nEnd   = strtotime( $aBooking['dtEnd'] );
        $cEnd   = date('Y-m-d', $nStart) == date('Y-m-d', $nEnd) ? date('H:i', $nEnd) : date('m/d H:i', $nEnd);

        return '이미 예약됨: '.date('m/d H:i', $nStart).'~'.$cEnd.' '.$aBooking['cName'].' ('.$aBooking['cTitle'].')';
    }

    /**
     * 예약 상태 : BEFORE / ONGOING / ENDED
     */
    public static function stateOf( Array $aBooking, String $dtNow ) : String
    {
        $nNow = strtotime($dtNow);

        if (strtotime( $aBooking['dtEnd'] ) <= $nNow) {
            return 'ENDED';
        }
        if (strtotime( $aBooking['dtStart'] ) <= $nNow) {
            return 'ONGOING';
        }
        return 'BEFORE';
    }

    /**
     * 수정·이동·취소 권한 : 취소 안 된 예약의 예약자 본인 또는 관리자 (시간 상태는 보지 않음)
     */
    public static function canEdit( Array $aBooking, Array $aMember ) : bool
    {
        if (( $aBooking['emDel'] ?? 'N' ) == 'Y') {
            return false;
        }
        if (( $aMember['emLevel'] ?? '' ) == 'ADMIN') {
            return true;
        }
        return intval( $aBooking['nMemberIdx'] ?? 0 ) > 0 && intval( $aBooking['nMemberIdx'] ) == intval( $aMember['nIdx'] ?? 0 );
    }

    /**
     * 새 예약 시간 검사 → 오류 문구 (통과면 빈 문자열)
     */
    public static function checkNew( String $dtStart, String $dtEnd, String $dtNow ) : String
    {
        if (strtotime($dtStart) < strtotime($dtNow) - self::PAST_GRACE_MINUTES * 60) {
            return '시작은 지금보다 앞설 수 없습니다.';
        }
        // 이미 끝난 예약은 취소도 못 하므로 만들지 않음
        if (strtotime($dtEnd) <= strtotime($dtNow)) {
            return '종료는 지금보다 뒤여야 합니다.';
        }

        return self::checkLength( $dtStart, $dtEnd );
    }

    /**
     * 기존 예약 변경 검사 → 오류 문구 (통과면 빈 문자열)
     */
    public static function checkChange( Array $aOld, String $dtStart, String $dtEnd, String $dtNow ) : String
    {
        switch (self::stateOf( $aOld, $dtNow )) {
            case 'ENDED' :
                return '이미 끝난 예약은 바꿀 수 없습니다.';

            case 'ONGOING' :
                if (strtotime($dtStart) != strtotime( $aOld['dtStart'] )) {
                    return '사용 중인 예약은 시작 시간을 바꿀 수 없습니다.';
                }
                if (strtotime($dtEnd) <= strtotime($dtNow)) {
                    return '종료는 지금보다 뒤여야 합니다.';
                }
                return self::checkLength( $dtStart, $dtEnd );
        }

        return self::checkNew( $dtStart, $dtEnd, $dtNow );
    }

    /**
     * "지금 종료" 시각 : 초가 있으면 다음 분으로 올림
     */
    public static function endNow( String $dtNow ) : String
    {
        $nNow = strtotime($dtNow);
        $nSec = intval( date('s', $nNow) );

        return date( 'Y-m-d H:i:00', $nSec > 0 ? $nNow + (60 - $nSec) : $nNow );
    }

    /**
     * 길이 검사 : 종료 > 시작, 최소 10분, 최대 14일
     */
    private static function checkLength( String $dtStart, String $dtEnd ) : String
    {
        $nLen = strtotime($dtEnd) - strtotime($dtStart);

        if ($nLen <= 0) {
            return '종료가 시작보다 뒤여야 합니다.';
        }
        if ($nLen < self::MIN_MINUTES * 60) {
            return '예약은 최소 '.self::MIN_MINUTES.'분입니다.';
        }
        if ($nLen > self::MAX_DAYS * 86400) {
            return '예약은 최대 '.self::MAX_DAYS.'일입니다.';
        }

        return '';
    }
}
