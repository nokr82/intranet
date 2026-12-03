<?php
/**
 * 대시보드 (각 기능 단계에서 실제 데이터로 채움)
 */
use App\func\CommonClass As C;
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
    <div class="col-lg-4">
        <div class="card card-outline card-main">
            <div class="card-header"><h3 class="card-title"><i class="fas fa-bullhorn mr-1"></i> 최근 공지</h3></div>
            <div class="card-body text-muted small">게시판 단계에서 연결됩니다.</div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card card-outline card-main">
            <div class="card-header"><h3 class="card-title"><i class="far fa-calendar-alt mr-1"></i> 오늘 일정</h3></div>
            <div class="card-body text-muted small">캘린더 단계에서 연결됩니다.</div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card card-outline card-main">
            <div class="card-header"><h3 class="card-title"><i class="far fa-comments mr-1"></i> 안 읽은 메시지</h3></div>
            <div class="card-body text-muted small">메신저 단계에서 연결됩니다.</div>
        </div>
    </div>
</div>
