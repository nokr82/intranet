<?php
/**
 * 게시판 > 글 보기
 * 사용 변수 : $aBoard, $aPost, $aFiles, $aComments, $aLike, $aPrevNext, $bCanEdit, $bIsAdmin, $member, $aPollView (투표 없으면 null)
 */
use App\func\CommonClass As C;

$oCommon = new C();
?>
<div class="card card-outline card-main">
    <div class="card-header">
        <h3 class="card-title font-weight-bold mb-1 w-100">
            <?php if ($aPost['emNotice'] == 'Y') { ?><span class="badge badge-main mr-1">공지</span><?php } ?>
            <?= C::h($aPost['cTitle']) ?>
        </h3>
        <div class="small text-muted">
            <?= C::h($aPost['cName']) ?> <?= C::h($aPost['cPosition']) ?>
            <?php if ($aPost['cDeptName'] != '') { ?>(<?= C::h($aPost['cDeptName']) ?>)<?php } ?>
            · <?= C::h(substr($aPost['dtDate'], 0, 16)) ?>
            <?php if ($aPost['dtUpdate'] != '') { ?>· 수정 <?= C::h(substr($aPost['dtUpdate'], 0, 16)) ?><?php } ?>
            · 조회 <?= number_format($aPost['nHit']) ?>
        </div>
    </div>

    <div class="card-body">
        <?php if (COUNT($aFiles) > 0) { ?>
        <div class="border rounded p-2 mb-3 bg-light small">
            <?php foreach ($aFiles As $aFile) { ?>
                <div class="d-flex align-items-center py-1">
                    <i class="fas fa-paperclip text-muted mr-2"></i>
                    <span class="text-break mr-2"><?= C::h($aFile['cOrgName']) ?></span>
                    <span class="text-muted text-nowrap">(<?= $oCommon->getFileConvert( intval($aFile['nSize']) ) ?>, 다운로드 <?= number_format($aFile['nDown']) ?>)</span>
                    <a href="/board/download?nIdx=<?= intval($aFile['nIdx']) ?>" class="btn btn-sm btn-outline-secondary ml-auto text-nowrap">
                        <i class="fas fa-download mr-1"></i>다운로드
                    </a>
                </div>
            <?php } ?>
        </div>
        <?php } ?>

        <!-- 본문 : 저장할 때 HTMLPurifier 로 정제된 HTML 이라 그대로 출력 -->
        <div class="post-content"><?= $aPost['txContent'] ?></div>

        <?php if ($aPollView !== null) { ?>
        <div id="pollWrap"><?= $this->views( 'pc/board/inc/poll', [ 'aPollView' => $aPollView ] ) ?></div>
        <?php } ?>

        <!-- 좋아요 : 누르면 ajax 로 누르기·취소 -->
        <div class="text-center mt-4">
            <button type="button" id="btnLike" data-post="<?= intval($aPost['nIdx']) ?>"
                    class="btn btn-sm <?= $aLike['bLiked'] ? 'btn-danger' : 'btn-outline-danger' ?>">
                <i class="<?= $aLike['bLiked'] ? 'fas' : 'far' ?> fa-heart mr-1"></i>좋아요
                <span id="likeCnt"><?= number_format($aLike['nCnt']) ?></span>
            </button>
        </div>
    </div>

    <div class="card-footer d-flex flex-wrap">
        <a href="/board/list?nBoardIdx=<?= intval($aBoard['nIdx']) ?>" class="btn btn-sm btn-secondary mb-1">목록</a>
        <?php if ($bCanEdit) { ?>
            <a href="/board/write?nIdx=<?= intval($aPost['nIdx']) ?>" class="btn btn-sm btn-outline-secondary ml-auto mb-1 mr-1">수정</a>
            <form action="/board/deleteProc" method="post" class="mb-1" onsubmit="return confirm('이 글을 삭제할까요?');">
                <input type="hidden" name="_token" value="<?= C::h($cCsrfToken) ?>">
                <input type="hidden" name="nIdx" value="<?= intval($aPost['nIdx']) ?>">
                <button type="submit" class="btn btn-sm btn-outline-danger">삭제</button>
            </form>
        <?php } ?>
    </div>
</div>

<?php if ($aBoard['emComment'] == 'Y') { ?>
<div class="card" id="comments">
    <div class="card-header py-2"><h3 class="card-title">댓글 <?= COUNT($aComments) ?></h3></div>
    <div class="card-body py-2">
        <?php foreach ($aComments As $aCmt) { ?>
            <div class="border-bottom py-2 d-flex">
                <div class="flex-grow-1">
                    <div class="small">
                        <b><?= C::h($aCmt['cName']) ?></b> <?= C::h($aCmt['cPosition']) ?>
                        <span class="text-muted ml-1"><?= C::h(substr($aCmt['dtDate'], 0, 16)) ?></span>
                    </div>
                    <!-- 댓글은 일반 텍스트 : 출력할 때 이스케이프 + 줄바꿈 -->
                    <div style="white-space:pre-wrap;word-break:break-all;"><?= C::h($aCmt['txContent']) ?></div>
                </div>
                <?php if ($aCmt['nMemberIdx'] == $member['nIdx'] || $bIsAdmin) { ?>
                <form action="/board/commentDelete" method="post" onsubmit="return confirm('댓글을 삭제할까요?');">
                    <input type="hidden" name="_token" value="<?= C::h($cCsrfToken) ?>">
                    <input type="hidden" name="nIdx" value="<?= intval($aCmt['nIdx']) ?>">
                    <button type="submit" class="btn btn-link btn-sm text-muted p-0" title="삭제"><i class="fas fa-times"></i></button>
                </form>
                <?php } ?>
            </div>
        <?php } ?>
        <?php if (COUNT($aComments) == 0) { ?>
            <div class="text-muted small py-2">첫 댓글을 남겨 보세요.</div>
        <?php } ?>
    </div>
    <div class="card-footer">
        <form action="/board/commentProc" method="post">
            <input type="hidden" name="_token" value="<?= C::h($cCsrfToken) ?>">
            <input type="hidden" name="nPostIdx" value="<?= intval($aPost['nIdx']) ?>">
            <div class="input-group">
                <textarea name="txContent" class="form-control" rows="2" maxlength="1000" required placeholder="댓글을 입력하세요"></textarea>
                <div class="input-group-append"><button type="submit" class="btn btn-main">등록</button></div>
            </div>
        </form>
    </div>
</div>
<?php } ?>

<!-- 이전·다음 글 -->
<div class="card">
    <ul class="list-group list-group-flush small">
        <li class="list-group-item">
            <span class="text-muted mr-2">이전 글</span>
            <?php if (is_array($aPrevNext['prev'])) { ?>
                <a href="/board/view?nIdx=<?= intval($aPrevNext['prev']['nIdx']) ?>"><?= C::h($aPrevNext['prev']['cTitle']) ?></a>
            <?php } else { ?><span class="text-muted">없음</span><?php } ?>
        </li>
        <li class="list-group-item">
            <span class="text-muted mr-2">다음 글</span>
            <?php if (is_array($aPrevNext['next'])) { ?>
                <a href="/board/view?nIdx=<?= intval($aPrevNext['next']['nIdx']) ?>"><?= C::h($aPrevNext['next']['cTitle']) ?></a>
            <?php } else { ?><span class="text-muted">없음</span><?php } ?>
        </li>
    </ul>
</div>

<script>
// jQuery 는 bottom 에서 로드되므로 DOMContentLoaded 이후 실행
document.addEventListener('DOMContentLoaded', function () {
    var bBusy = false;

    // 투표 : 응답으로 받은 투표 영역을 갈아 끼움 (다시 그려지므로 위임 방식으로 연결)
    var bPollBusy = false;
    function sendPoll(cUrl, oData) {
        if (bPollBusy) { return; }
        bPollBusy = true;
        oData.nPostIdx = $('#pollBox').data('post');

        $.post(cUrl, oData, null, 'json').done(function (oRes) {
            if (!oRes.result) { alert(oRes.msg); }
            if (oRes.html) { $('#pollWrap').html(oRes.html); }
        }).fail(function () {
            alert('투표 처리 중 오류가 발생했습니다.');
        }).always(function () {
            bPollBusy = false;
        });
    }
    $('#pollWrap').on('click', '#btnPollVote', function () {
        var aItem = $('#pollWrap .poll-choice:checked').map(function () { return this.value; }).get();
        if (!aItem.length) { alert('후보를 선택해 주세요.'); return; }
        sendPoll('/board/pollVoteProc', { aItem: aItem });
    });
    $('#pollWrap').on('click', '#btnPollCancel', function () {
        sendPoll('/board/pollVoteProc', {});
    });
    $('#pollWrap').on('click', '#btnPollClose', function () {
        if (confirm('투표를 지금 마감할까요? 다시 열 수 없습니다.')) { sendPoll('/board/pollCloseProc', {}); }
    });

    $('#btnLike').on('click', function () {
        if (bBusy) { return; }
        bBusy = true;

        var $btn = $(this);

        $.ajax({
            url: '/board/likeProc',
            type: 'POST',
            data: { nPostIdx: $btn.data('post') },
            dataType: 'json'
        }).done(function (oRes) {
            if (!oRes.result) {
                alert(oRes.msg);
                return;
            }
            $btn.toggleClass('btn-danger', oRes.bLiked).toggleClass('btn-outline-danger', !oRes.bLiked);
            $btn.find('i').toggleClass('fas', oRes.bLiked).toggleClass('far', !oRes.bLiked);
            $('#likeCnt').text(Number(oRes.nCnt).toLocaleString());
        }).fail(function () {
            alert('좋아요 처리 중 오류가 발생했습니다.');
        }).always(function () {
            bBusy = false;
        });
    });
});
</script>
