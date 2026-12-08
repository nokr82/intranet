<?php
/**
 * 인트라넷 자동 로그인 토큰 검증 (인트라넷 MailSso / CommonClass::opensslEncrypt2 와 같은 형식의 독립 구현)
 *
 * 토큰 = base64url( mac(32) | iv(16) | enc ), 패딩 없음
 *  - enc = AES-256-CBC( 페이로드 JSON, hex2bin(키), iv )
 *  - mac = HMAC-SHA256( iv.enc, 키(64자 hex 문자열 그대로) )
 *  - 페이로드 = {"n":회원번호,"e":메일,"nm":이름,"x":만료 유닉스시각,"r":32자 hex 랜덤}
 *
 * Roundcube 컨테이너에는 인트라넷 소스가 없으므로 이 파일 하나로 완결되어야 한다.
 * PHP 7.4 / 8.x 호환.
 */
class IntranetSsoToken
{
    /**
     * 토큰 검증 : 실패하면 null, 성공하면 ['n'=>int,'e'=>string(소문자),'nm'=>string,'r'=>string,'x'=>int]
     * - x(만료시각)는 nonce 행 보관 기한에 쓴다.
     * - 1회용(nonce) 검사는 호출하는 쪽(DB)에서 한다.
     */
    public static function verify( string $cToken, string $cKey, string $cDomain, int $nNow ) : ?array
    {
        // 키는 64자 hex 만 허용 (빈 키·짧은 키로는 누구나 위조 가능)
        if (!preg_match('/^[a-f0-9]{64}$/', $cKey)) {
            return null;
        }
        $cDomain = strtolower(trim($cDomain));
        if ($cDomain === '' || !preg_match('/^[a-z0-9.-]+$/', $cDomain)) {
            return null;
        }
        if ($cToken === '' || strlen($cToken) > 4096 || !preg_match('/^[A-Za-z0-9_-]+$/', $cToken)) {
            return null;
        }

        $cRaw = base64_decode(strtr($cToken, '-_', '+/'), true);
        // mac 32 + iv 16 + 암호문 최소 1블록 16
        if ($cRaw === false || strlen($cRaw) < 64) {
            return null;
        }

        $cMac = substr($cRaw, 0, 32);
        $cIv  = substr($cRaw, 32, 16);
        $cEnc = substr($cRaw, 48);

        if (!hash_equals(hash_hmac('sha256', $cIv.$cEnc, $cKey, true), $cMac)) {
            return null;
        }

        $cJson = openssl_decrypt($cEnc, 'AES-256-CBC', hex2bin($cKey), OPENSSL_RAW_DATA, $cIv);
        if (!is_string($cJson) || $cJson === '') {
            return null;
        }

        $aP = json_decode($cJson, true);
        if (!is_array($aP)) {
            return null;
        }

        // 필수 키와 타입 확인
        if (!isset($aP['n'], $aP['e'], $aP['nm'], $aP['x'], $aP['r'])
            || !is_int($aP['n']) || !is_int($aP['x'])
            || !is_string($aP['e']) || !is_string($aP['nm']) || !is_string($aP['r'])) {
            return null;
        }

        // 만료 (x 시각까지 유효)
        if ($aP['x'] < $nNow) {
            return null;
        }

        // nonce : 32자 hex
        if (!preg_match('/^[a-f0-9]{32}$/', $aP['r'])) {
            return null;
        }

        // 메일 주소 : 로컬부에 @ * 공백 등 금지 (마스터 구분자 '*' 주입 방지), 도메인은 정확히 일치
        $cEmail = strtolower($aP['e']);
        $nAt    = strrpos($cEmail, '@');
        if ($nAt === false || $nAt === 0) {
            return null;
        }
        $cLocal = substr($cEmail, 0, $nAt);
        if (substr($cEmail, $nAt + 1) !== $cDomain || !preg_match('/^[a-z0-9._-]+$/', $cLocal)) {
            return null;
        }

        return [
            'n'  => $aP['n'],
            'e'  => $cEmail,
            'nm' => $aP['nm'],
            'r'  => $aP['r'],
            'x'  => $aP['x'],
        ];
    }
}
