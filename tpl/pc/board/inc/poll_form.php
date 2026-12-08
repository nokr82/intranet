<?php
/**
 * 게시판 > 글쓰기의 투표 칸
 * 사용 변수 : $aPollForm [ cMode(full/end/none), bUse, aItems, emMulti, emAnonymous, dtEnd ]
 */
use App\func\CommonClass As C;

$aF       = $aPollForm;
$cEndDate = $aF['dtEnd'] !== '' ? substr($aF['dtEnd'], 0, 10) : '';
$cEndTime = $aF['dtEnd'] !== '' ? substr($aF['dtEnd'], 11, 5) : '';
$aInputs  = COUNT($aF['aItems']) >= 2 ? $aF['aItems'] : array_pad($aF['aItems'], 2, '');
?>
<div class="border rounded p-3 mt-3">
    <input type="hidden" name="cPollMode" value="<?= C::h($aF['cMode']) ?>">

    <?php if ($aF['cMode'] == 'full') { ?>
        <div class="custom-control custom-checkbox">
            <input type="checkbox" class="custom-control-input" id="emPollUse" name="emPollUse" value="Y" <?= $aF['bUse'] ? 'checked' : '' ?>>
            <label class="custom-control-label" for="emPollUse"><i class="fas fa-poll mr-1"></i>투표 넣기</label>
        </div>
    <?php } else { ?>
        <b><i class="fas fa-poll mr-1"></i>투표</b>
        <div class="small text-muted mt-1">
            투표가 시작되어 후보와 설정은 바꿀 수 없습니다.<?= $aF['cMode'] == 'none' ? ' 마감된 투표입니다.' : ' 마감 일시만 바꿀 수 있습니다.' ?>
        </div>
        <ul class="small mb-1 mt-1"><?php foreach ($aF['aItems'] As $cName) { ?><li><?= C::h($cName) ?></li><?php } ?></ul>
    <?php } ?>

    <?php if ($aF['cMode'] != 'none') { ?>
    <div id="pollFields" class="mt-2">
        <?php if ($aF['cMode'] == 'full') { ?>
            <div id="pollItems">
                <?php foreach ($aInputs As $cName) { ?>
                <div class="input-group input-group-sm mb-1 poll-row">
                    <input type="text" name="aPollItem[]" class="form-control" maxlength="100" placeholder="후보" value="<?= C::h($cName) ?>">
                    <div class="input-group-append"><button type="button" class="btn btn-outline-secondary btn-poll-del" title="후보 삭제"><i class="fas fa-times"></i></button></div>
                </div>
                <?php } ?>
            </div>
            <button type="button" class="btn btn-sm btn-link px-0" id="btnPollAdd"><i class="fas fa-plus mr-1"></i>후보 추가</button>

            <div class="d-flex flex-wrap align-items-center mb-2">
                <div class="custom-control custom-checkbox mr-4">
                    <input type="checkbox" class="custom-control-input" id="emPollMulti" name="emPollMulti" value="Y" <?= $aF['emMulti'] == 'Y' ? 'checked' : '' ?>>
                    <label class="custom-control-label" for="emPollMulti">여러 개 선택</label>
                </div>
                <div class="custom-control custom-radio custom-control-inline">
                    <input type="radio" class="custom-control-input" id="pollAnonY" name="emPollAnonymous" value="Y" <?= $aF['emAnonymous'] != 'N' ? 'checked' : '' ?>>
                    <label class="custom-control-label" for="pollAnonY">무기명</label>
                </div>
                <div class="custom-control custom-radio custom-control-inline">
                    <input type="radio" class="custom-control-input" id="pollAnonN" name="emPollAnonymous" value="N" <?= $aF['emAnonymous'] == 'N' ? 'checked' : '' ?>>
                    <label class="custom-control-label" for="pollAnonN">이름 공개</label>
                </div>
            </div>
        <?php } ?>

        <div class="form-inline">
            <span class="mr-2 small">마감</span>
            <input type="date" name="cPollEndDate" class="form-control form-control-sm mr-1" value="<?= C::h($cEndDate) ?>">
            <input type="time" name="cPollEndTime" class="form-control form-control-sm mr-2" value="<?= C::h($cEndTime) ?>">
            <small class="text-muted">비워 두면 "지금 마감"을 누를 때까지 열려 있습니다.</small>
        </div>
    </div>
    <?php } ?>
</div>
