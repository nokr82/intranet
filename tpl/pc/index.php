<?php
/**
 * 대시보드
 * 사용 변수 : $aRecentNotice, $aRecentPost, $aTodayEvent, $aScopeColor, $aUnreadRoom
 */
use App\func\CommonClass As C;

// 최근 글 목록 출력 도우미
$fnPostList = function ($aRows, $cEmpty) {
    if (COUNT($aRows) == 0) {
        return '<div class="card-body text-muted small">'.$cEmpty.'</div>';
    }
    $cHtml = '<ul class="list-group list-group-flush small">';
    foreach ($aRows As $aRow) {
        $cHtml .= '<li class="list-group-item d-flex px-3 py-2">'
                . '<a href="/board/view?nIdx='.intval($aRow['nIdx']).'" class="text-dark text-truncate mr-2">'
                . '<span class="text-muted">['.C::h($aRow['cBoardName']).']</span> '.C::h($aRow['cTitle'])
                . (intval($aRow['nCommentCnt']) > 0 ? ' <span class="text-main">['.intval($aRow['nCommentCnt']).']</span>' : '')
                . '</a>'
                . '<span class="ml-auto text-muted text-nowrap">'.C::h(substr($aRow['dtDate'], 5, 5)).'</span>'
                . '</li>';
    }
    return $cHtml.'</ul>';
};
?>
<div class="row">
    <div class="col-12">
        <div class="callout callout-info">
            <h5><?= C::h($member['cName']) ?>님, 안녕하세요.</h5>
            <p class="mb-0 text-muted small">마지막 로그인 : <?= C::h($member['dtLastLogin']) ?></p>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-lg-6">
        <div class="card card-outline card-main">
            <div class="card-header"><h3 class="card-title"><i class="fas fa-bullhorn mr-1"></i> 최근 공지</h3></div>
            <?= $fnPostList( $aRecentNotice, '공지가 없습니다.' ) ?>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card card-outline card-main">
            <div class="card-header"><h3 class="card-title"><i class="fas fa-clipboard-list mr-1"></i> 최근 글</h3></div>
            <?= $fnPostList( $aRecentPost, '글이 없습니다.' ) ?>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-lg-6">
        <div class="card card-outline card-main">
            <div class="card-header">
                <h3 class="card-title"><i class="far fa-calendar-alt mr-1"></i> 오늘 일정</h3>
                <div class="card-tools"><a href="/calendar" class="small">캘린더</a></div>
            </div>
            <?php if (COUNT($aTodayEvent) == 0) { ?>
                <div class="card-body text-muted small">오늘 일정이 없습니다.</div>
            <?php } else { ?>
            <ul class="list-group list-group-flush small">
                <?php foreach ($aTodayEvent As $aEv) {
                    $cColor = $aEv['cColor'] != '' ? $aEv['cColor'] : $aScopeColor[ $aEv['emScope'] ];
                    // 종일이거나 여러 날 걸친 일정은 '종일', 오늘 안에 있는 일정은 시간 표시
                    $cTime  = ($aEv['emAllDay'] == 'Y' || substr($aEv['dtStart'], 0, 10) != date('Y-m-d')) ? '종일' : substr($aEv['dtStart'], 11, 5);
                ?>
                <li class="list-group-item px-3 py-2 d-flex align-items-center">
                    <span class="scope-dot" style="background:<?= C::h($cColor) ?>;"></span>
                    <span class="text-muted mr-2 text-nowrap" style="width:36px;"><?= $cTime ?></span>
                    <span class="text-truncate"><?= C::h($aEv['cTitle']) ?></span>
                </li>
                <?php } ?>
            </ul>
            <?php } ?>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card card-outline card-main">
            <div class="card-header">
                <h3 class="card-title"><i class="far fa-comments mr-1"></i> 안 읽은 메시지</h3>
                <div class="card-tools"><a href="/chat" class="small">메신저</a></div>
            </div>
            <?php if (COUNT($aUnreadRoom) == 0) { ?>
                <div class="card-body text-muted small">안 읽은 메시지가 없습니다.</div>
            <?php } else { ?>
            <ul class="list-group list-group-flush small">
                <?php foreach ($aUnreadRoom As $aRoom) { ?>
                <li class="list-group-item px-3 py-2 d-flex align-items-center">
                    <a href="/chat?nRoomIdx=<?= intval($aRoom['nIdx']) ?>" class="text-dark text-truncate mr-2">
                        <b><?= C::h($aRoom['cName'] != '' ? $aRoom['cName'] : '그룹 대화') ?></b>
                    </a>
                    <span class="badge badge-danger ml-auto"><?= intval($aRoom['nUnread']) > 99 ? '99+' : intval($aRoom['nUnread']) ?></span>
                </li>
                <?php } ?>
            </ul>
            <?php } ?>
        </div>
    </div>
</div>
