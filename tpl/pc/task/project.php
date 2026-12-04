<?php
/**
 * 프로젝트 목록
 * 사용 변수 : $aProjectList, $cFilter (OPEN | CLOSE)
 */
use App\func\CommonClass As C;
?>
<?php include __DIR__.'/inc/tabs.php'; ?>

<div class="card card-outline card-main">
    <div class="card-header d-flex align-items-center">
        <div class="btn-group btn-group-sm mr-auto">
            <a href="/task/project?cFilter=OPEN" class="btn <?= $cFilter == 'OPEN' ? 'btn-main' : 'btn-outline-secondary' ?>">진행 중</a>
            <a href="/task/project?cFilter=CLOSE" class="btn <?= $cFilter == 'CLOSE' ? 'btn-main' : 'btn-outline-secondary' ?>">종료</a>
        </div>
        <button type="button" class="btn btn-sm btn-main" id="btnAddProject"><i class="fas fa-plus mr-1"></i>프로젝트 만들기</button>
    </div>
    <div class="card-body p-0">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>프로젝트</th>
                    <th style="width:90px;">범위</th>
                    <th style="width:110px;">만든 사람</th>
                    <th style="width:220px;">진행률</th>
                    <th style="width:150px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($aProjectList As $aProject) {
                    $nTotal = intval( $aProject['nTotal'] );
                    $nDone  = intval( $aProject['nDone'] );
                    $nPct   = $nTotal > 0 ? (int)floor( $nDone * 100 / $nTotal ) : 0;
                ?>
                <tr>
                    <td>
                        <a href="/task/board?nProjectIdx=<?= intval( $aProject['nIdx'] ) ?>" class="font-weight-bold"><?= C::h( $aProject['cName'] ) ?></a>
                        <?php if ($aProject['txDesc'] != '') { ?><div class="small text-muted"><?= C::h( mb_strimwidth( $aProject['txDesc'], 0, 80, '...' ) ) ?></div><?php } ?>
                    </td>
                    <td>
                        <?php if ($aProject['emScope'] == 'COMPANY') { ?>
                            <span class="badge badge-danger">전사</span>
                        <?php } else { ?>
                            <span class="badge badge-success">부서</span>
                            <div class="small text-muted"><?= C::h( $aProject['cDeptName'] ) ?></div>
                        <?php } ?>
                    </td>
                    <td><?= C::h( $aProject['cMemberName'] ) ?></td>
                    <td>
                        <div class="progress" style="height:10px;"><div class="progress-bar bg-success" style="width:<?= $nPct ?>%;"></div></div>
                        <div class="small text-muted mt-1"><?= $nPct ?>% (<?= $nDone ?>/<?= $nTotal ?>)</div>
                    </td>
                    <td class="text-right">
                        <?php if ($aProject['bManage']) { ?>
                        <button type="button" class="btn btn-xs btn-outline-secondary btn-edit"
                                data-idx="<?= intval( $aProject['nIdx'] ) ?>"
                                data-name="<?= C::h( $aProject['cName'] ) ?>"
                                data-desc="<?= C::h( $aProject['txDesc'] ) ?>">수정</button>
                        <button type="button" class="btn btn-xs btn-outline-secondary btn-close-project"
                                data-idx="<?= intval( $aProject['nIdx'] ) ?>" data-close="<?= $cFilter == 'OPEN' ? 'Y' : 'N' ?>"><?= $cFilter == 'OPEN' ? '종료' : '재개' ?></button>
                        <button type="button" class="btn btn-xs btn-outline-danger btn-delete" data-idx="<?= intval( $aProject['nIdx'] ) ?>">삭제</button>
                        <?php } ?>
                    </td>
                </tr>
                <?php } ?>
                <?php if (COUNT( $aProjectList ) == 0) { ?>
                <tr><td colspan="5" class="text-center text-muted py-4"><?= $cFilter == 'OPEN' ? '진행 중인 프로젝트가 없습니다.' : '종료된 프로젝트가 없습니다.' ?></td></tr>
                <?php } ?>
            </tbody>
        </table>
    </div>
</div>

<!-- 프로젝트 등록·수정 모달 -->
<div class="modal fade" id="projectModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form class="modal-content" id="projectForm" autocomplete="off">
            <input type="hidden" name="nIdx" id="nIdx" value="0">
            <div class="modal-header">
                <h5 class="modal-title" id="projectModalTitle">프로젝트 만들기</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="닫기"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <input type="text" class="form-control" name="cName" id="cName" maxlength="100" placeholder="프로젝트명" required>
                </div>
                <div class="form-group" id="scopeGroup">
                    <label class="small mb-1">공개 범위</label>
                    <select class="form-control" name="emScope" id="emScope">
                        <option value="DEPT">부서 (<?= C::h( $member['cDeptName'] ) ?>)</option>
                        <option value="COMPANY">전사 (전 직원)</option>
                    </select>
                </div>
                <div class="form-group mb-0">
                    <textarea class="form-control" name="txDesc" id="txDesc" rows="3" maxlength="2000" placeholder="설명 (선택)"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">닫기</button>
                <button type="submit" class="btn btn-main" id="btnSave">저장</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var $modal = $('#projectModal');

    function post(cUrl, oData, cFailMsg) {
        $.post(cUrl, oData, null, 'json').done(function (oRes) {
            if (oRes.result) { location.reload(); }
            else { alert(oRes.msg); }
        }).fail(function () { alert(cFailMsg); });
    }

    $('#btnAddProject').on('click', function () {
        $('#projectForm')[0].reset();
        $('#nIdx').val(0);
        $('#projectModalTitle').text('프로젝트 만들기');
        $('#scopeGroup').show();
        $modal.modal('show');
    });

    // 수정 : 이름·설명만 (공개 범위는 만든 뒤 바꿀 수 없음)
    $('.btn-edit').on('click', function () {
        var $b = $(this);
        $('#projectForm')[0].reset();
        $('#nIdx').val($b.data('idx'));
        $('#cName').val($b.attr('data-name'));
        $('#txDesc').val($b.attr('data-desc'));
        $('#projectModalTitle').text('프로젝트 수정');
        $('#scopeGroup').hide();
        $modal.modal('show');
    });

    $modal.on('shown.bs.modal', function () { $('#cName').trigger('focus'); });

    $('#projectForm').on('submit', function (e) {
        e.preventDefault();
        $('#btnSave').prop('disabled', true);
        $.post('/task/projectSaveProc', $(this).serialize(), null, 'json').done(function (oRes) {
            if (oRes.result) { location.reload(); }
            else { alert(oRes.msg); $('#btnSave').prop('disabled', false); }
        }).fail(function () {
            alert('저장 중 오류가 발생했습니다.');
            $('#btnSave').prop('disabled', false);
        });
    });

    $('.btn-close-project').on('click', function () {
        var cClose = $(this).data('close');
        if (!confirm(cClose === 'Y' ? '이 프로젝트를 종료할까요?' : '이 프로젝트를 다시 진행 중으로 돌릴까요?')) { return; }
        post('/task/projectCloseProc', { nIdx: $(this).data('idx'), emClose: cClose }, '처리 중 오류가 발생했습니다.');
    });

    $('.btn-delete').on('click', function () {
        if (!confirm('이 프로젝트를 삭제할까요? 프로젝트의 업무도 목록에서 사라집니다.')) { return; }
        post('/task/projectDeleteProc', { nIdx: $(this).data('idx') }, '삭제 중 오류가 발생했습니다.');
    });
});
</script>
