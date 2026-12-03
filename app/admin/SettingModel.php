<?php
namespace App\admin;

use App\Model As models;
use Exception;

/**
 * 회사 설정 (TBL_SETTING : cKey / txValue)
 */
Class SettingModel extends models
{
    // 설정 기본값 (DB 에 없을 때 사용)
    protected $aDefault = [
        'cCompanyName' => '인트라넷',
        'cLogoFile'    => '',           // public/upload/logo/ 안의 파일명
        'cFaviconFile' => '',
        'cMainColor'   => '#007bff',    // 대표색 (상단바·버튼)
    ];

    public function __construct()
    {
    }

    /**
     * 전체 설정 (기본값 + DB 값)
     */
    public function getSettingAll() : Array
    {
        $aResult = $this->aDefault;

        try {
            $oData = $this->connection('slave')->getAll( "SELECT `cKey`, `txValue` FROM `TBL_SETTING`" );

            foreach ($oData As $aRow) {
                $aResult[ $aRow['cKey'] ] = $aRow['txValue'];
            }
        } catch (Exception $e) { }

        return $aResult;
    }

    /**
     * 설정 저장 (있으면 수정, 없으면 입력)
     */
    public function setSetting( String $cKey, String $cValue ) : bool
    {
        // 정해진 키만 저장
        if (!array_key_exists( $cKey, $this->aDefault )) {
            return false;
        }

        $oDB    = $this->connection('master');
        $cKey   = $oDB->escapeString( $cKey );
        $cValue = $oDB->escapeString( $cValue );

        $sQuery = "
            INSERT INTO `TBL_SETTING` (`cKey`, `txValue`, `dtUpdate`)
            VALUES ('{$cKey}', '{$cValue}', NOW())
            ON DUPLICATE KEY UPDATE `txValue` = VALUES(`txValue`), `dtUpdate` = NOW()
        ";

        return $oDB->query( $sQuery ) !== false;
    }

}
