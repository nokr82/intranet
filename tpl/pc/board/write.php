<?php
/**
 * 게시판 > 글쓰기·수정
 * 사용 변수 : $aBoard, $aPost (수정이면 글, 새 글이면 빈 배열), $aFiles, $bIsAdmin, $aConf (site 설정), $aPollForm (투표 칸, null 이면 숨김)
 */
use App\func\CommonClass As C;

$bEdit   = is_array($aPost) && COUNT($aPost) > 0;
$oCommon = new C();
?>
<form action="/board/writeProc" method="post" enctype="multipart/form-data" id="writeForm">
    <input type="hidden" name="_token" value="<?= C::h($cCsrfToken) ?>">
    <input type="hidden" name="nBoardIdx" value="<?= intval($aBoard['nIdx']) ?>">
    <input type="hidden" name="nIdx" value="<?= $bEdit ? intval($aPost['nIdx']) : 0 ?>">

    <div class="card card-outline card-main">
        <div class="card-body">
            <div class="form-group">
                <input type="text" name="cTitle" class="form-control form-control-lg" maxlength="200" required placeholder="제목"
                       value="<?= $bEdit ? C::h($aPost['cTitle']) : '' ?>">
            </div>

            <?php if ($bIsAdmin) { ?>
            <div class="custom-control custom-checkbox mb-2">
                <input type="checkbox" class="custom-control-input" id="emNotice" name="emNotice" value="Y" <?= $bEdit && $aPost['emNotice'] == 'Y' ? 'checked' : '' ?>>
                <label class="custom-control-label" for="emNotice">목록 맨 위에 고정 (공지)</label>
            </div>
            <?php } ?>

            <!-- 에디터 : 저장 시 서버에서 HTMLPurifier 로 정제 -->
            <textarea name="txContent" id="txContent"><?= $bEdit ? C::h($aPost['txContent']) : '' ?></textarea>

            <?php if ($aPollForm !== null) { echo $this->views( 'pc/board/inc/poll_form', [ 'aPollForm' => $aPollForm ] ); } ?>

            <?php if ($aBoard['emFile'] == 'Y') { ?>
            <div class="form-group mt-3 mb-0">
                <label>첨부파일 <small class="text-muted">(최대 <?= intval($aConf['nFileMaxCnt']) ?>개, 1개당 <?= round($aConf['nFileMaxSize'] / 1048576) ?>MB)</small></label>

                <?php foreach ($aFiles As $aFile) { ?>
                <div class="custom-control custom-checkbox small">
                    <input type="checkbox" class="custom-control-input" id="fileDel<?= intval($aFile['nIdx']) ?>" name="aFileDel[]" value="<?= intval($aFile['nIdx']) ?>">
                    <label class="custom-control-label" for="fileDel<?= intval($aFile['nIdx']) ?>">
                        <?= C::h($aFile['cOrgName']) ?> <span class="text-muted">(<?= $oCommon->getFileConvert( intval($aFile['nSize']) ) ?>)</span>
                        <span class="text-danger">- 체크하면 삭제</span>
                    </label>
                </div>
                <?php } ?>

                <input type="file" name="aFile[]" id="aFile" class="form-control-file mt-1" multiple>
                <small class="form-text text-muted" id="fileInfo"></small>
            </div>
            <?php } ?>
        </div>

        <div class="card-footer d-flex">
            <a href="<?= $bEdit ? '/board/view?nIdx='.intval($aPost['nIdx']) : '/board/list?nBoardIdx='.intval($aBoard['nIdx']) ?>" class="btn btn-secondary">취소</a>
            <button type="submit" class="btn btn-main ml-auto" id="btnSave"><?= $bEdit ? '수정' : '등록' ?></button>
        </div>
    </div>
</form>

<script>
// jQuery·Summernote 는 bottom 에서 로드되므로 DOMContentLoaded 이후 실행
document.addEventListener('DOMContentLoaded', function () {
    var nFileMaxSize = <?= intval($aConf['nFileMaxSize']) ?>;
    var nFileMaxCnt  = <?= intval($aConf['nFileMaxCnt']) ?>;
    var nNowFileCnt  = <?= COUNT($aFiles) ?>;

    $('#txContent').summernote({
        lang: 'ko-KR',
        height: 350,
        placeholder: '내용을 입력하세요',
        toolbar: [
            ['style', ['style']],
            ['font', ['bold', 'italic', 'underline', 'strikethrough', 'clear']],
            ['color', ['color']],
            ['para', ['ul', 'ol', 'paragraph']],
            ['insert', ['table', 'link', 'picture', 'hr']],
            ['view', ['fullscreen', 'help']]
        ],
        callbacks: {
            // 이미지는 본문에 base64 로 넣지 않고 서버에 올린 뒤 주소로 넣음 (DB 용량 폭증 방지)
            onImageUpload: function (aFiles) {
                for (var i = 0; i < aFiles.length; i++) {
                    uploadImage(aFiles[i], $(this));
                }
            }
        }
    });

    function uploadImage(oFile, $editor) {
        var oData = new FormData();
        oData.append('image', oFile);

        $.ajax({
            url: '/board/imageUpload',
            type: 'POST',
            data: oData,
            processData: false,
            contentType: false,
            dataType: 'json'
        }).done(function (oRes) {
            if (oRes.result) {
                $editor.summernote('insertImage', oRes.url);
            } else {
                alert(oRes.msg);
            }
        }).fail(function () {
            alert('이미지 업로드 중 오류가 발생했습니다.');
        });
    }

    // 첨부 미리 검사 (서버에서도 다시 검사함 : 화면 검사는 편의용)
    $('#aFile').on('change', function () {
        var nDel = $('input[name="aFileDel[]"]:checked').length;
        var aErr = [];

        if (nNowFileCnt - nDel + this.files.length > nFileMaxCnt) {
            aErr.push('첨부는 최대 ' + nFileMaxCnt + '개입니다.');
        }
        for (var i = 0; i < this.files.length; i++) {
            if (this.files[i].size > nFileMaxSize) {
                aErr.push(this.files[i].name + ' : 용량 초과');
            }
        }
        if (aErr.length) {
            alert(aErr.join('\n'));
            this.value = '';
        }
    });

    // 투표 칸 : "투표 넣기"를 켰을 때만 입력, 후보는 2~10개
    function togglePoll() {
        var $use = $('#emPollUse');
        if ($use.length) { $('#pollFields').toggle($use.is(':checked')); }
    }
    $('#emPollUse').on('change', togglePoll);
    togglePoll();

    $('#btnPollAdd').on('click', function () {
        if ($('#pollItems .poll-row').length >= 10) { alert('후보는 10개까지입니다.'); return; }
        var $row = $('#pollItems .poll-row').first().clone();
        $row.find('input').val('');
        $('#pollItems').append($row);
        $row.find('input').trigger('focus');
    });
    $('#pollItems').on('click', '.btn-poll-del', function () {
        if ($('#pollItems .poll-row').length <= 2) { $(this).closest('.poll-row').find('input').val(''); return; }
        $(this).closest('.poll-row').remove();
    });

    // 중복 등록 방지
    $('#writeForm').on('submit', function () {
        if ($('#txContent').summernote('isEmpty')) {
            alert('내용을 입력해 주세요.');
            return false;
        }
        $('#btnSave').prop('disabled', true).text('저장 중...');
    });
});
</script>
