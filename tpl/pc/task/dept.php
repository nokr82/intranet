<?php
/**
 * 부서 현황 (전 직원 읽기 전용 요약)
 * 사용 변수 : $aDeptList, $nDeptIdx, $cDeptName, $aStat, $aProgress(bLink 포함)
 */
use App\func\CommonClass As C;

// 숫자 칸 : 0 이면 흐리게, 지연은 빨간 배경
$fnNum = function ($nVal, $bLate = false) {
    $nVal = intval( $nVal );
    $cCls = $nVal == 0 ? 'is-zero' : ($bLate ? 'is-late' : '');
    return '<span class="tk-num '.$cCls.'">'.$nVal.'</span>';
};
?>
<div class="tk-wrap">
<?php include __DIR__.'/inc/tabs.php'; ?>
<?php include __DIR__.'/inc/modal.php'; ?>

<div class="tk-panel mb-3">
    <div class="tk-panel-head">
        <h5 class="mb-0 mr-auto font-weight-bold"><i class="fas fa-users text-main mr-1"></i> <?= C::h( $cDeptName ) ?> 현황</h5>
        <form method="get" action="/task/dept" class="form-inline">
            <label class="mr-2 mb-0 small text-muted" for="selDept">부서</label>
            <select class="form-control form-control-sm" id="selDept" name="nDeptIdx">
                <?php foreach ($aDeptList As $aDept) { ?>
                <option value="<?= intval( $aDept['nIdx'] ) ?>" <?= intval( $aDept['nIdx'] ) == $nDeptIdx ? 'selected' : '' ?>><?= C::h( $aDept['cName'] ) ?></option>
                <?php } ?>
            </select>
        </form>
    </div>

    <?php if (COUNT( $aStat ) == 0) { ?>
    <div class="tk-empty"><i class="far fa-user"></i>표시할 직원이 없습니다.</div>
    <?php } else { ?>
    <div class="table-responsive">
        <table class="table tk-table table-hover text-center">
            <thead>
                <tr>
                    <th class="text-left">이름</th>
                    <th>할 일</th>
                    <th>진행 중</th>
                    <th>보류</th>
                    <th>지연</th>
                    <th>이번 주 완료</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($aStat As $aRow) { ?>
                <tr>
                    <td class="text-left">
                        <a href="#" class="tk-member member-link" data-idx="<?= intval( $aRow['nIdx'] ) ?>">
                            <span class="tk-avatar"><?= C::h( mb_substr( $aRow['cName'], 0, 1 ) ) ?></span>
                            <span><?= C::h( $aRow['cName'] ) ?>
                            <?php if ($aRow['cPosition'] != '') { ?><span class="small text-muted font-weight-normal ml-1"><?= C::h( $aRow['cPosition'] ) ?></span><?php } ?>
                            </span>
                        </a>
                    </td>
                    <td><?= $fnNum( $aRow['nTodo'] ) ?></td>
                    <td><?= $fnNum( $aRow['nDoing'] ) ?></td>
                    <td><?= $fnNum( $aRow['nHold'] ) ?></td>
                    <td><?= $fnNum( $aRow['nOverdue'], true ) ?></td>
                    <td><?= $fnNum( $aRow['nWeekDone'] ) ?></td>
                </tr>
                <?php } ?>
            </tbody>
        </table>
    </div>
    <?php } ?>
</div>

<!-- 이름 클릭 : 그 사람의 업무 목록 -->
<div id="memberBox" class="tk-panel mb-3" style="display:none;">
    <div class="tk-panel-head">
        <h6 class="mb-0 font-weight-bold"><span id="memberName"></span> 님의 업무</h6>
        <span class="small text-muted">미완료 + 최근 30일 완료</span>
    </div>
    <ul class="tk-list" id="memberList"></ul>
    <div class="tk-empty" id="memberEmpty" style="display:none;">표시할 업무가 없습니다.</div>
</div>

<div class="tk-panel">
    <div class="tk-panel-head">
        <h6 class="mb-0 font-weight-bold"><i class="fas fa-columns text-main mr-1"></i> 프로젝트 진행률</h6>
    </div>
    <?php if (COUNT( $aProgress ) == 0) { ?>
    <div class="tk-empty">진행 중인 프로젝트가 없습니다.</div>
    <?php } else { ?>
    <ul class="tk-list">
        <?php foreach ($aProgress As $aProject) {
            $nTotal = intval( $aProject['nTotal'] );
            $nDone  = intval( $aProject['nDone'] );
            $nPct   = $nTotal > 0 ? (int)floor( $nDone * 100 / $nTotal ) : 0;
            ?>
        <li class="tk-row">
            <div style="flex:0 0 35%; min-width:0;" class="text-truncate">
                <?php if (!empty( $aProject['bLink'] )) { ?>
                <a href="/task/board?nProjectIdx=<?= intval( $aProject['nIdx'] ) ?>" class="font-weight-bold"><?= C::h( $aProject['cName'] ) ?></a>
                <?php } else { ?>
                <span class="font-weight-bold"><?= C::h( $aProject['cName'] ) ?></span>
                <?php } ?>
                <?php if ($aProject['emScope'] == 'COMPANY') { ?><span class="tk-chip tk-scope-COMPANY ml-1">전사</span><?php } ?>
            </div>
            <div style="flex:1;">
                <div class="tk-progress<?= $nPct >= 100 ? ' is-full' : '' ?>"><div style="width:<?= $nPct ?>%"></div></div>
            </div>
            <div class="small text-muted text-right" style="flex:0 0 90px;"><b class="text-dark"><?= $nPct ?>%</b> (<?= $nDone ?>/<?= $nTotal ?>)</div>
        </li>
        <?php } ?>
    </ul>
    <?php } ?>
</div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    $('#selDept').on('change', function () { $(this).closest('form').trigger('submit'); });

    // 이름 클릭 : 그 사람의 요약 업무 (제목은 상세 권한 있을 때만 링크)
    $('.member-link').on('click', function (e) {
        e.preventDefault();
        $.get('/task/memberTasks', { nMemberIdx: $(this).data('idx') }, null, 'json').done(function (oRes) {
            if (!oRes.result) { alert(oRes.msg); return; }
            var $ul = $('#memberList').empty();
            $('#memberName').text(oRes.cName);

            $.each(oRes.aTask, function (i, oTask) {
                var $li    = $('<li class="tk-row"></li>');
                var $title = oTask.bLink
                    ? $('<a href="#" class="task-title"></a>').attr('data-idx', oTask.nIdx).text(oTask.cTitle)
                    : $('<span class="task-title" style="cursor:default;"></span>').text(oTask.cTitle);
                var $due;

                if (oTask.emStatus === 'DONE') {
                    $li.addClass('is-done');
                    $due = $('<span class="tk-due"></span>').text((oTask.dtDone ? oTask.dtDone.substr(5, 5).replace('-', '/') : '') + ' 완료');
                } else if (oTask.bOverdue) {
                    $li.addClass('is-late');
                    $due = $('<span class="tk-due is-late"></span>').text(oTask.dDue.substr(5, 5).replace('-', '/') + ' 지연');
                } else {
                    $due = $('<span class="tk-due"></span>').text(oTask.dDue ? oTask.dDue.substr(5, 5).replace('-', '/') : '-');
                }

                $li.append($title)
                   .append($('<span class="tk-chip tk-chip-project d-none d-md-inline-flex"></span>').text(oTask.cProjectName))
                   .append($('<span class="tk-st"></span>').addClass('tk-st-' + oTask.emStatus).text(oTask.cStatusName))
                   .append($due);
                $ul.append($li);
            });

            $('#memberEmpty').toggle(oRes.aTask.length === 0);
            $('#memberBox').show();
            $('html, body').animate({ scrollTop: $('#memberBox').offset().top - 70 }, 200);
        }).fail(function () { alert('불러오는 중 오류가 발생했습니다.'); });
    });

    // 업무 제목 클릭 : 상세 모달 (링크가 있는 것만 = 볼 권한 있음)
    $(document).on('click', 'a.task-title', function (e) { e.preventDefault(); TaskModal.open($(this).data('idx')); });
    // 저장·삭제 후 같은 부서 화면으로 새로고침 (nOpen 은 떼고)
    $(document).on('task:changed', function () { location.href = '/task/dept?nDeptIdx=<?= intval( $nDeptIdx ) ?>'; });
});
</script>
