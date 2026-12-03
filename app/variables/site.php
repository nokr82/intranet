<?php
/**
 * 사이트(설치) 고정 설정
 * - 회사별 설치 시 cSecretKey 는 반드시 새로 생성해서 교체
 *   생성 : php -r "echo bin2hex(random_bytes(32));"
 * - 회사명·로고 등 화면 설정은 DB(TBL_SETTING) → 관리자 > 회사 설정에서 변경
 */
return [
    'cSecretKey'   => '7d27ca6659c874776f5197eef389a25b534f0437effbf2722432fa5d9c4b6ae1',  // 로그인 쿠키 암호화 키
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
