<?php
/**
 * 관리자 > 게시판 목록
 * 사용 변수 : $aBoardList
 */
use App\func\CommonClass As C;
?>
<div class="card card-outline card-main">
    <div class="card-header d-flex align-items-center">
        <span class="small text-muted">정렬 숫자가 작을수록 왼쪽 메뉴 위에 표시됩니다. 게시판은 삭제 대신 '사용 안 함'으로 숨깁니다.</span>
        <a href="/admin/boardForm" class="btn btn-sm btn-main ml-auto"><i class="fas fa-plus mr-1"></i>게시판 만들기</a>
    </div>
    <div class="card-body p-0 table-responsive">
        <table class="table table-hover table-sm mb-0 text-nowrap">
            <thead>
                <tr>
                    <th style="width:60px;">정렬</th>
                    <th>이름</th>
                    <th>공개 범위</th>
                    <th>글쓰기</th>
                    <th>댓글</th>
                    <th>첨부</th>
                    <th class="text-right">글 수</th>
                    <th>상태</th>
                </tr>
            </thead>
            <tbody>
            <?php if (COUNT($aBoardList) == 0) { ?>
                <tr><td colspan="8" class="text-center text-muted py-4">게시판이 없습니다.</td></tr>
            <?php } ?>
            <?php foreach ($aBoardList As $aRow) { ?>
                <tr class="<?= $aRow['emUse'] == 'N' ? 'text-muted' : '' ?>">
                    <td><?= intval($aRow['nSort']) ?></td>
                    <td>
                        <a href="/admin/boardForm?nIdx=<?= intval($aRow['nIdx']) ?>"><?= C::h($aRow['cName']) ?></a>
                        <?php if ($aRow['cDesc'] != '') { ?><div class="small text-muted"><?= C::h($aRow['cDesc']) ?></div><?php } ?>
                    </td>
                    <td><?= intval($aRow['nDeptIdx']) == 0 ? '전체' : '<span class="badge badge-info">'.C::h($aRow['cDeptName']).'</span> 만' ?></td>
                    <td><?= $aRow['emWriteLevel'] == 'ADMIN' ? '관리자만' : '전체' ?></td>
                    <td><?= $aRow['emComment'] == 'Y' ? '사용' : '-' ?></td>
                    <td><?= $aRow['emFile'] == 'Y' ? '사용' : '-' ?></td>
                    <td class="text-right"><a href="/board/list?nBoardIdx=<?= intval($aRow['nIdx']) ?>"><?= number_format($aRow['nPostCnt']) ?></a></td>
                    <td><?= $aRow['emUse'] == 'Y' ? '<span class="badge badge-success">사용</span>' : '<span class="badge badge-secondary">사용 안 함</span>' ?></td>
                </tr>
            <?php } ?>
            </tbody>
        </table>
    </div>
</div>
