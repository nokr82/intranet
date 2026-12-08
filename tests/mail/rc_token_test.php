<?php
// Roundcube 플러그인 토큰 검증기와 인트라넷 MailSso 토큰 생성기의 호환 확인
require __DIR__.'/../bootstrap.php';
require_once __DIR__.'/../../docker/roundcube/plugins/intranet_sso/IntranetSsoToken.php';

use App\mail\MailSso;

$k = str_repeat('ab', 32);
$t = MailSso::makeToken(7, 'hong@devhong.shop', '홍길동', $k, 1000);
$a = IntranetSsoToken::verify($t, $k, 'devhong.shop', 1030);
t_eq( $a['e'] ?? null, 'hong@devhong.shop', '정상' );  t_eq( $a['nm'] ?? null, '홍길동', '이름' );
t_eq( $a['n'] ?? null, 7, '회원번호' );  t_eq( strlen($a['r'] ?? ''), 32, '랜덤 nonce 32자' );
t_eq( IntranetSsoToken::verify($t, $k, 'devhong.shop', 1060) !== null, true, '만료 시각 정각은 유효' );
t_eq( IntranetSsoToken::verify($t, $k, 'devhong.shop', 1061), null, '만료' );
t_eq( IntranetSsoToken::verify(substr($t,0,-2).'AA', $k, 'devhong.shop', 1030), null, '변조' );
t_eq( IntranetSsoToken::verify($t, str_repeat('cd',32), 'devhong.shop', 1030), null, '다른 키' );
$t2 = MailSso::makeToken(7, 'evil@gmail.com', 'x', $k, 1000);
t_eq( IntranetSsoToken::verify($t2, $k, 'devhong.shop', 1030), null, '다른 도메인' );
t_eq( IntranetSsoToken::verify('', $k, 'devhong.shop', 1030), null, '빈 토큰' );

// 추가 방어 케이스
$t3 = MailSso::makeToken(7, 'evil@xdevhong.shop', 'x', $k, 1000);
t_eq( IntranetSsoToken::verify($t3, $k, 'devhong.shop', 1030), null, '도메인 접미사 속임 (xdevhong.shop)' );
$t4 = MailSso::makeToken(7, 'a@b@devhong.shop', 'x', $k, 1000);
t_eq( IntranetSsoToken::verify($t4, $k, 'devhong.shop', 1030), null, '@ 가 두 개인 주소' );
$t5 = MailSso::makeToken(7, 'a*master@devhong.shop', 'x', $k, 1000);
t_eq( IntranetSsoToken::verify($t5, $k, 'devhong.shop', 1030), null, '* 가 들어간 주소 (마스터 구분자 주입)' );
t_eq( IntranetSsoToken::verify($t, '', 'devhong.shop', 1030), null, '빈 키' );
t_eq( IntranetSsoToken::verify($t, 'short', 'devhong.shop', 1030), null, '잘못된 키 형식' );
t_eq( IntranetSsoToken::verify($t, $k, '', 1030), null, '빈 도메인' );
t_eq( IntranetSsoToken::verify('!!!*', $k, 'devhong.shop', 1030), null, 'base64 아닌 토큰' );
$a2 = IntranetSsoToken::verify(MailSso::makeToken(7, 'Hong@DevHong.Shop', 'x', $k, 1000), $k, 'devhong.shop', 1030);
t_eq( $a2['e'] ?? null, 'hong@devhong.shop', '대소문자 섞인 주소는 소문자로 정규화' );

// 필수 키 누락 / 타입 이상 페이로드 : 같은 형식으로 직접 암호화
$fnEnc = function (string $cJson) use ($k) : string {
    $cIv  = random_bytes(16);
    $cEnc = openssl_encrypt($cJson, 'AES-256-CBC', hex2bin($k), OPENSSL_RAW_DATA, $cIv);
    $cMac = hash_hmac('sha256', $cIv.$cEnc, $k, true);
    return rtrim(strtr(base64_encode($cMac.$cIv.$cEnc), '+/', '-_'), '=');
};
t_eq( IntranetSsoToken::verify($fnEnc('{"n":7,"e":"hong@devhong.shop","nm":"홍","x":2000}'), $k, 'devhong.shop', 1030), null, 'r 누락' );
t_eq( IntranetSsoToken::verify($fnEnc('{"n":7,"e":"hong@devhong.shop","nm":"홍","r":"'.str_repeat('a',32).'"}'), $k, 'devhong.shop', 1030), null, 'x 누락' );
t_eq( IntranetSsoToken::verify($fnEnc('{"n":7,"e":"hong@devhong.shop","nm":"홍","x":"2000","r":"'.str_repeat('a',32).'"}'), $k, 'devhong.shop', 1030), null, 'x 가 문자열' );
t_eq( IntranetSsoToken::verify($fnEnc('{"n":7,"e":"hong@devhong.shop","nm":"홍","x":2000,"r":"zz"}'), $k, 'devhong.shop', 1030), null, 'r 형식 이상' );
t_eq( IntranetSsoToken::verify($fnEnc('[1,2]'), $k, 'devhong.shop', 1030), null, '배열 페이로드' );
t_eq( IntranetSsoToken::verify($fnEnc('not json'), $k, 'devhong.shop', 1030), null, 'JSON 아님' );
