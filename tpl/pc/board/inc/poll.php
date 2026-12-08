<?php
/**
 * 게시판 > 투표 영역 (글 보기에 포함, 투표·마감 후에는 이 부분만 다시 그림)
 * 사용 변수 : $aPollView [ nPostIdx, items, nVoterCnt, bMulti, bPublic, dtEnd, bClosed, bCanManage ]
 */
use App\func\CommonClass As C;

$aV      = $aPollView;
$bClosed = $aV['bClosed'];
$nMax    = max( 1, max( array_merge( [ 0 ], array_column( $aV['items'], 'nCnt' ) ) ) );
$bVoted  = in_array( true, array_column( $aV['items'], 'bMine' ), true );
?>
<div class="border rounded p-3 mt-4" id="pollBox" data-post="<?= intval($aV['nPostIdx']) ?>">
    <div class="d-flex flex-wrap align-items-center mb-2">
        <b class="mr-2"><i class="fas fa-poll mr-1"></i>투표</b>
        <span class="badge badge-light border mr-1"><?= $aV['bPublic'] ? '이름 공개' : '무기명' ?></span>
        <?php if ($aV['bMulti']) { ?><span class="badge badge-light border mr-1">여러 개 선택</span><?php } ?>
        <?php if ($bClosed) { ?>
            <span class="badge badge-secondary">마감</span>
        <?php } elseif ($aV['dtEnd'] !== '') { ?>
            <span class="small text-muted"><?= C::h(date('m/d H:i', strtotime($aV['dtEnd']))) ?> 마감</span>
        <?php } ?>
        <span class="small text-muted ml-auto">참여 <?= intval($aV['nVoterCnt']) ?>명</span>
    </div>

    <?php foreach ($aV['items'] As $aItem) { $cId = 'pollItem'.intval($aItem['nIdx']); ?>
    <div class="mb-2">
        <div class="d-flex align-items-center">
            <?php if (!$bClosed) { ?>
            <div class="custom-control <?= $aV['bMulti'] ? 'custom-checkbox' : 'custom-radio' ?>">
                <input type="<?= $aV['bMulti'] ? 'checkbox' : 'radio' ?>" class="custom-control-input poll-choice" name="pollChoice" id="<?= $cId ?>"
                       value="<?= intval($aItem['nIdx']) ?>" <?= $aItem['bMine'] ? 'checked' : '' ?>>
                <label class="custom-control-label text-break" for="<?= $cId ?>"><?= C::h($aItem['cName']) ?></label>
            </div>
            <?php } else { ?>
            <span class="text-break"><?= $aItem['bMine'] ? '<i class="fas fa-check text-main mr-1"></i>' : '' ?><?= C::h($aItem['cName']) ?></span>
            <?php } ?>
            <span class="ml-auto pl-2 small text-nowrap"><?= intval($aItem['nCnt']) ?>표</span>
        </div>
        <div class="progress" style="height:6px;">
            <div class="progress-bar" style="width:<?= intval( round( $aItem['nCnt'] * 100 / $nMax ) ) ?>%;background-color:var(--main-color);"></div>
        </div>
        <?php if ($aV['bPublic'] && COUNT($aItem['aVoters']) > 0) { ?>
        <details class="small text-muted"><summary>투표한 사람 보기</summary><?= C::h( implode(', ', $aItem['aVoters']) ) ?></details>
        <?php } ?>
    </div>
    <?php } ?>

    <div class="d-flex flex-wrap align-items-center mt-3">
        <?php if (!$bClosed) { ?>
            <button type="button" class="btn btn-sm btn-main mr-2" id="btnPollVote"><?= $bVoted ? '다시 투표' : '투표하기' ?></button>
            <?php if ($bVoted) { ?><button type="button" class="btn btn-sm btn-link text-muted mr-2" id="btnPollCancel">투표 취소</button><?php } ?>
        <?php } ?>
        <span class="small text-muted"><?= $aV['bPublic'] ? '' : '무기명 : 다른 사람에게 이름이 표시되지 않습니다.' ?></span>
        <?php if (!$bClosed && $aV['bCanManage']) { ?>
            <button type="button" class="btn btn-sm btn-outline-secondary ml-auto" id="btnPollClose">지금 마감</button>
        <?php } ?>
    </div>
</div>
