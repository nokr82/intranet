<?php
/**
 * 페이징 (공통)
 * 사용 (뷰 안에서) : <?= $this->views( 'pc/inc/paging', [ 'nPage' => .., 'nTotalPage' => .., 'aQuery' => [검색 조건] ] ) ?>
 * - 현재 페이지 기준 앞뒤 10개 단위 블록
 */
use App\func\CommonClass As C;

$nPage      = max( 1, intval($nPage) );
$nTotalPage = max( 1, intval($nTotalPage) );
$aQuery     = isset($aQuery) && is_array($aQuery) ? $aQuery : [];

$nBlock = 10;
$nStart = (int)(floor( ($nPage - 1) / $nBlock ) * $nBlock) + 1;
$nEnd   = min( $nStart + $nBlock - 1, $nTotalPage );

// 페이지 번호만 바꾼 주소 만들기
$fnUrl = function ($nNum) use ($aQuery) {
    return '?'.http_build_query( array_merge( $aQuery, [ 'nPage' => $nNum ] ) );
};

if ($nTotalPage > 1) {
?>
<ul class="pagination pagination-sm justify-content-center mb-0">
    <?php if ($nStart > 1) { ?>
        <li class="page-item"><a class="page-link" href="<?= C::h($fnUrl($nStart - 1)) ?>">&laquo;</a></li>
    <?php } ?>
    <?php for ($i = $nStart; $i <= $nEnd; $i++) { ?>
        <li class="page-item <?= $i == $nPage ? 'active' : '' ?>"><a class="page-link" href="<?= C::h($fnUrl($i)) ?>"><?= $i ?></a></li>
    <?php } ?>
    <?php if ($nEnd < $nTotalPage) { ?>
        <li class="page-item"><a class="page-link" href="<?= C::h($fnUrl($nEnd + 1)) ?>">&raquo;</a></li>
    <?php } ?>
</ul>
<?php } ?>
