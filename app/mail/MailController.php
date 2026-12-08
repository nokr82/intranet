<?php
namespace App\mail;

use App\BaseController;
use App\func\CommonClass;

/**
 * 사내 메일
 *   /mail/go   웹메일로 자동 로그인하며 이동 (로그인 필수)
 */
Class MailController extends BaseController
{
    public function __construct()
    {
        parent::__construct();

        $this->checkLogin();
    }

    /**
     * 웹메일 자동 로그인 : 1회용 토큰(60초)을 붙여 웹메일 SSO 주소로 이동
     */
    public function go()
    {
        // 토큰이 주소에 실려 가므로 Referer 로 새거나 캐시되지 않게 한다
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: no-store');

        $aSetting = $this->viewClass->__getShareDataVal('setting');
        $aMember  = $this->viewClass->__getShareDataVal('member');
        $aConf    = CommonClass::getConfig('site');

        if (($aSetting['emMailUse'] ?? 'N') !== 'Y') {
            CommonClass::alertMove('메일 기능이 꺼져 있습니다.', '/');
        }

        $cKey = (string)($aConf['cMailSsoKey'] ?? '');
        $cUrl = rtrim((string)($aSetting['cWebmailUrl'] ?? ''), '/');
        if ($cKey == '' || $cUrl == '' || strpos($cUrl, 'https://') !== 0) {
            CommonClass::alertMove('메일 설정이 끝나지 않았습니다. 관리자에게 문의하세요.', '/');
        }

        $cEmail = MailAddress::toAddress( (string)$aMember['cUserId'], (string)($aSetting['cMailDomain'] ?? '') );
        if ($cEmail == '' || ($aSetting['cMailDomain'] ?? '') == '') {
            CommonClass::alertMove('이 아이디로는 회사 메일을 쓸 수 없습니다. 관리자에게 문의하세요.', '/');
        }

        $cToken = MailSso::makeToken( intval($aMember['nIdx']), $cEmail, (string)$aMember['cName'], $cKey, time() );
        if ($cToken == '') {
            CommonClass::alertMove('메일 설정이 끝나지 않았습니다. 관리자에게 문의하세요.', '/');
        }

        CommonClass::moveUrl( $cUrl.'/?_task=login&_action=sso&t='.rawurlencode($cToken) );
    }
}
