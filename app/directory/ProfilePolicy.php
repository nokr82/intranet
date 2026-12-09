<?php
namespace App\directory;

/**
 * 직원 디렉터리·프로필 판정 (DB 를 쓰지 않는 순수 함수 모음)
 * - 프로필 입력 검증 : 내 정보(본인)와 관리자 > 사용자 관리 공용
 */
Class ProfilePolicy
{
    const MAX_TEXT    = 200;            // 담당 업무·한 줄 소개 최대 글자 수
    const MAX_KEYWORD = 50;             // 검색어 최대 글자 수
    const NO_DEPT     = '부서 미지정';

    /**
     * 프로필 입력 검증 → 오류 문구 (통과면 빈 문자열)
     * - 연락처는 빈 값 허용, 있으면 숫자·-·+·공백 20자 이하 (관리자 화면과 같은 규칙)
     */
    public static function checkProfile( String $cPhone, String $cDuty, String $cIntro ) : String
    {
        if ($cPhone != '' && !preg_match('/^[0-9\-+ ]{1,20}$/', $cPhone)) {
            return '연락처는 숫자와 - 만 입력해 주세요.';
        }
        if (mb_strlen($cDuty) > self::MAX_TEXT) {
            return '담당 업무는 '.self::MAX_TEXT.'자 이하로 입력해 주세요.';
        }
        if (mb_strlen($cIntro) > self::MAX_TEXT) {
            return '한 줄 소개는 '.self::MAX_TEXT.'자 이하로 입력해 주세요.';
        }

        return '';
    }

    /**
     * 검색어 정리 : 문자열이 아니면 빈 값, 태그·앞뒤 공백 제거, 50자로 자름
     * - LIKE 특수문자·따옴표 이스케이프는 모델에서 함
     */
    public static function cleanKeyword( $vKeyword ) : String
    {
        if (!is_string($vKeyword)) {
            return '';
        }

        return mb_substr( trim( strip_tags( $vKeyword ) ), 0, self::MAX_KEYWORD );
    }

    /**
     * 이름 첫 글자 (사진이 없을 때 아바타에 표시) / 빈 이름은 ?
     */
    public static function initial( String $cName ) : String
    {
        $cName = trim($cName);

        return $cName == '' ? '?' : mb_substr( $cName, 0, 1 );
    }

    /**
     * 카드에 보여줄 부서명 : 부서가 없거나 사용 중지된 부서면 "부서 미지정"
     */
    public static function deptLabel( Array $aRow ) : String
    {
        $cDeptName = (string)( $aRow['cDeptName'] ?? '' );

        if ($cDeptName == '' || ( $aRow['emDeptUse'] ?? '' ) != 'Y') {
            return self::NO_DEPT;
        }

        return $cDeptName;
    }
}
