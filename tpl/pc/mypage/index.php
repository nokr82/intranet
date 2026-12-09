<?php
/**
 * 내 정보 + 프로필 수정 + 비밀번호 변경
 * 사용 변수 : $member, $cCsrfToken
 */
use App\func\CommonClass As C;
use App\directory\ProfilePolicy;
use App\directory\ProfilePhoto;

$bForce    = $member['emPassChange'] == 'Y';
$cPhotoUrl = ProfilePhoto::url( $member );
?>
<?php if ($bForce) { ?>
<div class="alert alert-warning">
    <i class="fas fa-exclamation-triangle mr-1"></i>
    임시 비밀번호로 로그인했습니다. <b>비밀번호를 변경해야</b> 다른 메뉴를 사용할 수 있습니다.
</div>
<?php } ?>

<div class="row">
    <div class="col-lg-5">
        <div class="card card-outline card-main">
            <div class="card-header"><h3 class="card-title">내 정보</h3></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <tr><th style="width:100px;">아이디</th><td><?= C::h($member['cUserId']) ?></td></tr>
                    <tr><th>이름</th><td><?= C::h($member['cName']) ?></td></tr>
                    <tr><th>부서</th><td><?= C::h($member['cDeptName']) ?></td></tr>
                    <tr><th>직급</th><td><?= C::h($member['cPosition']) ?></td></tr>
                    <tr><th>연락처</th><td><?= C::h($member['cPhone']) ?></td></tr>
                    <tr><th>이메일</th><td><?= C::h($member['cEmail']) ?></td></tr>
                    <tr><th>담당 업무</th><td class="dir-pre"><?= C::h($member['cDuty']) ?></td></tr>
                    <tr><th>한 줄 소개</th><td class="dir-pre"><?= C::h($member['cIntro']) ?></td></tr>
                </table>
            </div>
            <div class="card-footer small text-muted">이름·부서·직급·이메일 변경은 관리자에게 요청하세요.</div>
        </div>

        <?php if (!$bForce) { ?>
        <!-- 프로필 수정 (직원 디렉터리에 보이는 정보) -->
        <div class="card card-outline card-main">
            <div class="card-header"><h3 class="card-title">프로필 수정</h3></div>
            <form action="/mypage/profileProc" method="post" enctype="multipart/form-data" autocomplete="off">
                <input type="hidden" name="_token" value="<?= C::h($cCsrfToken) ?>">
                <div class="card-body">
                    <div class="form-group d-flex align-items-center">
                        <?php if ($cPhotoUrl != '') { ?>
                        <img src="<?= C::h($cPhotoUrl) ?>" alt="" class="dir-avatar mr-3">
                        <?php } else { ?>
                        <span class="dir-avatar dir-avatar-text mr-3"><?= C::h( ProfilePolicy::initial( (string)$member['cName'] ) ) ?></span>
                        <?php } ?>
                        <div class="flex-grow-1">
                            <label for="cPhoto" class="mb-1">프로필 사진</label>
                            <input type="file" id="cPhoto" name="cPhoto" class="form-control-file" accept="image/png,image/jpeg,image/gif,image/webp">
                            <small class="form-text text-muted">png·jpg·gif·webp, 2MB 이하</small>
                            <?php if ($cPhotoUrl != '') { ?>
                            <div class="custom-control custom-checkbox">
                                <input type="checkbox" class="custom-control-input" id="emPhotoDel" name="emPhotoDel" value="Y">
                                <label class="custom-control-label small" for="emPhotoDel">사진 삭제</label>
                            </div>
                            <?php } ?>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="cPhone">연락처</label>
                        <input type="text" id="cPhone" name="cPhone" class="form-control" maxlength="20" value="<?= C::h($member['cPhone']) ?>">
                    </div>
                    <div class="form-group">
                        <label for="cDuty">담당 업무</label>
                        <input type="text" id="cDuty" name="cDuty" class="form-control" maxlength="<?= ProfilePolicy::MAX_TEXT ?>" value="<?= C::h($member['cDuty']) ?>">
                    </div>
                    <div class="form-group mb-0">
                        <label for="cIntro">한 줄 소개</label>
                        <input type="text" id="cIntro" name="cIntro" class="form-control" maxlength="<?= ProfilePolicy::MAX_TEXT ?>" value="<?= C::h($member['cIntro']) ?>">
                    </div>
                </div>
                <div class="card-footer text-right">
                    <button type="submit" class="btn btn-main">저장</button>
                </div>
            </form>
        </div>
        <?php } ?>
    </div>

    <div class="col-lg-5">
        <div class="card card-outline card-main">
            <div class="card-header"><h3 class="card-title">비밀번호 변경</h3></div>
            <form action="/mypage/passwordProc" method="post" autocomplete="off">
                <input type="hidden" name="_token" value="<?= C::h($cCsrfToken) ?>">
                <div class="card-body">
                    <div class="form-group">
                        <label for="cNowPass"><?= $bForce ? '임시 비밀번호' : '현재 비밀번호' ?></label>
                        <input type="password" id="cNowPass" name="cNowPass" class="form-control" required autofocus>
                    </div>
                    <div class="form-group">
                        <label for="cNewPass">새 비밀번호</label>
                        <input type="password" id="cNewPass" name="cNewPass" class="form-control" required minlength="4" maxlength="72">
                        <small class="form-text text-muted">4자 이상, 영문과 숫자 포함</small>
                    </div>
                    <div class="form-group mb-0">
                        <label for="cNewPass2">새 비밀번호 확인</label>
                        <input type="password" id="cNewPass2" name="cNewPass2" class="form-control" required minlength="4" maxlength="72">
                    </div>
                </div>
                <div class="card-footer text-right">
                    <button type="submit" class="btn btn-main">변경</button>
                </div>
            </form>
        </div>
    </div>
</div>
