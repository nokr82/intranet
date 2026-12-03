<?php
/**
 * 관리자 > 부서 관리 (목록에서 바로 수정, 아래에서 추가)
 * 사용 변수 : $aDeptList
 */
use App\func\CommonClass As C;
?>
<div class="row">
    <div class="col-lg-8">
        <div class="card card-outline card-main">
            <div class="card-body p-0 table-responsive">
                <table class="table table-sm mb-0 text-nowrap">
                    <thead>
                        <tr>
                            <th style="width:90px;">정렬</th>
                            <th>부서명</th>
                            <th style="width:110px;">상태</th>
                            <th style="width:70px;" class="text-right">인원</th>
                            <th style="width:70px;"></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($aDeptList As $aDept) { $cFormId = 'deptForm'.intval($aDept['nIdx']); ?>
                        <tr class="<?= $aDept['emUse'] == 'N' ? 'text-muted' : '' ?>">
                            <!-- 행마다 form 을 따로 둠 (form 속성으로 칸들을 연결) -->
                            <td>
                                <form id="<?= $cFormId ?>" action="/admin/deptProc" method="post">
                                    <input type="hidden" name="_token" value="<?= C::h($cCsrfToken) ?>">
                                    <input type="hidden" name="nIdx" value="<?= intval($aDept['nIdx']) ?>">
                                </form>
                                <input type="number" name="nSort" form="<?= $cFormId ?>" class="form-control form-control-sm" value="<?= intval($aDept['nSort']) ?>">
                            </td>
                            <td><input type="text" name="cName" form="<?= $cFormId ?>" class="form-control form-control-sm" maxlength="50" required value="<?= C::h($aDept['cName']) ?>"></td>
                            <td>
                                <select name="emUse" form="<?= $cFormId ?>" class="form-control form-control-sm">
                                    <option value="Y" <?= $aDept['emUse'] == 'Y' ? 'selected' : '' ?>>사용</option>
                                    <option value="N" <?= $aDept['emUse'] == 'N' ? 'selected' : '' ?>>중지</option>
                                </select>
                            </td>
                            <td class="text-right align-middle">
                                <a href="/admin/member?nDeptIdx=<?= intval($aDept['nIdx']) ?>&cUse=Y"><?= intval($aDept['nMemberCnt']) ?>명</a>
                            </td>
                            <td><button type="submit" form="<?= $cFormId ?>" class="btn btn-sm btn-outline-secondary">저장</button></td>
                        </tr>
                    <?php } ?>
                    <?php if (COUNT($aDeptList) == 0) { ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">부서가 없습니다.</td></tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>

            <div class="card-footer">
                <form action="/admin/deptProc" method="post" class="form-inline">
                    <input type="hidden" name="_token" value="<?= C::h($cCsrfToken) ?>">
                    <input type="number" name="nSort" class="form-control form-control-sm mr-2 mb-1" style="width:90px;" placeholder="정렬" value="<?= COUNT($aDeptList) + 1 ?>">
                    <input type="text" name="cName" class="form-control form-control-sm mr-2 mb-1" maxlength="50" placeholder="새 부서명" required>
                    <button type="submit" class="btn btn-sm btn-main mb-1">부서 추가</button>
                </form>
                <small class="text-muted">정렬 숫자가 작을수록 위에 표시됩니다. 소속 직원이 있는 부서는 중지할 수 없습니다.</small>
            </div>
        </div>
    </div>
</div>
