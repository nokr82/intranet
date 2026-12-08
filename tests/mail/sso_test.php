<?php
require __DIR__.'/../bootstrap.php';

use App\func\CommonClass;
use App\mail\MailSso;

$cKey = str_repeat('ab', 32);
$cTok = MailSso::makeToken(7, 'hong@devhong.shop', '홍길동', $cKey, 1000);
$aP   = json_decode( CommonClass::opensslDecrypt2($cTok, $cKey), true );
t_eq( $aP['n'], 7, '회원번호' );  t_eq( $aP['e'], 'hong@devhong.shop', '메일' );
t_eq( $aP['nm'], '홍길동', '이름' ); t_eq( $aP['x'], 1060, '만료 = 지금+60' );
t_eq( strlen($aP['r']), 32, '랜덤 32자 hex' );
t_true( MailSso::makeToken(7, 'hong@devhong.shop', '홍', $cKey, 1000) !== $cTok, '매번 다른 토큰' );
t_eq( CommonClass::opensslDecrypt2($cTok, str_repeat('cd', 32)), '', '다른 키로는 복호화 불가' );
t_eq( MailSso::makeToken(7, 'hong@devhong.shop', '홍', 'short', 1000), '', '잘못된 키' );

// 회귀 : 키 인자 없이 호출하면 기존처럼 사이트 키(로그인 쿠키용)로 동작
if (preg_match('/^[a-f0-9]{64}$/', CommonClass::getConfig('site')['cSecretKey'])) {
    t_eq( CommonClass::opensslDecrypt2( CommonClass::opensslEncrypt2('쿠키값') ), '쿠키값', '키 인자 없는 기존 호출 왕복' );
} else {
    echo "  SKIP  사이트 키(config/secret.php) 없음 : 기존 호출 회귀 검증 생략\n";
}
