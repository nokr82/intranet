<?php
/**
 * 관리자 > 회사 설정 (회사명·로고·파비콘·대표색)
 */
use App\func\CommonClass As C;

$cMainColor = preg_match('/^#[0-9a-fA-F]{6}$/', $setting['cMainColor']) ? $setting['cMainColor'] : '#007bff';
?>
<div class="row">
    <div class="col-lg-8">
        <div class="card card-outline card-main">
            <form action="/admin/settingProc" method="post" enctype="multipart/form-data">
                <input type="hidden" name="_token" value="<?= C::h($cCsrfToken) ?>">

                <div class="card-body">
                    <div class="form-group">
                        <label for="cCompanyName">회사명</label>
                        <input type="text" id="cCompanyName" name="cCompanyName" class="form-control" maxlength="50" required
                               value="<?= C::h($setting['cCompanyName']) ?>">
                        <small class="form-text text-muted">브라우저 제목, 로고가 없을 때 왼쪽 상단, 하단 저작권에 표시됩니다.</small>
                    </div>

                    <div class="form-group">
                        <label for="cLogoFile">로고</label>
                        <?php if ($setting['cLogoFile'] != '') { ?>
                        <div class="mb-2 p-2 bg-dark d-inline-block rounded">
                            <img src="/upload/logo/<?= rawurlencode($setting['cLogoFile']) ?>" alt="현재 로고" style="max-height:40px;">
                        </div>
                        <div class="custom-control custom-checkbox mb-2">
                            <input type="checkbox" class="custom-control-input" id="bLogoDel" name="bLogoDel" value="Y">
                            <label class="custom-control-label" for="bLogoDel">로고 삭제 (회사명 글자로 표시)</label>
                        </div>
                        <?php } ?>
                        <input type="file" id="cLogoFile" name="cLogoFile" class="form-control-file" accept=".png,.jpg,.jpeg,.gif,.webp">
                        <small class="form-text text-muted">png·jpg·gif·webp, 2MB 이하. 가로형, 높이 40px 기준으로 표시됩니다.</small>
                    </div>

                    <div class="form-group">
                        <label for="cFaviconFile">파비콘 (브라우저 탭 아이콘)</label>
                        <?php if ($setting['cFaviconFile'] != '') { ?>
                        <div class="mb-2"><img src="/upload/logo/<?= rawurlencode($setting['cFaviconFile']) ?>" alt="현재 파비콘" style="width:32px;height:32px;"></div>
                        <?php } ?>
                        <input type="file" id="cFaviconFile" name="cFaviconFile" class="form-control-file" accept=".ico,.png,.jpg,.jpeg,.gif,.webp">
                        <small class="form-text text-muted">정사각형 png 권장 (64×64)</small>
                    </div>

                    <div class="form-group">
                        <label for="cMainColor">대표색</label>
                        <div class="d-flex align-items-center">
                            <input type="color" id="cMainColorPicker" value="<?= $cMainColor ?>" style="width:50px;height:38px;border:0;padding:0;">
                            <input type="text" id="cMainColor" name="cMainColor" class="form-control ml-2" style="max-width:120px;"
                                   value="<?= $cMainColor ?>" pattern="#[0-9a-fA-F]{6}" required>
                        </div>
                        <small class="form-text text-muted">버튼·카드 테두리·선택된 메뉴 색상</small>
                    </div>

                    <hr>
                    <h5 class="mb-3">메일</h5>

                    <div class="form-group">
                        <label for="emMailUse">사내 메일 사용</label>
                        <select id="emMailUse" name="emMailUse" class="form-control" style="max-width:160px;">
                            <option value="N" <?= ($setting['emMailUse'] ?? 'N') != 'Y' ? 'selected' : '' ?>>사용 안 함</option>
                            <option value="Y" <?= ($setting['emMailUse'] ?? 'N') == 'Y' ? 'selected' : '' ?>>사용</option>
                        </select>
                        <small class="form-text text-muted">직원 등록·사용 중지는 1분 안에 메일 계정에 반영됩니다.</small>
                    </div>

                    <div class="form-group">
                        <label for="cMailDomain">메일 도메인</label>
                        <input type="text" id="cMailDomain" name="cMailDomain" class="form-control" maxlength="100" placeholder="example.com"
                               value="<?= C::h($setting['cMailDomain'] ?? '') ?>">
                        <small class="form-text text-muted">메일 주소는 아이디@도메인 이 됩니다.</small>
                    </div>

                    <div class="form-group">
                        <label for="cWebmailUrl">웹메일 주소</label>
                        <input type="text" id="cWebmailUrl" name="cWebmailUrl" class="form-control" maxlength="200" placeholder="https://mail.example.com"
                               value="<?= C::h($setting['cWebmailUrl'] ?? '') ?>">
                        <small class="form-text text-muted">https:// 로 시작해야 합니다.</small>
                    </div>
                </div>

                <div class="card-footer text-right">
                    <button type="submit" class="btn btn-main">저장</button>
                </div>
            </form>
        </div>

        <?php if (($setting['emMailUse'] ?? 'N') == 'Y') { ?>
        <div class="card card-outline card-main">
            <form action="/admin/mailBulkCreate" method="post" onsubmit="return confirm('사용 중인 모든 직원의 메일 계정 생성을 요청할까요?');">
                <input type="hidden" name="_token" value="<?= C::h($cCsrfToken) ?>">
                <div class="card-body">
                    <h5>메일 계정 일괄 생성</h5>
                    <p class="text-muted mb-0">이미 있는 계정은 건너뜁니다. 직원 등록·사용 중지는 1분 안에 메일 계정에 반영됩니다.</p>
                </div>
                <div class="card-footer text-right">
                    <button type="submit" class="btn btn-main">메일 계정 일괄 생성</button>
                </div>
            </form>
        </div>
        <?php } ?>
    </div>
</div>

<script>
// 색상 선택기 ↔ 입력칸 동기화 (jQuery 는 bottom 에서 로드되므로 순수 JS)
document.getElementById('cMainColorPicker').addEventListener('input', function () {
    document.getElementById('cMainColor').value = this.value;
});
document.getElementById('cMainColor').addEventListener('input', function () {
    if (/^#[0-9a-fA-F]{6}$/.test(this.value)) {
        document.getElementById('cMainColorPicker').value = this.value;
    }
});
</script>
