<?php
/**
 * 프론트 컨트롤러 (꿀파일 public/index.php 구조 동일)
 *
 * URL 규칙 : /{폴더}/{메서드}
 *   /               → App\IndexController
 *   /board/list     → App\board\BoardController::list()
 *   /admin          → App\admin\AdminController::index()
 */
require_once dirname(__FILE__).'/../vendor/autoload.php';

// PHP 시간대 고정 (DB 는 MySQLiClass 에서 +09:00 으로 맞춤 → PHP·DB 시간 일치)
date_default_timezone_set('Asia/Seoul');

// 사이트 점검시 아래 주석 제거
// if ($_SERVER['REMOTE_ADDR'] != '127.0.0.1') {
//     require_once dirname(__FILE__).'/inspection.php';
//     exit;
// }

$__RequestPath__ = parse_url( $_SERVER['REQUEST_URI'] );

// 설치 전이면 설치 마법사로 (설치 후에는 /install 접근 시 InstallController 가 막음)
$__bInstalled__ = \App\func\CommonClass::isInstalled();
if (!$__bInstalled__ && $__RequestPath__['path'] !== '/install' && strpos( (string)$__RequestPath__['path'], '/install/' ) !== 0) {
    header('Location: /install');
    exit;
}

if( !empty( $__RequestPath__['path'] ) && isset( $__RequestPath__['path'] ) ){

    if( $__RequestPath__['path'] == '/' )
    {
        if( is_file( __DIR__.'/../app/IndexController.php' ) ){
            $oInstance = new \App\IndexController;
            $oInstance->index();
        }
    }
    else{
        $oDivideControllerData = new \App\DivideController( $__RequestPath__['path'] );

        // 폴더명은 영문 소문자·숫자·_ 만 허용 (../ 같은 경로 조작 차단)
        $bValidPath = preg_match( '/^[a-z0-9_]+$/', $oDivideControllerData->rData['path'] )
                   && preg_match( '/^[A-Za-z0-9_]+$/', $oDivideControllerData->rData['func'] );

        if( $bValidPath && is_file( __DIR__.'/../app/'.$oDivideControllerData->rData['path'].'/'.$oDivideControllerData->rData['class'].'.php' ) )
        {
            $__oInstanceClass__ = '\\App\\'.$oDivideControllerData->rData['path'].'\\'.$oDivideControllerData->rData['class'];
            $oInstance = new $__oInstanceClass__;

            if( $oDivideControllerData->rData['func'] != '' ){
                // public 메서드만 호출 허용 (__construct 등 매직 메서드 제외)
                if( method_exists( $oInstance, $oDivideControllerData->rData['func'] )
                    && strpos( $oDivideControllerData->rData['func'], '__' ) !== 0
                    && is_callable( [ $oInstance, $oDivideControllerData->rData['func'] ] ) ){
                    $oInstance->{$oDivideControllerData->rData['func']}();
                }
                else{
                    if (!$__bInstalled__) { header('Location: /install'); exit; }
                    $oInstance = new \App\error\ErrorController();
                    $oInstance->index();
                }
            }
        }
        else{
            if (!$__bInstalled__) { header('Location: /install'); exit; }
            $oInstance = new \App\error\ErrorController();
            $oInstance->index();
        }
    }
}
