<?php
namespace App\func;

/**
 * 공통 함수 모음 (꿀파일 CommonClass 메서드명 동일)
 */
Class CommonClass
{
    public function __construct()
    {
    }

    /**
     * 비밀번호 암호화 (bcrypt)
     */
    public function makeUserPass( String $cPass )
    {
        return password_hash( $cPass, PASSWORD_DEFAULT );
    }

    /**
     * 비밀번호 확인
     */
    public function verifyPass( String $cPass, String $cMakePass )
    {
        return password_verify( $cPass, $cMakePass );
    }

    /**
     * 설치별 설정 폴더 (db.php, secret.php, installed.lock)
     */
    public static function configDir() : String
    {
        return dirname(__DIR__, 2).'/config/';
    }

    /**
     * 설치 완료 여부 (설치 마법사 마지막 단계에서 installed.lock 생성)
     */
    public static function isInstalled() : bool
    {
        return is_file( self::configDir().'installed.lock' ) && is_file( self::configDir().'db.php' );
    }

    /**
     * 이미지 업로드 (로고·파비콘 : 회사 설정, 설치 마법사 공용)
     * - png/jpg/gif/webp (파비콘은 ico 도), 2MB 이하 / SVG 는 스크립트를 넣을 수 있어 제외
     * - 확장자가 아니라 실제 내용(getimagesize)으로 판단, 저장 이름은 랜덤
     * return : [ 'result' => bool, 'msg' => 오류 문구, 'cFileName' => 저장된 파일명 ]
     */
    public static function uploadImage( Array $aFile, String $cDir, String $cPrefix ) : Array
    {
        $aAllow = [ IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp' ];

        // 파비콘은 ico 도 허용
        if ($cPrefix == 'favicon') {
            $aAllow[ IMAGETYPE_ICO ] = 'ico';
        }

        if ($aFile['error'] != UPLOAD_ERR_OK || !is_uploaded_file($aFile['tmp_name'])) {
            return [ 'result' => false, 'msg' => '파일 업로드에 실패했습니다.' ];
        }
        if ($aFile['size'] > 2 * 1024 * 1024) {
            return [ 'result' => false, 'msg' => '이미지는 2MB 이하만 올릴 수 있습니다.' ];
        }

        $aInfo = @getimagesize( $aFile['tmp_name'] );
        if ($aInfo === false || !isset($aAllow[ $aInfo[2] ])) {
            return [ 'result' => false, 'msg' => implode(', ', array_unique($aAllow)).' 이미지만 올릴 수 있습니다.' ];
        }

        if (!is_dir($cDir)) {
            @mkdir( $cDir, 0755, true );
        }

        $cFileName = $cPrefix.'_'.date('YmdHis').'_'.bin2hex(random_bytes(4)).'.'.$aAllow[ $aInfo[2] ];

        if (!move_uploaded_file( $aFile['tmp_name'], rtrim($cDir, '/').'/'.$cFileName )) {
            return [ 'result' => false, 'msg' => '파일 저장에 실패했습니다. upload 폴더 권한을 확인하세요.' ];
        }

        return [ 'result' => true, 'msg' => '', 'cFileName' => $cFileName ];
    }

    /**
     * 임시 비밀번호 생성 (10자, 영문+숫자 반드시 포함)
     * - 헷갈리는 글자(0 O o 1 l I) 제외 : 관리자가 말이나 메신저로 전달할 때 오타 방지
     */
    public static function makeTempPass() : String
    {
        $cLetter = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';
        $cDigit  = '23456789';
        $cAll    = $cLetter.$cDigit;

        $aPass = [
            $cLetter[ random_int(0, strlen($cLetter) - 1) ],
            $cDigit[ random_int(0, strlen($cDigit) - 1) ],
        ];
        for ($i = 0; $i < 8; $i++) {
            $aPass[] = $cAll[ random_int(0, strlen($cAll) - 1) ];
        }
        shuffle($aPass);

        return implode('', $aPass);
    }

    /**
     * 비밀번호 규칙 확인 → 문제 있으면 안내 문구, 통과면 빈 문자열
     * - 8자 이상, 영문 + 숫자 포함
     * - 72바이트 이하 : bcrypt 는 72바이트 이후를 무시하므로 그 이상은 의미 없음
     */
    public static function checkPassRule( String $cPass ) : String
    {
        if (strlen($cPass) < 8) {
            return '비밀번호는 8자 이상이어야 합니다.';
        }
        if (strlen($cPass) > 72) {
            return '비밀번호가 너무 깁니다. (영문 기준 72자 이하)';
        }
        if (!preg_match('/[A-Za-z]/', $cPass) || !preg_match('/[0-9]/', $cPass)) {
            return '비밀번호는 영문과 숫자를 모두 포함해야 합니다.';
        }

        return '';
    }

    /**
     * app/variables/{파일명}.php 설정 배열 가져오기
     */
    public static function getConfig( String $cFileName ) : Array
    {
        static $aCache = [];

        if (!isset($aCache[$cFileName])) {
            $cFile = dirname(__FILE__).'/../variables/'.basename($cFileName).'.php';
            $aCache[$cFileName] = is_file($cFile) ? include $cFile : [];
        }

        return is_array($aCache[$cFileName]) ? $aCache[$cFileName] : [];
    }

    /**
     * GET / POST 값 하나 가져오기 (POST 우선)
     */
    public static function getRequest( String $val )
    {
        if (isset($_POST[$val])) {
            return is_array($_POST[$val]) ? $_POST[$val] : trim($_POST[$val]);
        }
        if (isset($_GET[$val])) {
            return is_array($_GET[$val]) ? $_GET[$val] : trim($_GET[$val]);
        }
        return '';
    }

    /**
     * GET + POST 전체
     */
    public static function getRequestAll() : Array
    {
        return array_merge( $_GET, $_POST );
    }

    /**
     * 쿠키 생성 (HttpOnly + SameSite=Lax, PHP 7.3+ 옵션 배열 방식)
     */
    public static function __setCookie( String $cCookieName='', String $vals='', int $nExpire=0 ) : void
    {
        if ($cCookieName == '') {
            return;
        }

        $bSecure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

        setcookie( $cCookieName, $vals, [
            'expires'  => $nExpire,
            'path'     => '/',
            'secure'   => $bSecure,
            'httponly' => true,      // JS 에서 쿠키 접근 차단
            'samesite' => 'Lax',     // 외부 사이트에서 POST 로 넘어올 때 쿠키 미전송 (CSRF 1차 방어)
        ] );
        $_COOKIE[$cCookieName] = $vals;
    }

    /**
     * 쿠키 가져오기
     */
    public static function __getCookie( String $cCookieName )
    {
        return isset($_COOKIE[$cCookieName]) ? $_COOKIE[$cCookieName] : '';
    }

    /**
     * 쿠키 삭제
     */
    public static function __deleteCookie( String $cCookieName='' )
    {
        self::__setCookie( $cCookieName, '', time() - 3600 );
        unset($_COOKIE[$cCookieName]);
    }

    /**
     * 페이지 이동
     */
    public static function moveUrl( String $url='/' ) : void
    {
        header('Location: '.$url);
        exit;
    }

    /**
     * 알림창 띄우고 이동 (url 비우면 뒤로가기)
     */
    public static function alertMove( String $cMsg, String $url='' ) : void
    {
        header('Content-Type: text/html; charset=utf-8');
        echo '<script>';
        echo 'alert('.json_encode($cMsg, JSON_UNESCAPED_UNICODE).');';
        echo $url != '' ? 'location.replace('.json_encode($url).');' : 'history.back();';
        echo '</script>';
        exit;
    }

    /**
     * JSON 응답 후 종료 (ajax 용)
     */
    public static function jsonOut( Array $aData ) : void
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode( $aData, JSON_UNESCAPED_UNICODE );
        exit;
    }

    /**
     * ajax 요청 여부
     */
    public static function checkAjax() : bool
    {
        return isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';
    }

    /**
     * 문자열 암호화 (AES-256-CBC + HMAC) : 로그인 쿠키 등에 사용
     */
    public static function opensslEncrypt2( $str ) : String
    {
        $cKey = self::getConfig('site')['cSecretKey'];

        // 키가 없으면(config/secret.php 없음) 암호화하지 않음 → 빈 키로 만든 쿠키는 누구나 위조 가능하므로
        if (!preg_match('/^[a-f0-9]{64}$/', $cKey)) {
            error_log('[ERROR] config/secret.php 없음 : 로그인 쿠키를 만들 수 없습니다.');
            return '';
        }
        $cIv  = random_bytes(16);
        $cEnc = openssl_encrypt( (string)$str, 'AES-256-CBC', hex2bin(substr($cKey, 0, 64)), OPENSSL_RAW_DATA, $cIv );
        $cMac = hash_hmac( 'sha256', $cIv.$cEnc, $cKey, true );

        // URL/쿠키에 안전한 base64
        return rtrim( strtr( base64_encode($cMac.$cIv.$cEnc), '+/', '-_' ), '=' );
    }

    /**
     * 문자열 복호화 (위조·변조 시 빈 문자열)
     */
    public static function opensslDecrypt2( $str ) : String
    {
        $cKey = self::getConfig('site')['cSecretKey'];

        if (!preg_match('/^[a-f0-9]{64}$/', $cKey)) {
            return '';
        }
        $cRaw = base64_decode( strtr( (string)$str, '-_', '+/' ) );

        if ($cRaw === false || strlen($cRaw) < 49) {
            return '';
        }

        $cMac = substr($cRaw, 0, 32);
        $cIv  = substr($cRaw, 32, 16);
        $cEnc = substr($cRaw, 48);

        if (!hash_equals( hash_hmac('sha256', $cIv.$cEnc, $cKey, true), $cMac )) {
            return '';
        }

        $cDec = openssl_decrypt( $cEnc, 'AES-256-CBC', hex2bin(substr($cKey, 0, 64)), OPENSSL_RAW_DATA, $cIv );

        return $cDec === false ? '' : $cDec;
    }

    /**
     * CSRF 토큰 (로그인 쿠키 기반, 세션 미사용)
     * - 폼 : <input type="hidden" name="_token" value="<?= CommonClass::csrfToken() ?>">
     */
    public static function csrfToken() : String
    {
        $cToken = self::__getCookie('cCsrf');

        if ($cToken == '' || !preg_match('/^[a-f0-9]{32}$/', $cToken)) {
            $cToken = bin2hex(random_bytes(16));
            self::__setCookie( 'cCsrf', $cToken, 0 );
        }

        return $cToken;
    }

    /**
     * CSRF 확인 (POST 처리 메서드 첫 줄에서 호출)
     */
    public static function checkCsrf() : bool
    {
        $cToken = self::getRequest('_token');
        if ($cToken == '' && isset($_SERVER['HTTP_X_CSRF_TOKEN'])) {
            $cToken = $_SERVER['HTTP_X_CSRF_TOKEN'];
        }

        $cCookie = self::__getCookie('cCsrf');

        return $cCookie != '' && is_string($cToken) && hash_equals( $cCookie, $cToken );
    }

    /**
     * HTML 출력용 이스케이프 (뷰에서 <?= CommonClass::h($cTitle) ?>)
     */
    public static function h( $str ) : String
    {
        return htmlspecialchars( (string)$str, ENT_QUOTES, 'UTF-8' );
    }

    /**
     * 에디터 HTML 정제 (XSS 차단)
     * - 허용 목록 방식 : 아래에 적은 태그·속성·CSS 만 남기고 나머지(script, onerror, javascript: 등)는 모두 제거
     * - HTMLPurifier 미설치 시 : 태그를 전부 글자로 바꿔 저장 (안전하지만 서식은 사라짐)
     *   설치 : composer require ezyang/htmlpurifier:^4.17
     */
    public static function purifyHtml( String $cHtml ) : String
    {
        if (!class_exists('HTMLPurifier')) {
            return nl2br( self::h( strip_tags( $cHtml ) ) );
        }

        static $oPurifier = null;

        if ($oPurifier === null) {
            $oConfig = \HTMLPurifier_Config::createDefault();
            $oConfig->set('Core.Encoding', 'UTF-8');
            $oConfig->set('HTML.Doctype', 'HTML 4.01 Transitional');
            $oConfig->set('HTML.Allowed',
                'p,br,span,div,b,strong,i,em,u,s,strike,sub,sup,h1,h2,h3,h4,h5,h6,blockquote,pre,code,hr,'
                .'ul,ol,li,a[href|target],img[src|alt|width|height|style],'
                .'table[class|style|border],thead,tbody,tr,th[colspan|rowspan|style],td[colspan|rowspan|style],'
                .'*[style]'
            );
            $oConfig->set('CSS.AllowedProperties', 'color,background-color,font-weight,font-style,font-size,text-decoration,text-align,width,height,margin-left,line-height');
            $oConfig->set('URI.AllowedSchemes', [ 'http' => true, 'https' => true, 'mailto' => true ]);
            $oConfig->set('Attr.AllowedFrameTargets', [ '_blank' ]);
            $oConfig->set('HTML.TargetNoopener', true);      // target=_blank 링크에 rel=noopener 자동 추가

            // 정의 캐시 폴더 (없으면 매 요청마다 설정을 다시 만들어 느려짐)
            $cCacheDir = sys_get_temp_dir().'/intranet_htmlpurifier';
            if (!is_dir($cCacheDir)) { @mkdir($cCacheDir, 0777, true); }
            if (is_writable($cCacheDir)) {
                $oConfig->set('Cache.SerializerPath', $cCacheDir);
            } else {
                $oConfig->set('Cache.DefinitionImpl', null);
            }

            $oPurifier = new \HTMLPurifier( $oConfig );
        }

        return $oPurifier->purify( $cHtml );
    }

    /**
     * 업로드 파일명 정리 : 경로·제어문자 제거, 255바이트 이내
     */
    public static function cleanFileName( String $cName ) : String
    {
        $cName = basename( str_replace( '\\', '/', $cName ) );
        $cName = preg_replace( '/[\x00-\x1F\x7F"<>|:*?]/u', '', $cName );
        $cName = trim( $cName, " .\t" );

        if ($cName === '') {
            $cName = 'file';
        }

        // 너무 길면 확장자는 살리고 앞부분만 자름 (한글 글자 중간에서 잘리지 않게 mb_strcut)
        if (strlen($cName) > 200) {
            $cExt  = pathinfo( $cName, PATHINFO_EXTENSION );
            $cBase = pathinfo( $cName, PATHINFO_FILENAME );
            $nKeep = 200 - ($cExt !== '' ? strlen($cExt) + 1 : 0);
            $cName = mb_strcut( $cBase, 0, max(1, $nKeep), 'UTF-8' ).($cExt !== '' ? '.'.$cExt : '');
        }

        return $cName;
    }

    /**
     * 파일 크기 표시 (1048576 → 1.0 MB)
     */
    public function getFileConvert( int $nSize ) : String
    {
        $aUnit = [ 'B', 'KB', 'MB', 'GB', 'TB' ];
        $i = 0;
        $fSize = $nSize;

        while ($fSize >= 1024 && $i < COUNT($aUnit) - 1) {
            $fSize /= 1024;
            $i++;
        }

        return ($i == 0 ? $fSize : number_format($fSize, 1)).' '.$aUnit[$i];
    }

}
