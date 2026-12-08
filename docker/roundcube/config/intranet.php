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
$config['max_message_size'] = '25M';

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
