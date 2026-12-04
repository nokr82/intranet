<?php
/**
 * 부서 현황 (전 직원 읽기 전용 요약)
 * 사용 변수 : $aDeptList, $nDeptIdx, $cDeptName, $aStat, $aProgress(bLink 포함)
 */
use App\func\CommonClass As C;
?>
<?php include __DIR__.'/inc/tabs.php'; ?>
<?php include __DIR__.'/inc/modal.php'; ?>

<div class="card card-outline card-main">
    <div class="card-header d-flex align-items-center">
        <h3 class="card-title mr-auto font-weight-bold"><?= C::h( $cDeptName ) ?> 현황</h3>
        <form method="get" action="/task/dept" class="form-inline">
            <label class="mr-2 mb-0" for="selDept">부서</label>
            <select class="form-control form-control-sm" id="selDept" name="nDeptIdx">
                <?php foreach ($aDeptList As $aDept) { ?>
                <option value="<?= intval( $aDept['nIdx'] ) ?>" <?= intval( $aDept['nIdx'] ) == $nDeptIdx ? 'selected' : '' ?>><?= C::h( $aDept['cName'] ) ?></option>
                <?php } ?>
            </select>
        </form>
    </div>
    <div class="card-body">
        <?php if (COUNT( $aStat ) == 0) { ?>
        <p class="text-muted text-center my-4">표시할 직원이 없습니다.</p>
        <?php } else { ?>
        <table class="table table-sm table-hover text-center">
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
                        <a href="#" class="member-link" data-idx="<?= intval( $aRow['nIdx'] ) ?>"><?= C::h( $aRow['cName'] ) ?></a>
                        <?php if ($aRow['cPosition'] != '') { ?><span class="small text-muted"><?= C::h( $aRow['cPosition'] ) ?></span><?php } ?>
                    </td>
                    <td><?= intval( $aRow['nTodo'] ) ?></td>
                    <td><?= intval( $aRow['nDoing'] ) ?></td>
                    <td><?= intval( $aRow['nHold'] ) ?></td>
                    <td>
                        <?php if (intval( $aRow['nOverdue'] ) > 0) { ?>
                        <span class="text-danger font-weight-bold"><?= intval( $aRow['nOverdue'] ) ?> <i class="fas fa-exclamation-triangle"></i></span>
                        <?php } else { ?>0<?php } ?>
                    </td>
                    <td><?= intval( $aRow['nWeekDone'] ) ?></td>
                </tr>
                <?php } ?>
            </tbody>
        </table>
        <?php } ?>

        <!-- 이름 클릭 : 그 사람의 업무 목록 -->
        <div id="memberBox" class="mt-3" style="display:none;">
            <h6 class="font-weight-bold"><span id="memberName"></span> 님의 업무 <span class="small text-muted">(미완료 + 최근 30일 완료)</span></h6>
            <ul class="list-group" id="memberList"></ul>
            <p class="text-muted text-center my-3" id="memberEmpty" style="display:none;">표시할 업무가 없습니다.</p>
        </div>

        <hr>
        <h6 class="font-weight-bold mb-3">프로젝트 진행률</h6>
        <?php if (COUNT( $aProgress ) == 0) { ?>
        <p class="text-muted text-center my-3">진행 중인 프로젝트가 없습니다.</p>
        <?php } ?>
        <?php foreach ($aProgress As $aProject) {
            $nTotal = intval( $aProject['nTotal'] );
            $nDone  = intval( $aProject['nDone'] );
            $nPct   = $nTotal > 0 ? (int)floor( $nDone * 100 / $nTotal ) : 0;
            ?>
        <div class="row align-items-center mb-2">
            <div class="col-md-4">
                <?php if (!empty( $aProject['bLink'] )) { ?>
                <a href="/task/board?nProjectIdx=<?= intval( $aProject['nIdx'] ) ?>"><?= C::h( $aProject['cName'] ) ?></a>
                <?php } else { ?>
                <?= C::h( $aProject['cName'] ) ?>
                <?php } ?>
                <?php if ($aProject['emScope'] == 'COMPANY') { ?><span class="badge badge-light">전사</span><?php } ?>
            </div>
            <div class="col-md-6">
                <div class="progress">
                    <div class="progress-bar bg-success" style="width:<?= $nPct ?>%"></div>
                </div>
            </div>
            <div class="col-md-2 small text-muted"><?= $nPct ?>% (<?= $nDone ?>/<?= $nTotal ?>)</div>
        </div>
        <?php } ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var oStatusBadge = { TODO: 'badge-secondary', DOING: 'badge-primary', HOLD: 'badge-warning', DONE: 'badge-success' };

    $('#selDept').on('change', function () { $(this).closest('form').trigger('submit'); });

    // 이름 클릭 : 그 사람의 요약 업무 (제목은 상세 권한 있을 때만 링크)
    $('.member-link').on('click', function (e) {
        e.preventDefault();
        $.get('/task/memberTasks', { nMemberIdx: $(this).data('idx') }, null, 'json').done(function (oRes) {
            if (!oRes.result) { alert(oRes.msg); return; }
            var $ul = $('#memberList').empty();
            $('#memberName').text(oRes.cName);

            $.each(oRes.aTask, function (i, oTask) {
                var $li    = $('<li class="list-group-item d-flex align-items-center"></li>');
                var $title = oTask.bLink
                    ? $('<a href="#" class="task-title mr-auto"></a>').attr('data-idx', oTask.nIdx).text(oTask.cTitle)
                    : $('<span class="mr-auto"></span>').text(oTask.cTitle);
                var $due;

                if (oTask.emStatus === 'DONE') {
                    $due = $('<span class="small text-muted"></span>').text((oTask.dtDone ? oTask.dtDone.substr(5, 5).replace('-', '/') : '') + ' 완료');
                } else if (oTask.bOverdue) {
                    $due = $('<span class="small text-danger font-weight-bold"></span>').text(oTask.dDue.substr(5, 5).replace('-', '/') + ' 지연');
                } else {
                    $due = $('<span class="small text-muted"></span>').text(oTask.dDue ? oTask.dDue.substr(5, 5).replace('-', '/') : '-');
                }

                $li.append($title)
                   .append($('<span class="text-muted small mr-3"></span>').text(oTask.cProjectName))
                   .append($('<span class="badge mr-3"></span>').addClass(oStatusBadge[oTask.emStatus] || 'badge-light').text(oTask.cStatusName))
                   .append($due);
                $ul.append($li);
            });

            $('#memberEmpty').toggle(oRes.aTask.length === 0);
            $('#memberBox').show();
        }).fail(function () { alert('불러오는 중 오류가 발생했습니다.'); });
    });

    // 업무 제목 클릭 : 상세 모달 (링크가 있는 것만 = 볼 권한 있음)
    $(document).on('click', '.task-title', function (e) { e.preventDefault(); TaskModal.open($(this).data('idx')); });
    // 저장·삭제 후 같은 부서 화면으로 새로고침 (nOpen 은 떼고)
    $(document).on('task:changed', function () { location.href = '/task/dept?nDeptIdx=<?= intval( $nDeptIdx ) ?>'; });
});
</script>
