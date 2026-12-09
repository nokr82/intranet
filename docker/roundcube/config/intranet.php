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
// 서버 nginx → 127.0.0.1:8081 → 컨테이너로 들어오는 요청의 출발지 = 포트가 연결된 망의 게이트웨이(서버 자신)
// roundcube 는 mailnet(게이트웨이 172.30.0.1 고정)과 default(DB 접속용, 대역 자동) 두 망에 있고,
// docker 는 둘 중 "기본 경로(default route)" 가 있는 망 하나에만 포트를 연결함 → 그 게이트웨이를 /proc/net/route 에서 읽어 함께 허용
// 이 주소들의 X-Forwarded-For 만 믿고 실제 접속자 IP 를 로그에 남김 (게이트웨이 = 서버 호스트 자신이라 신뢰 수준 동일)
$config['proxy_whitelist'] = ['172.30.0.1'];
$aRoute = @file('/proc/net/route', FILE_IGNORE_NEW_LINES);
if (is_array($aRoute)) {
    foreach ($aRoute as $cLine) {
        $aCol = preg_split('/\s+/', trim($cLine));
        // 열 : Iface Destination Gateway ... (16진수, 바이트 역순). Destination 00000000 = 기본 경로
        if (count($aCol) >= 3 && $aCol[1] === '00000000' && preg_match('/^[0-9A-Fa-f]{8}$/', $aCol[2]) && $aCol[2] !== '00000000') {
            $cGw = implode('.', array_map('hexdec', array_reverse(str_split($aCol[2], 2))));
            if (!in_array($cGw, $config['proxy_whitelist'], true)) {
                $config['proxy_whitelist'][] = $cGw;
            }
        }
    }
}
unset($aRoute, $cLine, $aCol, $cGw);

// 메일서버 (같은 docker 네트워크의 mailserver 컨테이너)
// 인증서 이름 = 환경변수 MAIL_HOST (없으면 mail.MAIL_DOMAIN). 둘 다 없으면 빈 값 → 인증서 검사 실패로 접속 거부 (검사를 끄지 않음)
$cMailHost = (string)getenv('MAIL_HOST');
if ($cMailHost === '' && (string)getenv('MAIL_DOMAIN') !== '') {
    $cMailHost = 'mail.' . getenv('MAIL_DOMAIN');
}
$config['imap_host'] = 'ssl://mailserver:993';
$config['smtp_host'] = 'ssl://mailserver:465';
$config['imap_conn_options'] = [
    'ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $cMailHost],
];
$config['smtp_conn_options'] = [
    'ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $cMailHost],
];
unset($cMailHost);

// intranet_sso 플러그인 설정 (환경변수)
$config['intranet_sso_key']             = (string)getenv('MAIL_SSO_KEY');
$config['intranet_sso_domain']          = (string)getenv('MAIL_DOMAIN');
$config['intranet_sso_master_user']     = (string)getenv('MAIL_MASTER_USER');
$config['intranet_sso_master_password'] = (string)getenv('MAIL_MASTER_PASSWORD');
$config['intranet_sso_intranet_url']    = (string)getenv('INTRANET_URL');
$config['intranet_sso_smtp_mode']       = getenv('MAIL_SMTP_MODE') ?: 'master';   // master | internal
