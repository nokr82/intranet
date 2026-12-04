<?php
/**
 * 내 할 일
 * 사용 변수 : $aOpen(지연 먼저), $aHold, $aDone, $dToday, $aPriorityName
 */
use App\func\CommonClass As C;

// 업무 한 줄 (bDone : 완료 목록이면 체크됨·취소선)
$fnRow = function ( Array $aTask, bool $bDone = false ) use ( $aPriorityName ) {
    $cProject = $aTask['cProjectName'] != '' ? $aTask['cProjectName'] : '개인';
    $cDue     = $aTask['dDue'] ? date( 'm/d', strtotime( $aTask['dDue'] ) ) : '-';
    ?>
    <li class="list-group-item d-flex align-items-center task-row" data-idx="<?= intval( $aTask['nIdx'] ) ?>">
        <div class="custom-control custom-checkbox mr-2">
            <input type="checkbox" class="custom-control-input task-check" id="chk_<?= intval( $aTask['nIdx'] ) ?>"
                   <?= $bDone ? 'checked' : '' ?> <?= $bDone || !$aTask['bMove'] ? 'disabled' : '' ?>>
            <label class="custom-control-label" for="chk_<?= intval( $aTask['nIdx'] ) ?>"></label>
        </div>
        <span class="task-title mr-auto <?= $bDone ? 'text-muted' : '' ?>" data-idx="<?= intval( $aTask['nIdx'] ) ?>" style="cursor:pointer;<?= $bDone ? 'text-decoration:line-through;' : '' ?>">
            <?= C::h( $aTask['cTitle'] ) ?>
        </span>
        <span class="text-muted small mr-3"><?= C::h( $cProject ) ?></span>
        <span class="badge badge-light mr-3"><?= C::h( $aPriorityName[ $aTask['emPriority'] ] ?? '' ) ?></span>
        <?php if ($bDone) { ?>
            <span class="small text-muted"><?= $aTask['dtDone'] ? date( 'm/d', strtotime( $aTask['dtDone'] ) ) : '' ?> 완료</span>
        <?php } else if (!empty( $aTask['bOverdue'] )) { ?>
            <span class="small text-danger font-weight-bold"><?= $cDue ?> <i class="fas fa-exclamation-triangle"></i></span>
        <?php } else { ?>
            <span class="small text-muted"><?= $cDue ?></span>
        <?php } ?>
    </li>
    <?php
};
?>
<?php include __DIR__.'/inc/tabs.php'; ?>
<?php include __DIR__.'/inc/modal.php'; ?>

<div class="card card-outline card-main">
    <div class="card-body">
        <!-- 빠른 입력 -->
        <form id="quickForm" class="mb-3" autocomplete="off">
            <div class="input-group">
                <div class="input-group-prepend"><span class="input-group-text"><i class="fas fa-plus"></i></span></div>
                <input type="text" class="form-control" id="quickTitle" maxlength="200" placeholder="할 일을 입력하고 Enter">
                <div class="input-group-append">
                    <button type="button" class="btn btn-outline-primary" id="btnNewTask">새 업무</button>
                </div>
            </div>
        </form>

        <ul class="list-group mb-3" id="openList">
            <?php foreach ($aOpen As $aTask) { $fnRow( $aTask ); } ?>
        </ul>
        <?php if (COUNT( $aOpen ) == 0) { ?>
        <p class="text-muted text-center my-4" id="emptyMsg">진행할 업무가 없습니다.</p>
        <?php } ?>

        <?php if (COUNT( $aHold ) > 0) { ?>
        <div class="mb-3">
            <a href="#holdBox" data-toggle="collapse" class="text-secondary font-weight-bold">
                <i class="fas fa-pause-circle mr-1"></i>보류 (<?= COUNT( $aHold ) ?>)
            </a>
            <div class="collapse show mt-2" id="holdBox">
                <ul class="list-group">
                    <?php foreach ($aHold As $aTask) { $fnRow( $aTask ); } ?>
                </ul>
            </div>
        </div>
        <?php } ?>

        <div class="text-right">
            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnToggleDone">완료한 업무 보기</button>
        </div>
        <div id="doneBox" style="display:none;" class="mt-2">
            <div class="small text-muted mb-1">최근 30일 완료 (<?= COUNT( $aDone ) ?>)</div>
            <ul class="list-group">
                <?php foreach ($aDone As $aTask) { $fnRow( $aTask, true ); } ?>
            </ul>
            <?php if (COUNT( $aDone ) == 0) { ?><p class="text-muted text-center my-3">최근 30일 완료한 업무가 없습니다.</p><?php } ?>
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

    $('#btnToggleDone').on('click', function () {
        var $box = $('#doneBox').toggle();
        $(this).text($box.is(':visible') ? '완료한 업무 숨기기' : '완료한 업무 보기');
    });

    // 업무 제목 클릭 : 상세 모달
    $(document).on('click', '.task-title', function () { TaskModal.open($(this).data('idx')); });
    $('#btnNewTask').on('click', function () { TaskModal.openNew(0); });
    // 저장·삭제 후 새로고침 (nOpen 은 떼고)
    $(document).on('task:changed', function () { location.href = '/task'; });
});
</script>
