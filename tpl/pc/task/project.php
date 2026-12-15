<?php
/**
 * 프로젝트 목록
 * 사용 변수 : $aProjectList, $cFilter (OPEN | CLOSE)
 */
use App\func\CommonClass As C;
?>
<div class="tk-wrap">
<?php include __DIR__.'/inc/tabs.php'; ?>

<div class="d-flex align-items-center mb-3">
    <div class="btn-group btn-group-sm mr-auto">
        <a href="/task/project?cFilter=OPEN" class="btn <?= $cFilter == 'OPEN' ? 'btn-main' : 'btn-outline-secondary' ?>">진행 중</a>
        <a href="/task/project?cFilter=CLOSE" class="btn <?= $cFilter == 'CLOSE' ? 'btn-main' : 'btn-outline-secondary' ?>">종료</a>
    </div>
    <button type="button" class="btn btn-sm btn-main" id="btnAddProject"><i class="fas fa-plus mr-1"></i>프로젝트 만들기</button>
</div>

<div class="row">
    <?php foreach ($aProjectList As $aProject) {
        $nTotal = intval( $aProject['nTotal'] );
        $nDone  = intval( $aProject['nDone'] );
        $nPct   = $nTotal > 0 ? (int)floor( $nDone * 100 / $nTotal ) : 0;
        $nIdx   = intval( $aProject['nIdx'] );
    ?>
    <div class="col-md-6 col-xl-4 mb-3">
        <div class="tk-panel tk-project">
            <div class="d-flex align-items-start">
                <a href="/task/board?nProjectIdx=<?= $nIdx ?>" class="tk-project-name mr-auto"><?= C::h( $aProject['cName'] ) ?></a>
                <?php if ($aProject['bManage']) { ?>
                <div class="dropdown">
                    <button type="button" class="tk-more" data-toggle="dropdown" aria-label="메뉴"><i class="fas fa-ellipsis-h"></i></button>
                    <div class="dropdown-menu dropdown-menu-right">
                        <button type="button" class="dropdown-item btn-edit"
                                data-idx="<?= $nIdx ?>"
                                data-name="<?= C::h( $aProject['cName'] ) ?>"
                                data-desc="<?= C::h( $aProject['txDesc'] ) ?>"><i class="fas fa-pen fa-fw mr-1"></i>수정</button>
                        <button type="button" class="dropdown-item btn-close-project"
                                data-idx="<?= $nIdx ?>" data-close="<?= $cFilter == 'OPEN' ? 'Y' : 'N' ?>">
                            <i class="fas <?= $cFilter == 'OPEN' ? 'fa-archive' : 'fa-redo' ?> fa-fw mr-1"></i><?= $cFilter == 'OPEN' ? '종료' : '재개' ?>
                        </button>
                        <div class="dropdown-divider"></div>
                        <button type="button" class="dropdown-item text-danger btn-delete" data-idx="<?= $nIdx ?>"><i class="fas fa-trash-alt fa-fw mr-1"></i>삭제</button>
                    </div>
                </div>
                <?php } ?>
            </div>
            <p class="tk-project-desc"><?= C::h( mb_strimwidth( $aProject['txDesc'], 0, 90, '...' ) ) ?></p>

            <div class="mt-2">
                <span class="tk-chip tk-scope-<?= C::h( $aProject['emScope'] ) ?>">
                    <?= $aProject['emScope'] == 'COMPANY' ? '전사' : C::h( $aProject['cDeptName'] != '' ? $aProject['cDeptName'] : '부서' ) ?>
                </span>
                <span class="small text-muted ml-1"><i class="fas fa-user-edit mr-1"></i><?= C::h( $aProject['cMemberName'] ) ?></span>
            </div>

            <div class="tk-project-foot">
                <div class="d-flex justify-content-between small mb-1">
                    <span class="text-muted">진행률</span>
                    <span><b><?= $nPct ?>%</b> <span class="text-muted">· <?= $nDone ?>/<?= $nTotal ?></span></span>
                </div>
                <div class="tk-progress <?= $nTotal > 0 && $nDone == $nTotal ? 'is-full' : '' ?>"><div style="width:<?= $nPct ?>%;"></div></div>
            </div>
        </div>
    </div>
    <?php } ?>
</div>
<?php if (COUNT( $aProjectList ) == 0) { ?>
<div class="tk-panel tk-empty">
    <i class="far fa-folder-open"></i><?= $cFilter == 'OPEN' ? '진행 중인 프로젝트가 없습니다.' : '종료된 프로젝트가 없습니다.' ?>
</div>
<?php } ?>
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
