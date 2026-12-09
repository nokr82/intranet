<?php
/**
 * 직원 디렉터리 (부서 목록 + 직원 카드 + 상세 모달)
 * 사용 변수 : $aDeptList(사용 중인 부서 + nMemberCnt), $aMembers, $nDeptIdx, $sKeyword, $nTotal, $member
 */
use App\func\CommonClass As C;
use App\directory\ProfilePolicy;
use App\directory\ProfilePhoto;

$nMyIdx = intval( $member['nIdx'] );

// 부서 링크 : 검색어는 유지
$fnDeptUrl = function ( int $nIdx ) use ( $sKeyword ) {
    $aQuery = [];
    if ($nIdx > 0)        { $aQuery['nDeptIdx'] = $nIdx; }
    if ($sKeyword != '')  { $aQuery['sKeyword'] = $sKeyword; }

    return '/directory'.( COUNT($aQuery) > 0 ? '?'.http_build_query($aQuery) : '' );
};
?>
<div class="row">
    <!-- 부서 목록 (조직도) -->
    <div class="col-lg-3">
        <div class="card card-outline card-main">
            <div class="card-header"><h3 class="card-title"><i class="fas fa-sitemap mr-1"></i> 조직도</h3></div>
            <div class="card-body p-0">
                <ul class="nav nav-pills flex-column dir-dept">
                    <li class="nav-item">
                        <a href="<?= C::h( $fnDeptUrl(0) ) ?>" class="nav-link <?= $nDeptIdx == 0 ? 'active' : '' ?>">
                            전체 <span class="float-right"><?= intval($nTotal) ?></span>
                        </a>
                    </li>
                    <?php foreach ($aDeptList As $aDept) { ?>
                    <li class="nav-item">
                        <a href="<?= C::h( $fnDeptUrl( intval($aDept['nIdx']) ) ) ?>" class="nav-link <?= $nDeptIdx == $aDept['nIdx'] ? 'active' : '' ?>">
                            <?= C::h($aDept['cName']) ?> <span class="float-right"><?= intval($aDept['nMemberCnt']) ?></span>
                        </a>
                    </li>
                    <?php } ?>
                </ul>
            </div>
        </div>
    </div>

    <!-- 직원 카드 -->
    <div class="col-lg-9">
        <form method="get" action="/directory" class="mb-3">
            <?php if ($nDeptIdx > 0) { ?><input type="hidden" name="nDeptIdx" value="<?= intval($nDeptIdx) ?>"><?php } ?>
            <div class="input-group">
                <input type="text" name="sKeyword" class="form-control" maxlength="<?= ProfilePolicy::MAX_KEYWORD ?>"
                       placeholder="이름·직급·담당 업무·연락처·이메일 검색" value="<?= C::h($sKeyword) ?>">
                <div class="input-group-append">
                    <button type="submit" class="btn btn-main"><i class="fas fa-search"></i> 검색</button>
                    <?php if ($sKeyword != '') { ?>
                    <a href="<?= $nDeptIdx > 0 ? '/directory?nDeptIdx='.intval($nDeptIdx) : '/directory' ?>" class="btn btn-outline-secondary">초기화</a>
                    <?php } ?>
                </div>
            </div>
        </form>

        <?php if (COUNT($aMembers) == 0) { ?>
        <div class="card"><div class="card-body text-center text-muted py-5">조건에 맞는 직원이 없습니다.</div></div>
        <?php } else { ?>
        <div class="small text-muted mb-2"><?= COUNT($aMembers) ?>명</div>
        <div class="row">
            <?php foreach ($aMembers As $aRow) {
                $cPhotoUrl = ProfilePhoto::url( $aRow );
                $cDept     = ProfilePolicy::deptLabel( $aRow );
                $cInitial  = ProfilePolicy::initial( (string)$aRow['cName'] );
            ?>
            <div class="col-xl-3 col-lg-4 col-md-6">
                <div class="card dir-card" tabindex="0" role="button"
                     data-idx="<?= intval($aRow['nIdx']) ?>"
                     data-name="<?= C::h($aRow['cName']) ?>"
                     data-dept="<?= C::h($cDept) ?>"
                     data-position="<?= C::h($aRow['cPosition']) ?>"
                     data-phone="<?= C::h($aRow['cPhone']) ?>"
                     data-email="<?= C::h($aRow['cEmail']) ?>"
                     data-duty="<?= C::h($aRow['cDuty']) ?>"
                     data-intro="<?= C::h($aRow['cIntro']) ?>"
                     data-photo="<?= C::h($cPhotoUrl) ?>"
                     data-initial="<?= C::h($cInitial) ?>">
                    <div class="card-body text-center">
                        <?php if ($cPhotoUrl != '') { ?>
                        <img src="<?= C::h($cPhotoUrl) ?>" alt="" class="dir-avatar" loading="lazy">
                        <?php } else { ?>
                        <span class="dir-avatar dir-avatar-text"><?= C::h($cInitial) ?></span>
                        <?php } ?>
                        <div class="font-weight-bold mt-2"><?= C::h($aRow['cName']) ?></div>
                        <div class="small text-muted"><?= C::h( trim( $aRow['cPosition'].' · '.$cDept, ' ·' ) ) ?></div>
                        <div class="small dir-duty" title="<?= C::h($aRow['cDuty']) ?>"><?= $aRow['cDuty'] != '' ? C::h($aRow['cDuty']) : '&nbsp;' ?></div>
                        <div class="small text-muted"><?= $aRow['cPhone'] != '' ? C::h($aRow['cPhone']) : '&nbsp;' ?></div>
                    </div>
                </div>
            </div>
            <?php } ?>
        </div>
        <?php } ?>
    </div>
</div>

<!-- 상세 모달 (카드의 data-* 값으로 채움 : 추가 요청 없음) -->
<div class="modal fade" id="memberModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">직원 정보</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="닫기"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="text-center mb-3">
                    <img src="" alt="" class="dir-avatar dir-avatar-lg" id="mdPhoto" style="display:none;">
                    <span class="dir-avatar dir-avatar-lg dir-avatar-text" id="mdInitial"></span>
                    <div class="h5 font-weight-bold mt-2 mb-0" id="mdName"></div>
                    <div class="text-muted" id="mdSub"></div>
                </div>
                <table class="table table-sm mb-0">
                    <tr><th style="width:90px;">부서</th><td id="mdDept"></td></tr>
                    <tr><th>직급</th><td id="mdPosition"></td></tr>
                    <tr><th>연락처</th><td id="mdPhone"></td></tr>
                    <tr><th>이메일</th><td id="mdEmail"></td></tr>
                    <tr><th>담당 업무</th><td id="mdDuty" class="dir-pre"></td></tr>
                    <tr><th>소개</th><td id="mdIntro" class="dir-pre"></td></tr>
                </table>
            </div>
            <div class="modal-footer" id="mdFooter">
                <a href="/mypage" class="btn btn-sm btn-outline-secondary" id="mdMyEdit" style="display:none;"><i class="fas fa-id-card mr-1"></i> 내 정보 수정</a>
                <button type="button" class="btn btn-sm btn-secondary" data-dismiss="modal">닫기</button>
            </div>
        </div>
    </div>
</div>

<script>
// jQuery 는 bottom 에서 로드 → DOMContentLoaded 이후 실행
document.addEventListener('DOMContentLoaded', function () {
    var nMyIdx = <?= $nMyIdx ?>;

    // 값이 있으면 링크, 없으면 - (모두 .text()/.attr() 로 넣어서 HTML 이 실행되지 않음)
    function setLink($td, cHref, cText) {
        $td.empty();
        if (!cText) { $td.text('-'); return; }
        $('<a>').attr('href', cHref).text(cText).appendTo($td);
    }

    function openMember($card) {
        // data() 는 숫자처럼 보이는 값(연락처 등)을 숫자로 바꾸므로 attr 로 문자열 그대로 읽음
        var get = function (k) { return $card.attr('data-' + k) || ''; };

        if (get('photo')) {
            $('#mdPhoto').attr('src', get('photo')).show();
            $('#mdInitial').hide();
        } else {
            $('#mdPhoto').attr('src', '').hide();
            $('#mdInitial').text(get('initial')).show();
        }
        $('#mdName').text(get('name'));
        $('#mdSub').text([get('position'), get('dept')].filter(Boolean).join(' · '));
        $('#mdDept').text(get('dept'));
        $('#mdPosition').text(get('position') || '-');
        setLink($('#mdPhone'), 'tel:' + get('phone').replace(/[^0-9+]/g, ''), get('phone'));
        setLink($('#mdEmail'), 'mailto:' + get('email'), get('email'));
        $('#mdDuty').text(get('duty') || '-');
        $('#mdIntro').text(get('intro') || '-');
        $('#mdMyEdit').toggle(parseInt(get('idx'), 10) === nMyIdx);

        $('#memberModal').modal('show');
    }

    $('.dir-card').on('click', function () { openMember($(this)); })
        .on('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); openMember($(this)); }
        });
});
</script>
