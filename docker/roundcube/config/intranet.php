<?php
/**
 * 인트라넷 연동 Roundcube 설정 (공식 roundcube/roundcubemail 이미지가 /var/roundcube/config/*.php 로 읽음)
 * 비밀값은 파일에 적지 않고 컨테이너 환경변수에서만 읽는다.
 */

// 플러그인 : 기존 목록(ROUNDCUBEMAIL_PLUGINS 등)에 추가
$config['plugins'] = array_values(array_unique(array_merge(
    isset($config['plugins']) && is_array($config['plugins']) ? $config['plugins'] : [],
    ['intranet_sso', 'archive', 'zipdownload', 'markasjunk']
)));

$config['language']         = 'ko_KR';
$config['skin']             = 'elastic';
$config['identities_level'] = 4;      // 신원 1개, 서명만 편집 가능 (이름·주소 변경 불가 → 본인 이름·주소로만 발송)
$config['session_lifetime'] = 120;    // 분
$config['login_autocomplete'] = 0;
// 메일 1통 최대 크기 : Roundcube 는 첨부 크기 × 1.33(base64) 을 이 값과 비교 → 25MB 첨부가 되려면 35M (Postfix 36700160 과 같음)
$config['max_message_size'] = '35M';

// 서버 nginx(HTTPS) 뒤에서 동작 : 항상 https 로 간주 (보안 쿠키 등). 강제 이동(force_https)은 nginx 가 담당하므로 켜지 않음
$config['use_https'] = true;
// 서버 nginx → 127.0.0.1:8081 → 컨테이너로 들어오는 요청의 출발지 = mailnet 게이트웨이 (docker-compose.yml 에서 172.30.0.1 고정)
// 이 주소의 X-Forwarded-For 만 믿고 실제 접속자 IP 를 로그에 남김
$config['proxy_whitelist'] = ['172.30.0.1'];

// 메일서버 (같은 docker 네트워크의 mailserver 컨테이너, 인증서는 mail.devhong.shop)
$config['imap_host'] = 'ssl://mailserver:993';
$config['smtp_host'] = 'ssl://mailserver:465';
$config['imap_conn_options'] = [
    'ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => 'mail.devhong.shop'],
];
$config['smtp_conn_options'] = [
    'ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => 'mail.devhong.shop'],
];

// intranet_sso 플러그인 설정 (환경변수)
$config['intranet_sso_key']             = (string)getenv('MAIL_SSO_KEY');
$config['intranet_sso_domain']          = (string)getenv('MAIL_DOMAIN');
$config['intranet_sso_master_user']     = (string)getenv('MAIL_MASTER_USER');
$config['intranet_sso_master_password'] = (string)getenv('MAIL_MASTER_PASSWORD');
$config['intranet_sso_intranet_url']    = (string)getenv('INTRANET_URL');
$config['intranet_sso_smtp_mode']       = getenv('MAIL_SMTP_MODE') ?: 'master';   // master | internal
