<?php
/**
 * 내 정보 + 비밀번호 변경
 * 사용 변수 : $member
 */
use App\func\CommonClass As C;

$bForce = $member['emPassChange'] == 'Y';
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
                </table>
            </div>
            <div class="card-footer small text-muted">정보 변경은 관리자에게 요청하세요.</div>
        </div>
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
                        <input type="password" id="cNewPass" name="cNewPass" class="form-control" required minlength="8" maxlength="72">
                        <small class="form-text text-muted">8자 이상, 영문과 숫자 포함</small>
                    </div>
                    <div class="form-group mb-0">
                        <label for="cNewPass2">새 비밀번호 확인</label>
                        <input type="password" id="cNewPass2" name="cNewPass2" class="form-control" required minlength="8" maxlength="72">
                    </div>
                </div>
                <div class="card-footer text-right">
                    <button type="submit" class="btn btn-main">변경</button>
                </div>
            </form>
        </div>
    </div>
</div>
