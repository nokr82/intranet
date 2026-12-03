<?php
/**
 * 설치 마법사 화면 (단계별 내용을 하나의 틀에)
 * 사용 변수 : $cStep (token / db / site), $cCsrfToken
 *   token : $aCheck(환경 점검), $bAuth(토큰 통과), $bHasToken
 *   db    : $aDb(기본값), $bFromEnv
 *   site  : $bUsedData(기존 데이터 DB)
 */
use App\func\CommonClass As C;

$cStep = isset($cStep) && in_array($cStep, [ 'token', 'db', 'site' ], true) ? $cStep : 'token';
$aStep = [ 'token' => '환경 점검', 'db' => 'DB 연결', 'site' => '회사·관리자' ];
$nNow  = array_search( $cStep, array_keys($aStep) );

$aIcon = [ 'ok' => '<i class="fas fa-check-circle text-success"></i>', 'warn' => '<i class="fas fa-exclamation-circle text-warning"></i>', 'fail' => '<i class="fas fa-times-circle text-danger"></i>' ];
?>
<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>인트라넷 설치</title>
    <link rel="stylesheet" href="/plugins/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="/plugins/adminlte/adminlte.min.css">
    <link rel="stylesheet" href="/css/intranet.css?v=6">
    <style>
        :root { --main-color: #2563eb; --main-rgb: 37,99,235; }
        body { background: var(--bg); }
        .install-wrap { max-width: 620px; margin: 48px auto; padding: 0 16px; }
        .install-steps { display: flex; gap: 8px; margin-bottom: 16px; }
        .install-steps div { flex: 1; font-size: 13px; color: var(--muted); border-top: 3px solid var(--line); padding-top: 6px; }
        .install-steps div.done { color: var(--ink); border-top-color: rgba(var(--main-rgb), .45); }
        .install-steps div.now { color: var(--main-color); font-weight: 700; border-top-color: var(--main-color); }
        .check-row { display: flex; align-items: center; padding: 7px 0; border-bottom: 1px solid #eef0f3; }
        .check-row:last-child { border-bottom: 0; }
        .card { overflow: hidden; }
        .check-row .ic { width: 26px; }
        .check-row .nm { width: 150px; font-weight: 600; }
    </style>
</head>
<body>
<div class="install-wrap">
    <h1 class="h4 font-weight-bold mb-3">인트라넷 설치</h1>

    <!-- 진행 단계 -->
    <div class="install-steps">
        <?php $i = 0; foreach ($aStep As $cKey => $cName) { ?>
            <div class="<?= $i < $nNow ? 'done' : ($i == $nNow ? 'now' : '') ?>"><?= $i + 1 ?>. <?= $cName ?></div>
        <?php $i++; } ?>
    </div>

<?php if ($cStep == 'token') {
    $bFail = false;
    foreach ($aCheck As $aRow) { if ($aRow[1] == 'fail') { $bFail = true; } }
?>
    <div class="card">
        <div class="card-header"><h3 class="card-title">서버 환경</h3></div>
        <div class="card-body py-2">
            <?php foreach ($aCheck As $aRow) { ?>
            <div class="check-row small">
                <span class="ic"><?= $aIcon[$aRow[1]] ?></span>
                <span class="nm"><?= C::h($aRow[0]) ?></span>
                <span class="text-muted"><?= C::h($aRow[2]) ?></span>
            </div>
            <?php } ?>
        </div>
        <?php if ($bFail) { ?>
        <div class="card-footer small text-danger">빨간 항목을 해결한 뒤 새로고침하세요. 노란 항목은 설치는 되지만 일부 기능이 제한됩니다.</div>
        <?php } ?>
    </div>

    <div class="card">
        <div class="card-header"><h3 class="card-title">설치 토큰</h3></div>
        <?php if ($bAuth) { ?>
            <div class="card-body">
                <p class="mb-0"><i class="fas fa-check-circle text-success mr-1"></i>토큰을 확인했습니다.</p>
            </div>
            <div class="card-footer text-right">
                <a href="/install/db" class="btn btn-main <?= $bFail ? 'disabled' : '' ?>">다음 : DB 연결</a>
            </div>
        <?php } else { ?>
            <form action="/install/tokenProc" method="post" autocomplete="off">
                <input type="hidden" name="_token" value="<?= C::h($cCsrfToken) ?>">
                <div class="card-body">
                    <p class="small text-muted">
                        다른 사람이 먼저 설치하지 못하도록 서버 관리자만 아는 토큰을 확인합니다.<br>
                        Docker : <code>docker compose logs app</code> 에 출력된 "설치 토큰"<br>
                        그 외 : 서버의 <code>config/install.token</code> 파일 내용
                    </p>
                    <?php if (!$bHasToken) { ?>
                        <p class="small text-danger mb-2">config 폴더에 쓸 수 없어 토큰을 만들지 못했습니다. 폴더 권한을 먼저 확인하세요.</p>
                    <?php } ?>
                    <input type="text" name="cToken" class="form-control" placeholder="설치 토큰 32자리" maxlength="64" required autofocus>
                </div>
                <div class="card-footer text-right">
                    <button type="submit" class="btn btn-main">확인</button>
                </div>
            </form>
        <?php } ?>
    </div>

<?php } elseif ($cStep == 'db') { ?>
    <div class="card">
        <form action="/install/dbProc" method="post" autocomplete="off">
            <input type="hidden" name="_token" value="<?= C::h($cCsrfToken) ?>">
            <div class="card-header"><h3 class="card-title">DB 연결</h3></div>
            <div class="card-body">
                <?php if ($bFromEnv) { ?>
                    <p class="small text-muted">Docker 설정 값으로 미리 채웠습니다. 그대로 진행하면 됩니다.</p>
                <?php } else { ?>
                    <p class="small text-muted">미리 만들어 둔 빈 DB 와 계정 정보를 입력하세요.</p>
                <?php } ?>
                <div class="form-row">
                    <div class="form-group col-8">
                        <label for="cHost">호스트</label>
                        <input type="text" id="cHost" name="cHost" class="form-control" required value="<?= C::h($aDb['cHost']) ?>">
                    </div>
                    <div class="form-group col-4">
                        <label for="cPort">포트</label>
                        <input type="text" id="cPort" name="cPort" class="form-control" required value="<?= C::h($aDb['cPort']) ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label for="cDbName">DB 이름</label>
                    <input type="text" id="cDbName" name="cDbName" class="form-control" required value="<?= C::h($aDb['cDbName']) ?>">
                </div>
                <div class="form-row">
                    <div class="form-group col-6 mb-0">
                        <label for="cUser">계정</label>
                        <input type="text" id="cUser" name="cUser" class="form-control" required value="<?= C::h($aDb['cUser']) ?>">
                    </div>
                    <div class="form-group col-6 mb-0">
                        <label for="cPwd">비밀번호</label>
                        <input type="password" id="cPwd" name="cPwd" class="form-control" value="<?= C::h($aDb['cPwd']) ?>">
                    </div>
                </div>
            </div>
            <div class="card-footer d-flex">
                <a href="/install" class="btn btn-secondary">이전</a>
                <button type="submit" class="btn btn-main ml-auto">연결하고 테이블 만들기</button>
            </div>
        </form>
    </div>

<?php } else { ?>
    <div class="card">
        <form action="/install/siteProc" method="post" enctype="multipart/form-data" autocomplete="off">
            <input type="hidden" name="_token" value="<?= C::h($cCsrfToken) ?>">
            <div class="card-header"><h3 class="card-title">회사·관리자</h3></div>

            <?php if ($bUsedData) { ?>
                <div class="card-body">
                    <p class="mb-1"><i class="fas fa-database text-muted mr-1"></i><b>이미 사용 중인 DB 입니다.</b></p>
                    <p class="small text-muted mb-0">회사 설정과 계정은 그대로 두고 설치만 마무리합니다. 기존 관리자 계정으로 로그인하세요.</p>
                </div>
                <div class="card-footer text-right">
                    <button type="submit" class="btn btn-main">설치 마치기</button>
                </div>
            <?php } else { ?>
                <div class="card-body">
                    <div class="form-row">
                        <div class="form-group col-8">
                            <label for="cCompanyName">회사명</label>
                            <input type="text" id="cCompanyName" name="cCompanyName" class="form-control" maxlength="50" required>
                        </div>
                        <div class="form-group col-4">
                            <label for="cMainColor">대표색</label>
                            <input type="color" id="cMainColor" name="cMainColor" class="form-control p-1" value="#2563eb">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="cLogoFile">로고 <span class="text-muted font-weight-normal">(선택, 나중에 회사 설정에서 바꿀 수 있음)</span></label>
                        <input type="file" id="cLogoFile" name="cLogoFile" class="form-control-file" accept=".png,.jpg,.jpeg,.gif,.webp">
                    </div>
                    <hr>
                    <div class="form-row">
                        <div class="form-group col-6">
                            <label for="cUserId">관리자 아이디</label>
                            <input type="text" id="cUserId" name="cUserId" class="form-control" pattern="[a-z0-9_.]{3,30}" maxlength="30" required>
                        </div>
                        <div class="form-group col-6">
                            <label for="cName">관리자 이름</label>
                            <input type="text" id="cName" name="cName" class="form-control" maxlength="50" required>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-6 mb-0">
                            <label for="cPass">비밀번호</label>
                            <input type="password" id="cPass" name="cPass" class="form-control" minlength="8" maxlength="72" required>
                            <small class="form-text text-muted">8자 이상, 영문과 숫자 포함</small>
                        </div>
                        <div class="form-group col-6 mb-0">
                            <label for="cPass2">비밀번호 확인</label>
                            <input type="password" id="cPass2" name="cPass2" class="form-control" minlength="8" maxlength="72" required>
                        </div>
                    </div>
                </div>
                <div class="card-footer d-flex">
                    <a href="/install/db" class="btn btn-secondary">이전</a>
                    <button type="submit" class="btn btn-main ml-auto">설치 마치기</button>
                </div>
            <?php } ?>
        </form>
    </div>
<?php } ?>
</div>
</body>
</html>
