<?php
/**
 * 내 할 일
 * 사용 변수 : $aOpen(지연 먼저), $aHold, $aDone, $dToday, $aPriorityName
 */
use App\func\CommonClass As C;

// 업무 한 줄 (bDone : 완료 목록이면 체크됨·취소선)
$fnRow = function ( Array $aTask, bool $bDone = false ) use ( $aPriorityName ) {
    $cProject = $aTask['cProjectName'] != '' ? $aTask['cProjectName'] : '개인';
    $cDue     = $aTask['dDue'] ? date( 'm/d', strtotime( $aTask['dDue'] ) ) : '';
    $bLate    = !$bDone && !empty( $aTask['bOverdue'] );
    $nIdx     = intval( $aTask['nIdx'] );
    ?>
    <li class="tk-row task-row <?= $bDone ? 'is-done' : '' ?> <?= $bLate ? 'is-late' : '' ?>" data-idx="<?= $nIdx ?>">
        <div class="custom-control custom-checkbox">
            <input type="checkbox" class="custom-control-input task-check" id="chk_<?= $nIdx ?>"
                   <?= $bDone ? 'checked' : '' ?> <?= $bDone || !$aTask['bMove'] ? 'disabled' : '' ?>>
            <label class="custom-control-label" for="chk_<?= $nIdx ?>"></label>
        </div>
        <span class="task-title" data-idx="<?= $nIdx ?>" title="<?= C::h( $aTask['cTitle'] ) ?>"><?= C::h( $aTask['cTitle'] ) ?></span>
        <span class="tk-chip tk-chip-project d-none d-md-inline-flex" title="<?= C::h( $cProject ) ?>">
            <i class="fas <?= $aTask['cProjectName'] != '' ? 'fa-folder' : 'fa-user' ?>"></i><?= C::h( $cProject ) ?>
        </span>
        <?php if (!$bDone) { ?>
        <span class="tk-chip tk-pri-<?= C::h( $aTask['emPriority'] ) ?>"><?= C::h( $aPriorityName[ $aTask['emPriority'] ] ?? '' ) ?></span>
        <?php } ?>
        <?php if ($bDone) { ?>
            <span class="tk-due"><?= $aTask['dtDone'] ? date( 'm/d', strtotime( $aTask['dtDone'] ) ) : '' ?> 완료</span>
        <?php } else if ($bLate) { ?>
            <span class="tk-due is-late"><i class="fas fa-exclamation-circle"></i> <?= $cDue ?></span>
        <?php } else { ?>
            <span class="tk-due"><?= $cDue != '' ? '<i class="far fa-calendar"></i> '.$cDue : '' ?></span>
        <?php } ?>
    </li>
    <?php
};
?>
<?php
// 요약 숫자
$nLateCnt = 0;
foreach ($aOpen As $aTask) {
    if (!empty( $aTask['bOverdue'] )) { $nLateCnt++; }
}
?>
<div class="tk-wrap">
<?php include __DIR__.'/inc/tabs.php'; ?>
<?php include __DIR__.'/inc/modal.php'; ?>

<div class="tk-stats">
    <div class="tk-stat"><div class="tk-stat-num"><?= COUNT( $aOpen ) ?></div><div class="tk-stat-label">진행할 업무</div></div>
    <div class="tk-stat <?= $nLateCnt > 0 ? 'is-late' : '' ?>"><div class="tk-stat-num"><?= $nLateCnt ?></div><div class="tk-stat-label">마감 지남</div></div>
    <div class="tk-stat"><div class="tk-stat-num"><?= COUNT( $aHold ) ?></div><div class="tk-stat-label">보류</div></div>
    <div class="tk-stat"><div class="tk-stat-num"><?= COUNT( $aDone ) ?></div><div class="tk-stat-label">최근 30일 완료</div></div>
</div>

<div class="tk-panel">
    <!-- 빠른 입력 -->
    <form id="quickForm" class="tk-quick" autocomplete="off">
        <input type="text" class="form-control" id="quickTitle" maxlength="200" placeholder="+ 할 일을 입력하고 Enter (나만 보는 개인 할 일)">
        <button type="button" class="btn btn-main" id="btnNewTask"><i class="fas fa-pen mr-1"></i>자세히 등록</button>
    </form>

    <ul class="tk-list" id="openList">
        <?php foreach ($aOpen As $aTask) { $fnRow( $aTask ); } ?>
    </ul>
    <?php if (COUNT( $aOpen ) == 0) { ?>
    <div class="tk-empty" id="emptyMsg"><i class="far fa-smile"></i>진행할 업무가 없습니다.</div>
    <?php } ?>

    <?php if (COUNT( $aHold ) > 0) { ?>
    <a href="#holdBox" data-toggle="collapse" class="tk-fold">
        <i class="fas fa-pause-circle" style="color:#f08c00;"></i>보류 <span class="tk-chip"><?= COUNT( $aHold ) ?></span>
        <i class="fas fa-chevron-down ml-auto small"></i>
    </a>
    <div class="collapse show" id="holdBox">
        <ul class="tk-list">
            <?php foreach ($aHold As $aTask) { $fnRow( $aTask ); } ?>
        </ul>
    </div>
    <?php } ?>

    <a href="#" class="tk-fold" id="btnToggleDone">
        <i class="fas fa-check-circle" style="color:#2f9e44;"></i><span class="tk-done-label">완료한 업무 보기</span> <span class="tk-chip"><?= COUNT( $aDone ) ?></span>
        <i class="fas fa-chevron-down ml-auto small"></i>
    </a>
    <div id="doneBox" style="display:none;">
        <ul class="tk-list">
            <?php foreach ($aDone As $aTask) { $fnRow( $aTask, true ); } ?>
        </ul>
        <?php if (COUNT( $aDone ) == 0) { ?><div class="tk-empty">최근 30일 완료한 업무가 없습니다.</div><?php } ?>
    </div>
</div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // 빠른 입력 : Enter → 개인 할 일 생성 후 새로고침
    $('#quickForm').on('submit', function (e) {
        e.preventDefault();
        var cTitle = $.trim($('#quickTitle').val());
        if (cTitle === '') { return; }
        $('#quickTitle').prop('disabled', true);
        $.post('/task/quickAddProc', { cTitle: cTitle }, null, 'json').done(function (oRes) {
            if (oRes.result) { location.reload(); }
            else { alert(oRes.msg); $('#quickTitle').prop('disabled', false).trigger('focus'); }
        }).fail(function () {
            alert('저장 중 오류가 발생했습니다.');
            $('#quickTitle').prop('disabled', false);
        });
    });

    // 체크 → 완료 처리
    $('#openList, #holdBox').on('change', '.task-check', function () {
        var $chk = $(this), $row = $chk.closest('.task-row');
        $chk.prop('disabled', true);
        $.post('/task/statusProc', { nIdx: $row.data('idx'), emStatus: 'DONE' }, null, 'json').done(function (oRes) {
            if (oRes.result) {
                $row.fadeOut(150, function () { $row.remove(); });
                if (window.refreshTaskBadge) { window.refreshTaskBadge(); }
            } else {
                alert(oRes.msg);
                $chk.prop('checked', false).prop('disabled', false);
            }
        }).fail(function () {
            alert('저장 중 오류가 발생했습니다.');
            $chk.prop('checked', false).prop('disabled', false);
        });
    });

    $('#btnToggleDone').on('click', function (e) {
        e.preventDefault();
        var $box = $('#doneBox').toggle();
        $(this).find('.tk-done-label').text($box.is(':visible') ? '완료한 업무 숨기기' : '완료한 업무 보기');
    });

    // 업무 제목 클릭 : 상세 모달
    $(document).on('click', '.task-title', function () { TaskModal.open($(this).data('idx')); });
    $('#btnNewTask').on('click', function () { TaskModal.openNew(0); });
    // 저장·삭제 후 새로고침 (nOpen 은 떼고)
    $(document).on('task:changed', function () { location.href = '/task'; });
});
</script>
