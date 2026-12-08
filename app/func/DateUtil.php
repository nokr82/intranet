<?php
namespace App\func;

/**
 * 날짜 도우미 (캘린더·자원 예약 공용)
 * - 화면과 서버 모두 한국 시간 기준
 */
Class DateUtil
{
    /**
     * YYYY-MM-DD 이고 실제 있는 날짜인지 (2026-02-30 같은 값 거름)
     */
    public static function isDate( String $cDate ) : bool
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $cDate, $aM)) {
            return false;
        }
        return checkdate( intval($aM[2]), intval($aM[3]), intval($aM[1]) );
    }

    /**
     * FullCalendar 날짜 문자열 → 'Y-m-d H:i:s' (실패 시 빈 문자열)
     * 받는 형식 : 2026-12-03 / 2026-12-03T10:00:00 / 2026-12-03T10:00:00+09:00 / ...000Z
     * - 시간대 부분은 버리고 앞 19자리만 사용
     */
    public static function parseIso( String $cIso ) : String
    {
        if (preg_match('/^(\d{4}-\d{2}-\d{2})$/', $cIso, $aM)) {
            return self::isDate( $aM[1] ) ? $aM[1].' 00:00:00' : '';
        }

        if (preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2})(:\d{2})?/', $cIso, $aM)) {
            if (!self::isDate( $aM[1] )) {
                return '';
            }
            return $aM[1].' '.$aM[2].(isset($aM[3]) && $aM[3] !== '' ? $aM[3] : ':00');
        }

        return '';
    }
}
