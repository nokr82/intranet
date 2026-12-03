<?php
/**
 * DB 접속 정보 (예시)
 * - 설치 마법사가 config/db.php 를 자동으로 만듦. 손으로 설치할 때만 이 파일을 db.php 로 복사해서 사용
 * - db.php 는 비밀번호가 들어 있으므로 git 에 올리지 않음 (.gitignore)
 */
return [
    'cHost'   => '127.0.0.1',
    'cPort'   => '3306',
    'cUser'   => 'intranet',
    'cPwd'    => 'CHANGE_ME',
    'cDbName' => 'intranet',
];
