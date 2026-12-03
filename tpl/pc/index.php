<?php
/**
 * 대시보드
 * 사용 변수 : $aRecentNotice, $aRecentPost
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
            <div class="card-header"><h3 class="card-title"><i class="far fa-calendar-alt mr-1"></i> 오늘 일정</h3></div>
            <div class="card-body text-muted small">캘린더 단계에서 연결됩니다.</div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card card-outline card-main">
            <div class="card-header"><h3 class="card-title"><i class="far fa-comments mr-1"></i> 안 읽은 메시지</h3></div>
            <div class="card-body text-muted small">메신저 단계에서 연결됩니다.</div>
        </div>
    </div>
</div>
