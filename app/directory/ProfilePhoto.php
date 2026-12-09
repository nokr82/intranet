<?php
namespace App\directory;

use App\func\CommonClass;

/**
 * 프로필 사진 파일 (files/profile/)
 * - 웹에서 바로 열리지 않는 폴더 → /directory/photo 로 로그인한 사람에게만 보냄
 * - 저장 이름은 uploadImage 가 만든 랜덤 이름 (profile_날짜_랜덤.확장자)
 */
Class ProfilePhoto
{
    const DIR = __DIR__.'/../../files/profile/';

    /**
     * 저장된 사진의 전체 경로 / 파일명이 비었거나 폴더를 벗어나거나 파일이 없으면 빈 문자열
     */
    public static function path( String $cFile ) : String
    {
        if ($cFile == '' || basename($cFile) !== $cFile) {
            return '';
        }

        $cPath = self::DIR.$cFile;

        return is_file($cPath) ? $cPath : '';
    }

    /**
     * 업로드 저장 (png/jpg/gif/webp, 2MB 이하 : uploadImage 규칙)
     * return : [ 'result' => bool, 'msg' => 오류 문구, 'cFileName' => 저장된 파일명 ]
     */
    public static function save( Array $aFile ) : Array
    {
        return CommonClass::uploadImage( $aFile, self::DIR, 'profile' );
    }

    /**
     * 사진 파일 삭제 (없으면 아무것도 안 함)
     */
    public static function delete( String $cFile ) : void
    {
        $cPath = self::path( $cFile );

        if ($cPath != '') {
            @unlink( $cPath );
        }
    }

    /**
     * 화면에서 쓸 사진 주소 / 사진이 없으면 빈 문자열
     * - 파일명을 v 로 붙여서 사진을 바꾸면 브라우저 캐시가 자동으로 무효가 됨
     */
    public static function url( Array $aMember ) : String
    {
        $cPhoto = (string)( $aMember['cPhoto'] ?? '' );

        if ($cPhoto == '') {
            return '';
        }

        return '/directory/photo?nIdx='.intval( $aMember['nIdx'] ?? 0 ).'&v='.rawurlencode( $cPhoto );
    }
}
