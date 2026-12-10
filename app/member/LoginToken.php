<?php
namespace App\member;

/**
 * 로그인 쿠키에 담는 값 (암호화 전) : "회원번호|만료시각|비밀번호 표식"
 * - 표식은 비밀번호 해시에서 만들므로, 비밀번호를 바꾸거나 초기화하면 기존 쿠키는 모두 무효
 */
Class LoginToken
{
    public static function make( int $nUserNo, int $nExpire, String $cPassHash ) : String
    {
        return $nUserNo.'|'.$nExpire.'|'.self::mark( $cPassHash );
    }

    /**
     * return : [ 'nUserNo' => 회원번호, 'cMark' => 표식 ] / 형식이 다르거나 만료면 null
     */
    public static function read( String $cPlain, int $nNow ) : ?Array
    {
        $aPart = explode( '|', $cPlain );

        if (COUNT($aPart) != 3 || intval($aPart[1]) <= $nNow) {
            return null;
        }

        return [ 'nUserNo' => intval($aPart[0]), 'cMark' => $aPart[2] ];
    }

    public static function isSamePass( String $cMark, String $cPassHash ) : bool
    {
        return $cPassHash !== '' && hash_equals( self::mark( $cPassHash ), $cMark );
    }

    private static function mark( String $cPassHash ) : String
    {
        return substr( hash( 'sha256', $cPassHash ), 0, 32 );
    }
}
