<?php
/**
 * 관리자 > 사용자 등록·수정
 * 사용 변수 : $aTarget (수정 대상, 등록이면 빈 배열), $aDeptList (사용 중 부서), $member (로그인한 관리자)
 */
use App\func\CommonClass As C;
use App\directory\ProfilePolicy;
use App\directory\ProfilePhoto;

$bEdit   = is_array($aTarget) && COUNT($aTarget) > 0;
$bIsSelf = $bEdit && $aTarget['nIdx'] == $member['nIdx'];

// 등록 화면 기본값
$aVal = $bEdit ? $aTarget : [
    'nIdx' => 0, 'cUserId' => '', 'cName' => '', 'nDeptIdx' => 0, 'cPosition' => '',
    'cPhone' => '', 'cEmail' => '', 'cDuty' => '', 'cIntro' => '', 'cPhoto' => '', 'emLevel' => 'USER', 'emUse' => 'Y',
];
$cPhotoUrl = $bEdit ? ProfilePhoto::url( $aVal ) : '';
?>
<div class="row">
    <div class="col-lg-8">
        <div class="card card-outline card-main">
            <form action="/admin/memberProc" method="post">
                <input type="hidden" name="_token" value="<?= C::h($cCsrfToken) ?>">
                <input type="hidden" name="nIdx" value="<?= intval($aVal['nIdx']) ?>">

                <div class="card-body">
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="cUserId">아이디</label>
                            <?php if ($bEdit) { ?>
                                <input type="text" class="form-control" value="<?= C::h($aVal['cUserId']) ?>" disabled>
                                <small class="form-text text-muted">아이디는 바꿀 수 없습니다.</small>
                            <?php } else { ?>
                                <input type="text" id="cUserId" name="cUserId" class="form-control" required
                                       pattern="[a-z0-9_.]{3,30}" maxlength="30" autocomplete="off">
                                <small class="form-text text-muted">영문 소문자·숫자·_ . 3~30자</small>
                            <?php } ?>
                        </div>
                        <div class="form-group col-md-6">
                            <label for="cName">이름</label>
                            <input type="text" id="cName" name="cName" class="form-control" maxlength="50" required value="<?= C::h($aVal['cName']) ?>">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="nDeptIdx">부서</label>
                            <select id="nDeptIdx" name="nDeptIdx" class="form-control" required>
                                <option value="">선택</option>
                                <?php foreach ($aDeptList As $aDept) { ?>
                                <option value="<?= intval($aDept['nIdx']) ?>" <?= $aVal['nDeptIdx'] == $aDept['nIdx'] ? 'selected' : '' ?>><?= C::h($aDept['cName']) ?></option>
                                <?php } ?>
                            </select>
                        </div>
                        <div class="form-group col-md-6">
                            <label for="cPosition">직급</label>
                            <input type="text" id="cPosition" name="cPosition" class="form-control" maxlength="50" value="<?= C::h($aVal['cPosition']) ?>">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="cPhone">연락처</label>
                            <input type="text" id="cPhone" name="cPhone" class="form-control" maxlength="20" placeholder="010-0000-0000" value="<?= C::h($aVal['cPhone']) ?>">
                        </div>
                        <div class="form-group col-md-6">
                            <label for="cEmail">이메일</label>
                            <input type="email" id="cEmail" name="cEmail" class="form-control" maxlength="100" value="<?= C::h($aVal['cEmail']) ?>">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="cDuty">담당 업무</label>
                            <input type="text" id="cDuty" name="cDuty" class="form-control" maxlength="<?= ProfilePolicy::MAX_TEXT ?>" value="<?= C::h($aVal['cDuty']) ?>">
                        </div>
                        <div class="form-group col-md-6">
                            <label for="cIntro">한 줄 소개</label>
                            <input type="text" id="cIntro" name="cIntro" class="form-control" maxlength="<?= ProfilePolicy::MAX_TEXT ?>" value="<?= C::h($aVal['cIntro']) ?>">
                        </div>
                    </div>

                    <?php if ($cPhotoUrl != '') { ?>
                    <!-- 프로필 사진 : 올리기는 본인만 (내 정보), 관리자는 삭제만 -->
                    <div class="form-group d-flex align-items-center">
                        <img src="<?= C::h($cPhotoUrl) ?>" alt="" class="dir-avatar mr-3">
                        <div>
                            <div class="custom-control custom-checkbox">
                                <input type="checkbox" class="custom-control-input" id="emPhotoDel" name="emPhotoDel" value="Y">
                                <label class="custom-control-label" for="emPhotoDel">프로필 사진 삭제</label>
                            </div>
                            <small class="text-muted">사진은 본인이 내 정보에서 올립니다.</small>
                        </div>
                    </div>
                    <?php } ?>

                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label>권한</label>
                            <select name="emLevel" class="form-control" <?= $bIsSelf ? 'disabled' : '' ?>>
                                <option value="USER"  <?= $aVal['emLevel'] == 'USER' ? 'selected' : '' ?>>일반</option>
                                <option value="ADMIN" <?= $aVal['emLevel'] == 'ADMIN' ? 'selected' : '' ?>>관리자</option>
                            </select>
                        </div>
                        <div class="form-group col-md-6">
                            <label>상태</label>
                            <select name="emUse" class="form-control" <?= $bIsSelf ? 'disabled' : '' ?>>
                                <option value="Y" <?= $aVal['emUse'] == 'Y' ? 'selected' : '' ?>>사용</option>
                                <option value="N" <?= $aVal['emUse'] == 'N' ? 'selected' : '' ?>>중지 (로그인 불가)</option>
                            </select>
                        </div>
                    </div>
                    <?php if ($bIsSelf) { ?>
                        <!-- disabled 는 전송이 안 되므로 현재 값을 hidden 으로 보냄 -->
                        <input type="hidden" name="emLevel" value="<?= C::h($aVal['emLevel']) ?>">
                        <input type="hidden" name="emUse" value="<?= C::h($aVal['emUse']) ?>">
                        <p class="small text-muted mb-0">본인 계정의 권한·상태는 바꿀 수 없습니다.</p>
                    <?php } ?>

                    <?php if (!$bEdit) { ?>
                        <div class="alert alert-light border small mb-0">
                            <i class="fas fa-key mr-1"></i> 임시 비밀번호는 <b>test1234</b> 입니다. 직원은 첫 로그인 때 비밀번호를 바꿔야 합니다.
                        </div>
                    <?php } ?>
                </div>

                <div class="card-footer d-flex">
                    <a href="/admin/member" class="btn btn-secondary">목록</a>
                    <button type="submit" class="btn btn-main ml-auto"><?= $bEdit ? '저장' : '등록' ?></button>
                </div>
            </form>
        </div>
    </div>

    <?php if ($bEdit) { ?>
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><h3 class="card-title">비밀번호</h3></div>
            <div class="card-body">
                <p class="small text-muted">
                    비밀번호를 잊은 경우 임시 비밀번호를 발급합니다. 로그인 잠금도 함께 풀립니다.
                    <?php if ($aVal['emPassChange'] == 'Y') { ?><br><span class="badge badge-warning">현재 임시 비밀번호 상태</span><?php } ?>
                </p>
                <form action="/admin/memberPassReset" method="post" onsubmit="return confirm('<?= C::h($aVal['cName']) ?> 님의 비밀번호를 초기화할까요?');">
                    <input type="hidden" name="_token" value="<?= C::h($cCsrfToken) ?>">
                    <input type="hidden" name="nIdx" value="<?= intval($aVal['nIdx']) ?>">
                    <button type="submit" class="btn btn-outline-danger btn-block">임시 비밀번호 발급</button>
                </form>
            </div>
            <div class="card-footer small text-muted">
                등록일 <?= C::h($aVal['dtDate']) ?><br>
                마지막 로그인 <?= C::h($aVal['dtLastLogin']) ?>
            </div>
        </div>
    </div>
    <?php } ?>
</div>
