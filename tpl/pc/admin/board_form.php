<?php
/**
 * 관리자 > 게시판 만들기·수정
 * 사용 변수 : $aBoard (수정 대상, 새로 만들면 빈 배열), $aDeptList
 */
use App\func\CommonClass As C;

$bEdit = is_array($aBoard) && COUNT($aBoard) > 0;
$aVal  = $bEdit ? $aBoard : [
    'nIdx' => 0, 'cName' => '', 'cDesc' => '', 'nDeptIdx' => 0, 'emWriteLevel' => 'ALL',
    'emComment' => 'Y', 'emFile' => 'Y', 'nSort' => 0, 'emUse' => 'Y',
];

// 라디오 버튼 출력 도우미
$fnRadio = function ($cName, $aOpt, $cNow) {
    $cHtml = '';
    foreach ($aOpt As $cVal => $cLabel) {
        $cId = $cName.'_'.$cVal;
        $cHtml .= '<div class="custom-control custom-radio custom-control-inline">'
                . '<input type="radio" id="'.$cId.'" name="'.$cName.'" value="'.$cVal.'" class="custom-control-input" '.($cNow == $cVal ? 'checked' : '').'>'
                . '<label class="custom-control-label" for="'.$cId.'">'.$cLabel.'</label></div>';
    }
    return $cHtml;
};
?>
<div class="row">
    <div class="col-lg-8">
        <div class="card card-outline card-main">
            <form action="/admin/boardProc" method="post">
                <input type="hidden" name="_token" value="<?= C::h($cCsrfToken) ?>">
                <input type="hidden" name="nIdx" value="<?= intval($aVal['nIdx']) ?>">

                <div class="card-body">
                    <div class="form-row">
                        <div class="form-group col-md-8">
                            <label for="cName">게시판 이름</label>
                            <input type="text" id="cName" name="cName" class="form-control" maxlength="50" required value="<?= C::h($aVal['cName']) ?>" placeholder="예) 공지사항, 자유게시판, 개발팀 자료실">
                        </div>
                        <div class="form-group col-md-4">
                            <label for="nSort">메뉴 정렬</label>
                            <input type="number" id="nSort" name="nSort" class="form-control" value="<?= intval($aVal['nSort']) ?>">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="cDesc">설명 <small class="text-muted">(선택)</small></label>
                        <input type="text" id="cDesc" name="cDesc" class="form-control" maxlength="200" value="<?= C::h($aVal['cDesc']) ?>">
                    </div>

                    <div class="form-group">
                        <label for="nDeptIdx">공개 범위</label>
                        <select id="nDeptIdx" name="nDeptIdx" class="form-control">
                            <option value="0">전체 직원</option>
                            <?php foreach ($aDeptList As $aDept) { ?>
                            <option value="<?= intval($aDept['nIdx']) ?>" <?= $aVal['nDeptIdx'] == $aDept['nIdx'] ? 'selected' : '' ?>><?= C::h($aDept['cName']) ?> 만</option>
                            <?php } ?>
                        </select>
                        <small class="form-text text-muted">부서를 고르면 그 부서 직원과 관리자만 메뉴에 보이고 글을 읽을 수 있습니다.</small>
                    </div>

                    <div class="form-group">
                        <label class="d-block">글쓰기 권한</label>
                        <?= $fnRadio( 'emWriteLevel', [ 'ALL' => '읽을 수 있는 사람 모두', 'ADMIN' => '관리자만 (공지사항용)' ], $aVal['emWriteLevel'] ) ?>
                    </div>

                    <div class="form-row">
                        <div class="form-group col-md-4">
                            <label class="d-block">댓글</label>
                            <?= $fnRadio( 'emComment', [ 'Y' => '사용', 'N' => '안 함' ], $aVal['emComment'] ) ?>
                        </div>
                        <div class="form-group col-md-4">
                            <label class="d-block">첨부파일</label>
                            <?= $fnRadio( 'emFile', [ 'Y' => '사용', 'N' => '안 함' ], $aVal['emFile'] ) ?>
                        </div>
                        <div class="form-group col-md-4">
                            <label class="d-block">상태</label>
                            <?= $fnRadio( 'emUse', [ 'Y' => '사용', 'N' => '사용 안 함' ], $aVal['emUse'] ) ?>
                        </div>
                    </div>
                </div>

                <div class="card-footer d-flex">
                    <a href="/admin/board" class="btn btn-secondary">목록</a>
                    <button type="submit" class="btn btn-main ml-auto"><?= $bEdit ? '저장' : '만들기' ?></button>
                </div>
            </form>
        </div>
    </div>
</div>
