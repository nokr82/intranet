<?php
namespace App\mail;

/**
 * 사내 메일 주소 규칙 : 로그인 아이디 = 메일 앞부분
 */
class MailAddress
{
    /**
     * 메일 앞부분으로 쓸 수 있는 아이디인가 (소문자·숫자·밑줄, 점은 중간에만 한 개씩, 3~30자)
     */
    public static function isValidLocal( string $cUserId ) : bool
    {
        $nLen = strlen($cUserId);

        return $nLen >= 3 && $nLen <= 30 && preg_match('/^[a-z0-9_]+(\.[a-z0-9_]+)*$/', $cUserId) === 1;
    }

    /**
     * 아이디 + 도메인 → 메일 주소 (아이디가 규칙에 맞지 않으면 빈 문자열)
     */
    public static function toAddress( string $cUserId, string $cDomain ) : string
    {
        return self::isValidLocal($cUserId) ? $cUserId.'@'.$cDomain : '';
    }

    /**
     * 사용 여부 변화 → 메일 계정 요청 종류 : N→Y 는 add, Y→N 은 del, 그 외는 빈 문자열
     */
    public static function planUseChange( string $cBefore, string $cAfter ) : string
    {
        if ($cBefore === $cAfter) {
            return '';
        }

        return $cAfter === 'Y' ? 'add' : ($cBefore === 'Y' ? 'del' : '');
    }
}
