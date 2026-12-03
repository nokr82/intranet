<?php
namespace App;

/**
 * 뷰 처리 (꿀파일 동일)
 * - tpl/{경로}.php 를 include 해서 문자열로 반환
 * - 넘긴 값 → GET/POST → 공유 데이터 순으로 변수로 풀어 줌
 */
Class TplViewClass
{
    protected static $shareData;

    public function __construct()
    {}

    /**
     * 공유 데이터 처리 (header·본문·bottom 모든 뷰에서 사용)
     */
    public function __setShareData( Array $aData )
    {
        if (is_array($aData) && COUNT($aData) > 0) {
            foreach ($aData As $sKey => $sVal) {
                self::$shareData[$sKey] = $sVal;
            }
        }
    }

    /**
     * 공유 데이터 가져오기
     */
    public function __getShareData()
    {
        return self::$shareData;
    }

    /**
     * 공유 데이터 값 하나 가져오기
     */
    public function __getShareDataVal( String $key )
    {
        return isset(self::$shareData[ $key ]) ? self::$shareData[ $key ] : '';
    }

    /**
     * GET / POST 데이타 가져오기
     */
    public function __gpData()
    {
        switch ((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '')) {
            case 'GET' :
                return $_GET;
            break;

            case 'POST' :
                return $_POST;
            break;
        }

        return [];
    }

    public function views( $cFile, $values=[] )
    {
        if ($cFile != '') {
            $cFilePath = dirname(__FILE__).'/../tpl/'.$cFile.'.php';

            if (is_file($cFilePath)) {
                // GET / POST 변수 처리
                $requestData = $this->__gpData();

                if (is_array($requestData) && COUNT($requestData) > 0) {
                    foreach ($requestData As $sKey => $vals) {
                        ${$sKey} = $vals;
                    }
                }

                // 뷰 안에서 공유할 데이터 (요청값보다 우선)
                $oShareData = $this->__getShareData();

                if (is_array($oShareData) && COUNT($oShareData) > 0) {
                    foreach ($oShareData As $sKey => $vals) {
                        ${$sKey} = $vals;
                    }
                }

                // 컨트롤러가 직접 넘긴 값 (가장 우선)
                if (is_array($values) && COUNT($values) > 0) {
                    foreach ($values As $sKey => $vals) {
                        ${$sKey} = $vals;
                    }
                }

                ob_start();
                include $cFilePath;
                return ob_get_clean();
            }
            else {
                return 'Not Found!!';
            }
        }
        else {
            return 'Not Found!!';
        }
    }

}
