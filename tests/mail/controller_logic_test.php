<?php
require __DIR__.'/../bootstrap.php';

use App\mail\MailAddress;

t_eq( MailAddress::planUseChange('N','Y'), 'add', '다시 사용' );
t_eq( MailAddress::planUseChange('Y','N'), 'del', '사용 중지' );
t_eq( MailAddress::planUseChange('Y','Y'), '', '변화 없음' );
t_eq( MailAddress::planUseChange('N','N'), '', '계속 중지' );
