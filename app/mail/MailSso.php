<?php
namespace App\mail;

use App\func\CommonClass;

/**
 * 웹메일 자동 로그인용 1회성 토큰 (유효 60초)
 */
class MailSso
{
    /**
     * 토큰 생성 : 페이로드 JSON 을 메일 전용 키로 암호화 (키가 64자 hex 가 아니면 빈 문자열)
     */
    public static function makeToken( int $nUserNo, string $cEmail, string $cName, string $cKey, int $nNow ) : string
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $cKey)) {
            return '';
        }

        $cJson = json_encode([
            'n'  => $nUserNo,
            'e'  => $cEmail,
            'nm' => $cName,
            'x'  => $nNow + 60,
            'r'  => bin2hex(random_bytes(16)),
        ], JSON_UNESCAPED_UNICODE);

        return CommonClass::opensslEncrypt2($cJson, $cKey);
    }
}
