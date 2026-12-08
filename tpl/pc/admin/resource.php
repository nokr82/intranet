<?php
/**
 * 관리자 > 자원 관리 (회의실·공용 장비 : 목록에서 바로 수정, 아래에서 추가)
 * 사용 변수 : $aResourceList, $aTypeName
 */
use App\func\CommonClass As C;

// 예약 표시 색 (캘린더 색상 목록과 같음)
$aColorList = [ '#3b82f6' => '파랑', '#16a34a' => '초록', '#dc2626' => '빨강', '#f59e0b' => '주황', '#8b5cf6' => '보라', '#0891b2' => '청록', '#6b7280' => '회색' ];

// 색 선택 상자
$fnColor = function ( String $cFormId, String $cValue ) use ( $aColorList ) {
    $cHtml = '<select name="cColor" '.($cFormId !== '' ? 'form="'.$cFormId.'" ' : '').'class="form-control form-control-sm">';
    // 목록에 없는 색(직접 넣은 값)도 그대로 유지
    if ($cValue !== '' && !isset($aColorList[$cValue])) {
        $cHtml .= '<option value="'.C::h($cValue).'" selected>'.C::h($cValue).'</option>';
    }
    foreach ($aColorList As $cVal => $cName) {
        $cHtml .= '<option value="'.$cVal.'" style="color:'.$cVal.';"'.($cVal == $cValue ? ' selected' : '').'>■ '.$cName.'</option>';
    }
    return $cHtml.'</select>';
};
?>
<div class="row">
    <div class="col-12">
        <div class="card card-outline card-main">
            <div class="card-body p-0 table-responsive">
                <table class="table table-sm mb-0 text-nowrap">
                    <thead>
                        <tr>
                            <th style="width:80px;">정렬</th>
                            <th style="width:110px;">종류</th>
                            <th style="width:200px;">이름</th>
                            <th>설명 (위치, 수용 인원 등)</th>
                            <th style="width:110px;">색</th>
                            <th style="width:100px;">상태</th>
                            <th style="width:130px;"></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($aResourceList As $aRes) { $cFormId = 'resForm'.intval($aRes['nIdx']); ?>
                        <tr class="<?= $aRes['emUse'] == 'N' ? 'text-muted' : '' ?>">
                            <!-- 행마다 form 을 따로 둠 (form 속성으로 칸들을 연결) -->
                            <td>
                                <form id="<?= $cFormId ?>" action="/admin/resourceProc" method="post">
                                    <input type="hidden" name="_token" value="<?= C::h($cCsrfToken) ?>">
                                    <input type="hidden" name="nIdx" value="<?= intval($aRes['nIdx']) ?>">
                                </form>
                                <input type="number" name="nSort" form="<?= $cFormId ?>" class="form-control form-control-sm" value="<?= intval($aRes['nSort']) ?>">
                            </td>
                            <td>
                                <select name="emType" form="<?= $cFormId ?>" class="form-control form-control-sm">
                                    <?php foreach ($aTypeName As $cType => $cName) { ?>
                                    <option value="<?= $cType ?>" <?= $aRes['emType'] == $cType ? 'selected' : '' ?>><?= $cName ?></option>
                                    <?php } ?>
                                </select>
                            </td>
                            <td><input type="text" name="cName" form="<?= $cFormId ?>" class="form-control form-control-sm" maxlength="50" required value="<?= C::h($aRes['cName']) ?>"></td>
                            <td><input type="text" name="cDesc" form="<?= $cFormId ?>" class="form-control form-control-sm" maxlength="200" value="<?= C::h($aRes['cDesc']) ?>"></td>
                            <td><?= $fnColor( $cFormId, (string)$aRes['cColor'] ) ?></td>
                            <td>
                                <select name="emUse" form="<?= $cFormId ?>" class="form-control form-control-sm">
                                    <option value="Y" <?= $aRes['emUse'] == 'Y' ? 'selected' : '' ?>>사용</option>
                                    <option value="N" <?= $aRes['emUse'] == 'N' ? 'selected' : '' ?>>중지</option>
                                </select>
                            </td>
                            <td>
                                <button type="submit" form="<?= $cFormId ?>" class="btn btn-sm btn-outline-secondary">저장</button>
                                <!-- 같은 form(토큰·번호)을 삭제 주소로 보냄. 저장 버튼 뒤에 두어 Enter 는 저장 -->
                                <button type="submit" form="<?= $cFormId ?>" formaction="/admin/resourceDelete" formnovalidate class="btn btn-sm btn-outline-danger"
                                        onclick="return confirm('이 자원을 삭제할까요? 되돌릴 수 없고, 지난 예약 기록도 화면에서 볼 수 없게 됩니다.');">삭제</button>
                            </td>
                        </tr>
                    <?php } ?>
                    <?php if (COUNT($aResourceList) == 0) { ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">등록된 자원이 없습니다. 아래에서 회의실이나 장비를 추가해 주세요.</td></tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>

            <div class="card-footer">
                <form action="/admin/resourceProc" method="post" class="form-inline">
                    <input type="hidden" name="_token" value="<?= C::h($cCsrfToken) ?>">
                    <input type="number" name="nSort" class="form-control form-control-sm mr-2 mb-1" style="width:80px;" placeholder="정렬" value="<?= COUNT($aResourceList) + 1 ?>">
                    <select name="emType" class="form-control form-control-sm mr-2 mb-1">
                        <?php foreach ($aTypeName As $cType => $cName) { ?>
                        <option value="<?= $cType ?>"><?= $cName ?></option>
                        <?php } ?>
                    </select>
                    <input type="text" name="cName" class="form-control form-control-sm mr-2 mb-1" maxlength="50" placeholder="이름 (예: 대회의실)" required>
                    <input type="text" name="cDesc" class="form-control form-control-sm mr-2 mb-1" style="width:260px;" maxlength="200" placeholder="설명 (예: 3층 · 12인)">
                    <div class="mr-2 mb-1"><?= $fnColor( '', '#3b82f6' ) ?></div>
                    <button type="submit" class="btn btn-sm btn-main mb-1">자원 추가</button>
                </form>
                <small class="text-muted">
                    정렬 숫자가 작을수록 앞에 표시됩니다. 더 이상 쓰지 않는 자원은 "중지"로 바꾸면 예약 화면에서 빠지고 지난 예약 기록은 남습니다.
                    "삭제"는 되돌릴 수 없습니다. 앞으로 남은 예약이 있는 자원은 중지하거나 삭제할 수 없습니다.
                </small>
            </div>
        </div>
    </div>
</div>
