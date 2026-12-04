<?php
/**
 * 프로젝트 칸반
 * 사용 변수 : $aProject, $bClosed, $bEditable, $aCandidate, $aPriorityName, $aStatusName
 */
use App\func\CommonClass As C;
?>
<?php include __DIR__.'/inc/tabs.php'; ?>
<?php include __DIR__.'/inc/modal.php'; ?>

<style>
.kb-col { background:#f4f6f9; border-radius:.25rem; min-height:200px; }
.kb-col-head { font-weight:600; padding:.5rem .75rem; }
.kb-list { min-height:120px; padding:0 .5rem .5rem; }
.kb-card { background:#fff; border:1px solid #dee2e6; border-left:3px solid #adb5bd; border-radius:.25rem; padding:.5rem .6rem; margin-bottom:.5rem; cursor:pointer; }
.kb-card.kb-overdue { border-left-color:#dc3545; }
.kb-card.sortable-ghost { opacity:.4; }
.kb-readonly .kb-card { cursor:pointer; }
.kb-title { word-break:break-all; }
</style>

<div class="card card-outline card-main">
    <div class="card-body">
        <div class="d-flex align-items-center flex-wrap mb-3">
            <a href="/task/project" class="btn btn-sm btn-outline-secondary mr-2"><i class="fas fa-arrow-left"></i></a>
            <h5 class="mb-0 mr-3"><?= C::h( $aProject['cName'] ) ?>
                <?php if ($bClosed) { ?><span class="badge badge-secondary ml-1">종료됨</span><?php } ?>
            </h5>
            <select id="fltAssign" class="form-control form-control-sm mr-2" style="width:auto;">
                <option value="0">담당자 전체</option>
                <?php foreach ($aCandidate As $aMem) { ?>
                <option value="<?= intval( $aMem['nIdx'] ) ?>"><?= C::h( $aMem['cName'] ) ?></option>
                <?php } ?>
            </select>
            <select id="fltPriority" class="form-control form-control-sm mr-2" style="width:auto;">
                <option value="">우선순위 전체</option>
                <?php foreach ($aPriorityName As $cKey => $cName) { ?>
                <option value="<?= C::h( $cKey ) ?>"><?= C::h( $cName ) ?></option>
                <?php } ?>
            </select>
            <?php if ($bEditable) { ?>
            <button type="button" class="btn btn-sm btn-primary ml-auto" id="btnNewTask">새 업무</button>
            <?php } ?>
        </div>
        <?php if ($bClosed) { ?>
        <div class="alert alert-secondary py-2">종료된 프로젝트입니다. 새 업무 추가와 드래그 이동은 할 수 없습니다.</div>
        <?php } ?>

        <div class="row <?= $bEditable ? '' : 'kb-readonly' ?>" id="kanban">
            <?php foreach ($aStatusName As $emStatus => $cName) { ?>
            <div class="col-md-3 mb-3">
                <div class="kb-col">
                    <div class="kb-col-head"><?= C::h( $cName ) ?> <span class="badge badge-light kb-cnt" data-status="<?= C::h( $emStatus ) ?>">0</span></div>
                    <div class="kb-list" data-status="<?= C::h( $emStatus ) ?>"></div>
                    <?php if ($emStatus == 'DONE') { ?>
                    <div class="text-center pb-2"><button type="button" class="btn btn-sm btn-outline-secondary" id="btnMoreDone" style="display:none;">더 보기</button></div>
                    <?php } ?>
                </div>
            </div>
            <?php } ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var nProjectIdx = <?= intval( $aProject['nIdx'] ) ?>;
    var bEditable   = <?= $bEditable ? 'true' : 'false' ?>;
    var oPriority   = <?= json_encode( $aPriorityName, JSON_UNESCAPED_UNICODE ) ?>;
    var nDoneLimit  = 50;
    var aSortable   = [];

    // 카드 한 장 (사용자 글자는 .text() 로만)
    function makeCard(o) {
        var $c = $('<div class="kb-card">').attr('data-idx', o.nIdx);
        if (o.bOverdue) { $c.addClass('kb-overdue'); }
        var $t = $('<div class="kb-title font-weight-bold">').text(o.cTitle);
        if (o.nFileCnt > 0) { $t.append(' ').append('<i class="fas fa-paperclip text-muted small"></i>'); }
        $c.append($t);

        var $meta = $('<div class="small text-muted mt-1 d-flex align-items-center">');
        $meta.append($('<span class="mr-2">').text(o.cAssignName ? o.cAssignName : '미지정'));
        $meta.append($('<span class="badge badge-light mr-2">').text(oPriority[o.emPriority] || ''));
        if (o.dDue) {
            var $d = $('<span class="ml-auto">').text(o.dDue.substr(5).replace('-', '/'));
            if (o.bOverdue) { $d.addClass('text-danger font-weight-bold').append(' ').append('<i class="fas fa-exclamation-triangle"></i>'); }
            $meta.append($d);
        }
        $c.append($meta);
        return $c;
    }

    function load() {
        $.get('/task/boardData', {
            nProjectIdx: nProjectIdx,
            nAssignIdx: $('#fltAssign').val(),
            emPriority: $('#fltPriority').val(),
            nDoneLimit: nDoneLimit
        }, null, 'json').done(function (oRes) {
            if (!oRes.result) { alert(oRes.msg); return; }
            $.each(['TODO', 'DOING', 'HOLD', 'DONE'], function (i, cSt) {
                var $list = $('.kb-list[data-status=' + cSt + ']').empty();
                $.each(oRes.aBoard[cSt], function (j, o) { $list.append(makeCard(o)); });
                $('.kb-cnt[data-status=' + cSt + ']').text(cSt == 'DONE' ? oRes.nDoneTotal : oRes.aBoard[cSt].length);
            });
            $('#btnMoreDone').toggle(oRes.aBoard.DONE.length < oRes.nDoneTotal);
            // 드래그 가능 여부는 서버 판정(종료·권한)을 따름
            $.each(aSortable, function (i, o) { o.option('disabled', !(bEditable && oRes.bMove)); });
        }).fail(function () { alert('불러오는 중 오류가 발생했습니다.'); });
    }

    function onDrop(evt) {
        if (evt.from === evt.to && evt.oldIndex === evt.newIndex) { return; }
        var $to = $(evt.to);
        var cStatus = $to.data('status');
        // 필터로 일부 카드만 보일 때는 숨은 카드와 순서가 엇갈리므로 칸 이동(상태 변경)만 하고 순서는 보내지 않음
        var bFilter = $('#fltAssign').val() != '0' || $('#fltPriority').val() !== '';
        if (bFilter && evt.from === evt.to) { load(); return; }
        var aOrder = bFilter ? [] : $to.children('.kb-card').map(function () { return $(this).data('idx'); }).get();

        $.post('/task/moveProc', { nIdx: $(evt.item).data('idx'), emStatus: cStatus, aOrder: aOrder }, null, 'json').done(function (oRes) {
            if (!oRes.result) { alert(oRes.msg); }
            load();     // 성공이면 서버 기준으로 다시 그림, 실패면 원래대로 되돌림
            if (oRes.result && window.refreshTaskBadge) { window.refreshTaskBadge(); }
        }).fail(function () {
            alert('저장 중 오류가 발생했습니다.');
            load();
        });
    }

    $('.kb-list').each(function () {
        aSortable.push(Sortable.create(this, {
            group: 'kanban',
            animation: 150,
            ghostClass: 'sortable-ghost',
            disabled: !bEditable,
            onEnd: onDrop
        }));
    });

    $('#fltAssign, #fltPriority').on('change', function () { nDoneLimit = 50; load(); });
    $('#btnMoreDone').on('click', function () { nDoneLimit += 50; load(); });
    $('#btnNewTask').on('click', function () { TaskModal.openNew(nProjectIdx); });
    $('#kanban').on('click', '.kb-card', function () { TaskModal.open($(this).data('idx')); });
    $(document).on('task:changed', function () { load(); });

    load();
});
</script>
