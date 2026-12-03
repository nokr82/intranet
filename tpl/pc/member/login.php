<?php
/**
 * 로그인 화면 (레이아웃 없이 단독)
 * 사용 변수 : $setting, $cRet(로그인 후 이동 주소), $cCsrfToken
 */
use App\func\CommonClass As C;

$cCompanyName = C::h( $setting['cCompanyName'] );
// 파일이 실제로 있을 때만 로고 표시 (없으면 회사명 글자)
$cLogoUrl     = $setting['cLogoFile'] != '' && is_file(__DIR__.'/../../../public/upload/logo/'.basename($setting['cLogoFile'])) ? '/upload/logo/'.rawurlencode($setting['cLogoFile']) : '';
$cFaviconUrl  = $setting['cFaviconFile'] != '' ? '/upload/logo/'.rawurlencode($setting['cFaviconFile']) : '';
$cMainColor   = preg_match('/^#[0-9a-fA-F]{6}$/', $setting['cMainColor']) ? $setting['cMainColor'] : '#007bff';
?>
<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>로그인 - <?= $cCompanyName ?></title>
    <?php if ($cFaviconUrl != '') { ?><link rel="icon" href="<?= C::h($cFaviconUrl) ?>"><?php } ?>
    <link rel="stylesheet" href="/plugins/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="/plugins/adminlte/adminlte.min.css">
    <link rel="stylesheet" href="/css/intranet.css?v=1">
    <style>:root { --main-color: <?= $cMainColor ?>; }</style>
</head>
<body class="hold-transition login-page">
<div class="login-box">
    <div class="login-logo">
        <?php if ($cLogoUrl != '') { ?>
            <img src="<?= C::h($cLogoUrl) ?>" alt="<?= $cCompanyName ?>" class="login-logo-img">
        <?php } else { ?>
            <b><?= $cCompanyName ?></b>
        <?php } ?>
    </div>

    <div class="card card-outline card-main">
        <div class="card-body login-card-body">
            <form action="/member/loginProc" method="post" autocomplete="off">
                <input type="hidden" name="_token" value="<?= C::h($cCsrfToken) ?>">
                <input type="hidden" name="ret" value="<?= C::h($cRet) ?>">

                <div class="input-group mb-3">
                    <input type="text" name="cUserId" class="form-control" placeholder="아이디" maxlength="50" required autofocus>
                    <div class="input-group-append"><div class="input-group-text"><span class="fas fa-user"></span></div></div>
                </div>
                <div class="input-group mb-3">
                    <input type="password" name="cPass" class="form-control" placeholder="비밀번호" required>
                    <div class="input-group-append"><div class="input-group-text"><span class="fas fa-lock"></span></div></div>
                </div>
                <button type="submit" class="btn btn-main btn-block">로그인</button>
            </form>
        </div>
    </div>
</div>
</body>
</html>
