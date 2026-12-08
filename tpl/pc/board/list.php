<?php
/**
 * 게시판 > 글 목록
 * 사용 변수 : $aBoard, $aList (PostModel::getList), $aNotice (상단 고정글), $bCanWrite, $aPollPost (투표 있는 글 번호)
 */
use App\func\CommonClass As C;

$nBoardIdx = intval($aBoard['nIdx']);
$aQuery    = [ 'nBoardIdx' => $nBoardIdx, 'sKey' => $aList['sKey'], 'sKeyword' => $aList['sKeyword'] ];

// 오늘 쓴 글은 시간만, 이전 글은 날짜만
$fnDate = function ($cDate) {
    return substr($cDate, 0, 10) == date('Y-m-d') ? substr($cDate, 11, 5) : substr($cDate, 0, 10);
};

// 목록 한 줄
$fnRow = function ($aRow, $cNum) use ($fnDate, $aPollPost) {
    $cHtml  = '<tr>';
    $cHtml .= '<td class="text-center text-muted small">'.$cNum.'</td>';
    $cHtml .= '<td class="text-truncate" style="max-width:0;"><a href="/board/view?nIdx='.intval($aRow['nIdx']).'" class="text-dark">'.C::h($aRow['cTitle']).'</a>';
    if (intval($aRow['nCommentCnt']) > 0) { $cHtml .= ' <span class="text-main small">['.intval($aRow['nCommentCnt']).']</span>'; }
    if (intval($aRow['nFileCnt']) > 0)    { $cHtml .= ' <i class="fas fa-paperclip text-muted small"></i>'; }
    if (in_array(intval($aRow['nIdx']), $aPollPost, true)) { $cHtml .= ' <i class="fas fa-poll text-muted small" title="투표"></i>'; }
    $cHtml .= '</td>';
    $cHtml .= '<td class="text-nowrap">'.C::h($aRow['cName']).'</td>';
    $cHtml .= '<td class="text-nowrap text-center small">'.$fnDate($aRow['dtDate']).'</td>';
    $cHtml .= '<td class="text-center small">'.number_format($aRow['nHit']).'</td>';
    $cHtml .= '</tr>';
    return $cHtml;
};
?>
<div class="card card-outline card-main">
    <?php if ($aBoard['cDesc'] != '') { ?>
    <div class="card-header py-2"><span class="small text-muted"><?= C::h($aBoard['cDesc']) ?></span></div>
    <?php } ?>

    <div class="card-body p-0">
        <table class="table table-hover table-sm mb-0" style="table-layout:fixed;">
            <colgroup>
                <col style="width:70px;"><col><col style="width:110px;"><col style="width:100px;"><col style="width:100px;">
            </colgroup>
            <thead>
                <tr class="text-center">
                    <th>번호</th><th>제목</th><th>작성자</th><th>날짜</th><th>조회</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($aNotice As $aRow) { ?>
                <?= str_replace( '<tr>', '<tr class="table-notice">', $fnRow( $aRow, '<span class="badge badge-main">공지</span>' ) ) ?>
            <?php } ?>

            <?php foreach ($aList['rows'] As $aRow) { ?>
                <?= $fnRow( $aRow, number_format($aRow['nSeqNum']) ) ?>
            <?php } ?>

            <?php if (COUNT($aList['rows']) == 0 && COUNT($aNotice) == 0) { ?>
                <tr><td colspan="5" class="text-center text-muted py-5"><?= $aList['sKeyword'] != '' ? '검색 결과가 없습니다.' : '등록된 글이 없습니다.' ?></td></tr>
            <?php } ?>
            </tbody>
        </table>
    </div>

    <div class="card-footer">
        <div class="mb-2">
            <?= $this->views( 'pc/inc/paging', [ 'nPage' => $aList['nPage'], 'nTotalPage' => $aList['nTotalPage'], 'aQuery' => $aQuery ] ) ?>
        </div>
        <div class="d-flex flex-wrap align-items-center">
            <form method="get" action="/board/list" class="form-inline">
                <input type="hidden" name="nBoardIdx" value="<?= $nBoardIdx ?>">
                <select name="sKey" class="form-control form-control-sm mr-1 mb-1">
                    <option value="title"   <?= $aList['sKey'] == 'title' ? 'selected' : '' ?>>제목</option>
                    <option value="content" <?= $aList['sKey'] == 'content' ? 'selected' : '' ?>>내용</option>
                    <option value="name"    <?= $aList['sKey'] == 'name' ? 'selected' : '' ?>>작성자</option>
                </select>
                <input type="text" name="sKeyword" value="<?= C::h($aList['sKeyword']) ?>" class="form-control form-control-sm mr-1 mb-1" placeholder="검색어">
                <button type="submit" class="btn btn-sm btn-secondary mb-1">검색</button>
                <?php if ($aList['sKeyword'] != '') { ?>
                    <a href="/board/list?nBoardIdx=<?= $nBoardIdx ?>" class="btn btn-sm btn-link mb-1">전체 보기</a>
                <?php } ?>
            </form>

            <?php if ($bCanWrite) { ?>
                <a href="/board/write?nBoardIdx=<?= $nBoardIdx ?>" class="btn btn-sm btn-main ml-auto mb-1"><i class="fas fa-pen mr-1"></i>글쓰기</a>
            <?php } ?>
        </div>
    </div>
</div>
