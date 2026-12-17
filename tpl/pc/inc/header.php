<?php
/**
 * 공통 상단 (관리자형 레이아웃 시작)
 * 사용 변수 : $setting(회사 설정), $member(로그인 회원), $cMenu(현재 메뉴), $cPageTitle(페이지 제목), $cCsrfToken
 */
use App\func\CommonClass As C;

$cCompanyName = C::h( $setting['cCompanyName'] );
// 파일이 실제로 있을 때만 로고 표시 (없으면 회사명 글자)
$cLogoUrl     = $setting['cLogoFile'] != '' && is_file(__DIR__.'/../../../public/upload/logo/'.basename($setting['cLogoFile'])) ? '/upload/logo/'.rawurlencode($setting['cLogoFile']) : '';
$cFaviconUrl  = $setting['cFaviconFile'] != '' ? '/upload/logo/'.rawurlencode($setting['cFaviconFile']) : '';
$cMainColor   = preg_match('/^#[0-9a-fA-F]{6}$/', $setting['cMainColor']) ? $setting['cMainColor'] : '#007bff';
$cPageTitle   = isset($cPageTitle) && is_string($cPageTitle) ? $cPageTitle : '';

// 메뉴 정의 : [ 메뉴키, 주소, 아이콘, 이름, 준비중 여부 ]
$aMenuList = [
    [ 'chat',     '/chat',      'fa-comments',       '메신저',   false ],
    [ 'calendar', '/calendar',  'fa-calendar-alt',   '캘린더',   false ],
    [ 'directory', '/directory', 'fa-address-book',  '조직도', false ],
    [ 'resource', '/resource',  'fa-door-open',      '자원 예약', false ],
    [ 'task',     '/task',      'fa-tasks',          '업무',     false ],
];
// 회사 메일 (메일 사용 Y 일 때만) : 메신저 바로 뒤, 메신저 메뉴가 없으면 맨 앞. 새 탭으로 열림
if (($setting['emMailUse'] ?? 'N') == 'Y') {
    $nMailPos = 0;
    foreach ($aMenuList As $nIdx => $aMenu) {
        if ($aMenu[0] == 'chat') {
            $nMailPos = $nIdx + 1;
            break;
        }
    }
    array_splice($aMenuList, $nMailPos, 0, [[ 'mail', '/mail/go', 'fa-envelope', '메일', false ]]);
}
$bAdmin = is_array($member) && $member['emLevel'] == 'ADMIN';

// 관리자 하위 메뉴 : [ 주소에 포함되는 메서드 접두어, 주소, 아이콘, 이름 ]  (/admin/memberForm → member 메뉴 활성)
$aAdminMenu = [
    [ 'member',  '/admin/member',  'fa-users',   '사용자 관리' ],
    [ 'board',   '/admin/board',   'fa-clipboard-list', '게시판 관리' ],
    [ 'dept',    '/admin/dept',    'fa-sitemap', '부서 관리' ],
    [ 'resource', '/admin/resource', 'fa-door-open', '자원 관리' ],
    [ 'setting', '/admin/setting', 'fa-cog',     '회사 설정' ],
];
$aUriPath = explode( '/', (string)parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) );
$cSubMenu = isset($aUriPath[2]) ? $aUriPath[2] : '';

// 게시판 메뉴 (BaseController 에서 읽기 권한 있는 게시판만 공유)
$aBoardMenu   = isset($aBoardMenu) && is_array($aBoardMenu) ? $aBoardMenu : [];
$nCurBoardIdx = isset($nCurBoardIdx) ? intval($nCurBoardIdx) : 0;
$bBoardOpen   = $cMenu == 'board';
?>
<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $cPageTitle != '' ? C::h($cPageTitle).' - ' : '' ?><?= $cCompanyName ?></title>
    <?php if ($cFaviconUrl != '') { ?><link rel="icon" href="<?= C::h($cFaviconUrl) ?>"><?php } ?>

    <link rel="stylesheet" href="/plugins/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="/plugins/adminlte/adminlte.min.css">
    <?php foreach ((isset($aPageCss) && is_array($aPageCss) ? $aPageCss : []) As $cCss) { ?>
    <link rel="stylesheet" href="<?= C::h($cCss) ?>">
    <?php } ?>
    <link rel="stylesheet" href="/css/intranet.css?v=7">
    <!-- 회사 대표색 (관리자 > 회사 설정) -->
    <style>:root { --main-color: <?= $cMainColor ?>; }</style>
</head>
<body class="hold-transition sidebar-mini layout-fixed">
<div class="wrapper">

    <!-- 상단바 -->
    <nav class="main-header navbar navbar-expand navbar-white navbar-light">
        <ul class="navbar-nav">
            <li class="nav-item">
                <a class="nav-link" data-widget="pushmenu" href="#" role="button"><i class="fas fa-bars"></i></a>
            </li>
        </ul>

        <ul class="navbar-nav ml-auto">
            <!-- 크롬 알림 켜기·끄기 (notify.js) -->
            <li class="nav-item">
                <a class="nav-link" href="#" role="button" id="notifyToggle" data-member="<?= intval($member['nIdx']) ?>" title="크롬 알림 켜기">
                    <i class="far fa-bell-slash"></i>
                    <span class="d-none d-md-inline small">알림 켜기</span>
                </a>
            </li>
            <!-- 메신저 안 읽음 배지 (메신저 단계에서 연결) -->
            <li class="nav-item">
                <a class="nav-link" href="/chat" title="메신저">
                    <i class="far fa-comments"></i>
                    <span class="badge badge-danger navbar-badge" id="chatUnreadBadge" style="display:none;"></span>
                </a>
            </li>
            <li class="nav-item dropdown">
                <a class="nav-link" data-toggle="dropdown" href="#">
                    <i class="far fa-user"></i> <?= C::h( $member['cName'] ) ?>
                </a>
                <div class="dropdown-menu dropdown-menu-right">
                    <span class="dropdown-item-text text-muted small">
                        <?= C::h( $member['cDeptName'] ) ?> <?= C::h( $member['cPosition'] ) ?>
                    </span>
                    <div class="dropdown-divider"></div>
                    <a href="/mypage" class="dropdown-item">
                        <i class="fas fa-id-card mr-2"></i> 내 정보
                    </a>
                    <a href="/member/logout?_token=<?= C::h($cCsrfToken) ?>" class="dropdown-item">
                        <i class="fas fa-sign-out-alt mr-2"></i> 로그아웃
                    </a>
                </div>
            </li>
        </ul>
    </nav>

    <!-- 왼쪽 메뉴 -->
    <aside class="main-sidebar sidebar-dark-primary elevation-4">
        <a href="/" class="brand-link">
            <?php if ($cLogoUrl != '') { ?>
                <img src="<?= C::h($cLogoUrl) ?>" alt="<?= $cCompanyName ?>" class="brand-logo">
            <?php } else { ?>
                <span class="brand-text font-weight-bold"><?= $cCompanyName ?></span>
            <?php } ?>
        </a>

        <div class="sidebar">
            <nav class="mt-2">
                <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" role="menu">
                    <li class="nav-item">
                        <a href="/" class="nav-link <?= $cMenu == 'index' ? 'active' : '' ?>">
                            <i class="nav-icon fas fa-tachometer-alt"></i>
                            <p>대시보드</p>
                        </a>
                    </li>

                    <!-- 게시판 (트리) -->
                    <li class="nav-item <?= $bBoardOpen ? 'menu-open' : '' ?>">
                        <a href="#" class="nav-link <?= $bBoardOpen ? 'active' : '' ?>">
                            <i class="nav-icon fas fa-clipboard-list"></i>
                            <p>게시판 <i class="right fas fa-angle-left"></i></p>
                        </a>
                        <ul class="nav nav-treeview">
                            <?php foreach ($aBoardMenu As $aBd) { ?>
                            <li class="nav-item">
                                <a href="/board/list?nBoardIdx=<?= intval($aBd['nIdx']) ?>" class="nav-link <?= $nCurBoardIdx == $aBd['nIdx'] ? 'active' : '' ?>">
                                    <i class="far fa-circle nav-icon" style="font-size:.6rem;"></i>
                                    <p><?= C::h($aBd['cName']) ?></p>
                                </a>
                            </li>
                            <?php } ?>
                            <?php if (COUNT($aBoardMenu) == 0) { ?>
                            <li class="nav-item"><span class="nav-link text-muted"><p>게시판 없음</p></span></li>
                            <?php } ?>
                        </ul>
                    </li>

                    <?php foreach ($aMenuList As $aMenu) { ?>
                    <?php if ($aMenu[0] == 'mail') { ?>
                    <li class="nav-item">
                        <a href="/mail/go" target="_blank" rel="noopener" class="nav-link">
                            <i class="nav-icon fas fa-envelope"></i>
                            <p>메일</p>
                        </a>
                    </li>
                    <?php continue; } ?>
                    <li class="nav-item">
                        <a href="<?= $aMenu[1] ?>" class="nav-link <?= $cMenu == $aMenu[0] ? 'active' : '' ?>">
                            <i class="nav-icon fas <?= $aMenu[2] ?>"></i>
                            <p>
                                <?= $aMenu[3] ?>
                                <?php if ($aMenu[4]) { ?><span class="right badge badge-secondary">준비중</span><?php } ?>
                                <?php if ($aMenu[0] == 'task') { ?><span class="right badge badge-danger" id="taskOpenBadge" style="display:none;"></span><?php } ?>
                            </p>
                        </a>
                    </li>
                    <?php } ?>

                    <?php if ($bAdmin) { ?>
                    <li class="nav-header">관리자</li>
                    <?php foreach ($aAdminMenu As $aMenu) { ?>
                    <li class="nav-item">
                        <a href="<?= $aMenu[1] ?>" class="nav-link <?= $cMenu == 'admin' && strpos($cSubMenu, $aMenu[0]) === 0 ? 'active' : '' ?>">
                            <i class="nav-icon fas <?= $aMenu[2] ?>"></i>
                            <p><?= $aMenu[3] ?></p>
                        </a>
                    </li>
                    <?php } ?>
                    <?php } ?>
                </ul>
            </nav>
        </div>
    </aside>

    <!-- 본문 -->
    <div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid">
                <h1 class="m-0 h4"><?= C::h($cPageTitle) ?></h1>
            </div>
        </div>
        <section class="content">
            <div class="container-fluid">
