<?php
/**
 * 프로젝트 칸반
 * 사용 변수 : $aProject, $bClosed, $bEditable, $aCandidate, $aPriorityName, $aStatusName
 */
use App\func\CommonClass As C;
?>
<div class="tk-wrap">
<?php include __DIR__.'/inc/tabs.php'; ?>
<?php include __DIR__.'/inc/modal.php'; ?>

<div class="d-flex align-items-center flex-wrap mb-3 tk-filter" style="gap:.5rem;">
    <a href="/task/project" class="btn btn-sm btn-light" title="프로젝트 목록"><i class="fas fa-arrow-left"></i></a>
    <h4 class="mb-0 mr-2 font-weight-bold"><?= C::h( $aProject['cName'] ) ?></h4>
    <?php if ($bClosed) { ?><span class="tk-chip">종료됨</span><?php } ?>
    <div class="ml-auto d-flex align-items-center flex-wrap" style="gap:.5rem;">
        <select id="fltAssign" class="form-control form-control-sm">
            <option value="0">담당자 전체</option>
            <?php foreach ($aCandidate As $aMem) { ?>
            <option value="<?= intval( $aMem['nIdx'] ) ?>"><?= C::h( $aMem['cName'] ) ?></option>
            <?php } ?>
        </select>
        <select id="fltPriority" class="form-control form-control-sm">
            <option value="">우선순위 전체</option>
            <?php foreach ($aPriorityName As $cKey => $cName) { ?>
            <option value="<?= C::h( $cKey ) ?>"><?= C::h( $cName ) ?></option>
            <?php } ?>
        </select>
        <?php if ($bEditable) { ?>
        <button type="button" class="btn btn-sm btn-main" id="btnNewTask"><i class="fas fa-plus mr-1"></i>새 업무</button>
        <?php } ?>
    </div>
</div>
<?php if ($bClosed) { ?>
<div class="alert alert-light border py-2 small"><i class="fas fa-info-circle mr-1"></i>종료된 프로젝트입니다. 새 업무 추가와 드래그 이동은 할 수 없습니다.</div>
<?php } ?>

<div class="tk-board <?= $bEditable ? '' : 'kb-readonly' ?>" id="kanban">
    <?php foreach ($aStatusName As $emStatus => $cName) { ?>
    <div class="tk-col tk-col-<?= C::h( $emStatus ) ?>">
        <div class="tk-col-head">
            <span class="tk-st tk-st-<?= C::h( $emStatus ) ?>"></span><?= C::h( $cName ) ?>
            <span class="kb-cnt" data-status="<?= C::h( $emStatus ) ?>">0</span>
        </div>
        <div class="kb-list" data-status="<?= C::h( $emStatus ) ?>"></div>
        <?php if ($emStatus == 'DONE') { ?>
        <div class="text-center pb-2"><button type="button" class="btn btn-sm btn-link text-muted" id="btnMoreDone" style="display:none;">더 보기</button></div>
        <?php } ?>
    </div>
    <?php } ?>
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
        var $c = $('<div class="kb-card">').attr('data-idx', o.nIdx).addClass('kb-pri-' + o.emPriority);
        if (o.bOverdue) { $c.addClass('kb-overdue'); }
        $c.append($('<div class="kb-title">').text(o.cTitle));

        var $meta = $('<div class="kb-meta">');
        // 담당자 : 이름 첫 글자 동그라미 (마우스를 올리면 이름)
        var $av = $('<span class="tk-avatar">').attr('title', o.cAssignName ? o.cAssignName : '미지정')
            .text(o.cAssignName ? o.cAssignName.charAt(0) : '?');
        if (!o.cAssignName) { $av.addClass('is-empty'); }
        $meta.append($av);
        if (o.emPriority !== 'NORMAL') {
            $meta.append($('<span class="tk-chip">').addClass('tk-pri-' + o.emPriority).text(oPriority[o.emPriority] || ''));
        }
        if (o.nFileCnt > 0) { $meta.append($('<span class="small text-muted">').append('<i class="fas fa-paperclip"></i> ').append(document.createTextNode(o.nFileCnt))); }
        if (o.dDue) {
            var $d = $('<span class="tk-due ml-auto">').text(o.dDue.substr(5).replace('-', '/'));
            if (o.bOverdue) { $d.addClass('is-late').prepend('<i class="fas fa-exclamation-circle"></i> '); }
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
