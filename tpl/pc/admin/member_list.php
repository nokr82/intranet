<?php
/**
 * 관리자 > 사용자 목록
 * 사용 변수 : $aList (MemberModel::getList 결과), $aDeptList
 */
use App\func\CommonClass As C;

$aQuery = [ 'nDeptIdx' => $aList['nDeptIdx'], 'cUse' => $aList['cUse'], 'sKeyword' => $aList['sKeyword'] ];
?>
<div class="card card-outline card-main">
    <div class="card-header">
        <form method="get" action="/admin/member" class="form-inline">
            <select name="nDeptIdx" class="form-control form-control-sm mr-2 mb-1">
                <option value="0">전체 부서</option>
                <?php foreach ($aDeptList As $aDept) { ?>
                <option value="<?= intval($aDept['nIdx']) ?>" <?= $aList['nDeptIdx'] == $aDept['nIdx'] ? 'selected' : '' ?>>
                    <?= C::h($aDept['cName']) ?><?= $aDept['emUse'] == 'N' ? ' (중지)' : '' ?>
                </option>
                <?php } ?>
            </select>
            <select name="cUse" class="form-control form-control-sm mr-2 mb-1">
                <option value="">전체 상태</option>
                <option value="Y" <?= $aList['cUse'] == 'Y' ? 'selected' : '' ?>>사용</option>
                <option value="N" <?= $aList['cUse'] == 'N' ? 'selected' : '' ?>>중지</option>
            </select>
            <input type="text" name="sKeyword" value="<?= C::h($aList['sKeyword']) ?>" class="form-control form-control-sm mr-2 mb-1" placeholder="이름·아이디">
            <button type="submit" class="btn btn-sm btn-secondary mb-1">검색</button>

            <a href="/admin/memberForm" class="btn btn-sm btn-main ml-auto mb-1"><i class="fas fa-user-plus mr-1"></i>사용자 등록</a>
        </form>
    </div>

    <div class="card-body p-0 table-responsive">
        <table class="table table-hover table-sm mb-0 text-nowrap">
            <thead>
                <tr>
                    <th>이름</th>
                    <th>아이디</th>
                    <th>부서</th>
                    <th>직급</th>
                    <th>연락처</th>
                    <th>권한</th>
                    <th>상태</th>
                    <th>마지막 로그인</th>
                </tr>
            </thead>
            <tbody>
            <?php if (COUNT($aList['rows']) == 0) { ?>
                <tr><td colspan="8" class="text-center text-muted py-4">사용자가 없습니다.</td></tr>
            <?php } ?>
            <?php foreach ($aList['rows'] As $aRow) { ?>
                <tr class="<?= $aRow['emUse'] == 'N' ? 'text-muted' : '' ?>">
                    <td><a href="/admin/memberForm?nIdx=<?= intval($aRow['nIdx']) ?>"><?= C::h($aRow['cName']) ?></a></td>
                    <td><?= C::h($aRow['cUserId']) ?></td>
                    <td><?= C::h($aRow['cDeptName']) ?></td>
                    <td><?= C::h($aRow['cPosition']) ?></td>
                    <td><?= C::h($aRow['cPhone']) ?></td>
                    <td><?= $aRow['emLevel'] == 'ADMIN' ? '<span class="badge badge-dark">관리자</span>' : '일반' ?></td>
                    <td>
                        <?= $aRow['emUse'] == 'Y' ? '<span class="badge badge-success">사용</span>' : '<span class="badge badge-secondary">중지</span>' ?>
                        <?= $aRow['emPassChange'] == 'Y' ? '<span class="badge badge-warning" title="임시 비밀번호 상태">임시PW</span>' : '' ?>
                    </td>
                    <td class="small"><?= C::h($aRow['dtLastLogin']) ?></td>
                </tr>
            <?php } ?>
            </tbody>
        </table>
    </div>

    <div class="card-footer d-flex align-items-center">
        <span class="small text-muted">총 <?= number_format($aList['nTotalCount']) ?>명</span>
        <div class="ml-auto">
            <?= $this->views( 'pc/inc/paging', [ 'nPage' => $aList['nPage'], 'nTotalPage' => $aList['nTotalPage'], 'aQuery' => $aQuery ] ) ?>
        </div>
    </div>
</div>
