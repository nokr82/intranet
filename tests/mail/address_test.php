<?php
require __DIR__.'/../bootstrap.php';

use App\mail\MailAddress;

t_true( MailAddress::isValidLocal('hong'), '일반 아이디' );
t_true( MailAddress::isValidLocal('kim.cs_01'), '점·밑줄 포함' );
t_true( !MailAddress::isValidLocal('.hong'), '점으로 시작' );
t_true( !MailAddress::isValidLocal('hong.'), '점으로 끝' );
t_true( !MailAddress::isValidLocal('a..b'), '연속 점' );
t_true( !MailAddress::isValidLocal('ab'), '3자 미만' );
t_true( !MailAddress::isValidLocal('Hong'), '대문자' );
t_eq( MailAddress::toAddress('hong', 'devhong.shop'), 'hong@devhong.shop', '주소 조합' );
t_eq( MailAddress::toAddress('hong.', 'devhong.shop'), '', '잘못된 아이디는 빈 값' );
