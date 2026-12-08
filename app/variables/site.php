<?php
/**
 * 사이트 공통 설정 (모든 설치에서 같음)
 * - 설치마다 다른 값(DB 접속, 암호화 키)은 config/ 폴더에 따로 저장 → 설치 마법사가 생성
 *     config/db.php      DB 접속 정보
 *     config/secret.php  로그인 쿠키 암호화 키
 *     config/mail.php    웹메일 자동 로그인 토큰 키
 * - 회사명·로고 등 화면 설정은 DB(TBL_SETTING) → 관리자 > 회사 설정에서 변경
 */
$cSecretFile = __DIR__.'/../../config/secret.php';
$cMailFile   = __DIR__.'/../../config/mail.php';

return [
    // 로그인 쿠키 암호화 키 (설치 마법사가 무작위로 만들어 config/secret.php 에 저장)
    'cSecretKey'   => is_file($cSecretFile) ? (string)include $cSecretFile : '',
    // 웹메일 자동 로그인 토큰 키 (config/mail.php 가 반환하는 64자 hex, 없으면 빈 값)
    'cMailSsoKey'  => is_file($cMailFile) ? (string)include $cMailFile : '',
    'nLoginExpire' => 60 * 60 * 12,     // 로그인 유지 시간(초) : 12시간
    'nLoginFailMax'=> 5,                // 로그인 연속 실패 허용 횟수
    'nLoginLockMin'=> 10,               // 실패 초과 시 잠금 시간(분)

    // 게시판 첨부 (php.ini 의 upload_max_filesize / post_max_size 도 이보다 크게 설정해야 함)
    'nFileMaxSize' => 20 * 1024 * 1024, // 파일 1개 최대 크기 : 20MB
    'nFileMaxCnt'  => 5,                // 글 1개당 최대 첨부 수
    'nImageMaxSize'=> 5 * 1024 * 1024,  // 에디터 본문 이미지 최대 크기 : 5MB
    // 올릴 수 없는 확장자 (서버에서 실행될 수 있는 파일)
    'aFileDenyExt' => [ 'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps', 'cgi', 'pl', 'py', 'jsp', 'asp', 'aspx', 'sh', 'htaccess', 'htm', 'html', 'svg', 'js' ],
];
