/**
 * 업무 상세 모달
 *   TaskModal.open( nIdx )            기존 업무 열기
 *   TaskModal.openNew( nProjectIdx )  새 업무 (0 = 개인 할 일)
 * 저장·삭제 후 document 에 'task:changed' 이벤트 발생 → 각 화면이 받아서 새로고침
 * 주소의 ?nOpen=N 이 있으면 로드 시 자동으로 연다
 * 사용자 입력 글자는 항상 .text() / .val() 로만 넣는다 (HTML 해석 금지)
 */
var TaskModal = (function ($) {
    var $modal, $form;
    var oState = { bEdit: false, bMove: false, bDelete: false, bAttach: false, nIdx: 0 };
    var bFileDirty = false;     // 첨부 변경 → 모달을 닫을 때 화면 새로고침

    function pad(n) { return (n < 10 ? '0' : '') + n; }

    // 'Y-m-d H:i:s' → 'm/d H:i'
    function shortDate(cDate) {
        var a = String(cDate || '').match(/^\d{4}-(\d{2})-(\d{2}) (\d{2}):(\d{2})/);
        return a ? a[1] + '/' + a[2] + ' ' + a[3] + ':' + a[4] : '';
    }

    function fail() { alert('처리 중 오류가 발생했습니다.'); }

    function changed() { $(document).trigger('task:changed'); }

    // 담당자 선택 칸 + 알림 대상 체크 목록 채우기
    function fillCandidates(aCandidate, nAssignIdx, cAssignName, aNotify) {
        var $sel = $('#taskAssign').empty();
        $sel.append($('<option>').val(0).text('미지정'));

        var bFound = (nAssignIdx == 0);
        $.each(aCandidate, function (i, o) {
            if (o.nIdx == nAssignIdx) { bFound = true; }
            $sel.append($('<option>').val(o.nIdx).text(o.cName + (o.cPosition ? ' ' + o.cPosition : '') + (o.cDeptName ? ' (' + o.cDeptName + ')' : '')));
        });
        // 후보에서 빠진 현재 담당자(퇴사 등)도 그대로 보여 줌
        if (!bFound) { $sel.append($('<option>').val(nAssignIdx).text(cAssignName || '(알 수 없음)')); }
        $sel.val(nAssignIdx);

        var $list = $('#taskNotifyList').empty();
        $.each(aCandidate, function (i, o) {
            var sId = 'taskNotify_' + o.nIdx;
            var $wrap = $('<div class="custom-control custom-checkbox d-inline-block mr-3">');
            $wrap.append($('<input type="checkbox" class="custom-control-input task-notify">').attr('id', sId).val(o.nIdx)
                .prop('checked', $.inArray(o.nIdx, aNotify) !== -1 || $.inArray(String(o.nIdx), aNotify) !== -1));
            $wrap.append($('<label class="custom-control-label">').attr('for', sId).text(o.cName));
            $list.append($wrap);
        });
        if (aCandidate.length == 0) { $list.append($('<span class="text-muted small">').text('선택할 수 있는 사람이 없습니다.')); }
    }

    // 댓글 목록 그리기
    function renderComments(aComment) {
        var $ul = $('#taskCommentList').empty();
        $('#taskCommentCnt').text(aComment.length);

        $.each(aComment, function (i, o) {
            var $li = $('<li class="mb-2 task-comment">').attr('data-idx', o.nIdx);
            var $head = $('<div class="small">');
            $head.append($('<strong>').text(o.cName + (o.cPosition ? ' ' + o.cPosition : '')));
            $head.append($('<span class="text-muted ml-2">').text(shortDate(o.dtDate)));
            if (o.bDelete) {
                $head.append($('<a href="#" class="text-danger ml-2 task-comment-del">').text('삭제'));
            }
            $li.append($head);
            $li.append($('<div>').css('white-space', 'pre-wrap').text(o.txContent));
            $ul.append($li);
        });
    }

    // 파일 크기 표기
    function fileSize(n) {
        if (n >= 1048576) { return (n / 1048576).toFixed(1) + 'MB'; }
        if (n >= 1024) { return Math.round(n / 1024) + 'KB'; }
        return n + 'B';
    }

    // 첨부 목록 그리기 (파일명은 .text() 로만)
    function renderFiles(aFile) {
        var $ul = $('#taskFileList').empty();
        $('#taskFileCnt').text(aFile.length);

        $.each(aFile, function (i, o) {
            var $li = $('<li class="mb-1 task-file">').attr('data-idx', o.nIdx);
            $li.append($('<i class="fas fa-paperclip text-muted mr-1">'));
            $li.append($('<a>').attr('href', '/task/download?nIdx=' + encodeURIComponent(o.nIdx)).text(o.cOrgName));
            $li.append($('<span class="text-muted small ml-2">').text(fileSize(o.nSize)));
            if (o.bDelete) {
                $li.append($('<a href="#" class="text-danger small ml-2 task-file-del">').text('삭제'));
            }
            $ul.append($li);
        });
    }

    // 파일 선택 즉시 업로드
    function uploadFiles() {
        var oInput = $('#taskFileInput')[0];
        if (!oInput.files || oInput.files.length == 0) { return; }

        var oData = new FormData();
        oData.append('nTaskIdx', $('#taskIdx').val());
        $.each(oInput.files, function (i, oFile) { oData.append('aFile[]', oFile); });

        $('#btnTaskFile').prop('disabled', true);
        $('#taskFileMsg').text('올리는 중...');
        $.ajax({ url: '/task/fileUpload', type: 'POST', data: oData, processData: false, contentType: false, dataType: 'json' }).done(function (oRes) {
            if (oRes.result) { renderFiles(oRes.aFile); bFileDirty = true; }
            else { alert(oRes.msg); }
        }).fail(fail).always(function () {
            $('#btnTaskFile').prop('disabled', false);
            $('#taskFileMsg').text('');
            $('#taskFileInput').val('');
        });
    }

    // 권한에 맞게 입력 칸 잠금 (댓글 입력은 볼 수 있으면 항상 가능하므로 제외)
    function applyPermission(bNew, bProject) {
        var bEdit = oState.bEdit;
        $form.find('input[type=text], input[type=date], textarea, #taskPriority, #taskAssign, #taskShare, .task-notify').not('#taskCommentInput').prop('disabled', !bEdit);
        $('#taskStatus').prop('disabled', !(bEdit ? oState.bMove || bNew : oState.bMove));
        $('#btnTaskSave').toggle(bEdit || oState.bMove);
        $('#btnTaskDelete').toggle(!bNew && oState.bDelete);
        $('#taskAssignBox').toggle(bProject);
        $('#taskShareBox').toggle(!bProject);
        $('#taskNotifyBox').toggle(bEdit);
        $('#taskCommentBox').toggle(!bNew);
        $('#taskFileNew').toggle(bNew);
        $('#taskFileAdd').toggle(!bNew && oState.bAttach);
    }

    function resetForm() {
        $form[0].reset();
        $('#taskIdx').val(0);
        $('#taskProjectIdx').val(0);
        $('#taskCommentList').empty();
        $('#taskCommentInput').val('');
        $('#taskFileList').empty();
        $('#taskFileCnt').text(0);
        $('#taskFileInput').val('');
        bFileDirty = false;
        $('#taskProjectName').text('');
    }

    // 새 업무
    function openNew(nProjectIdx) {
        nProjectIdx = parseInt(nProjectIdx, 10) || 0;
        $.get('/task/memberList', { nProjectIdx: nProjectIdx }, null, 'json').done(function (oRes) {
            if (!oRes.result) { alert(oRes.msg); return; }

            resetForm();
            oState = { bEdit: true, bMove: true, bDelete: false, nIdx: 0 };
            $('#taskProjectIdx').val(nProjectIdx);
            $('#taskModalTitle').text('새 업무');
            $('#taskProjectName').text(nProjectIdx > 0 ? '프로젝트 : ' + oRes.cProjectName : '개인 할 일');
            fillCandidates(oRes.aCandidate, 0, '', []);
            applyPermission(true, nProjectIdx > 0);
            $modal.modal('show');
        }).fail(fail);
    }

    // 기존 업무
    function open(nIdx) {
        nIdx = parseInt(nIdx, 10) || 0;
        if (nIdx < 1) { return; }

        $.get('/task/get', { nIdx: nIdx }, null, 'json').done(function (oRes) {
            if (!oRes.result) { alert(oRes.msg); return; }

            var o = oRes.aTask;
            resetForm();
            oState = { bEdit: oRes.bEdit, bMove: oRes.bMove, bDelete: oRes.bDelete, bAttach: oRes.bAttach, nIdx: o.nIdx };

            $('#taskIdx').val(o.nIdx);
            $('#taskProjectIdx').val(o.nProjectIdx);
            $('#taskModalTitle').text(oRes.bEdit ? '업무 수정' : '업무 보기');
            $('#taskProjectName').text(o.nProjectIdx > 0 ? '프로젝트 : ' + o.cProjectName : '개인 할 일');
            $('#taskTitle').val(o.cTitle);
            $('#taskContent').val(o.txContent);
            $('#taskStatus').val(o.emStatus);
            $('#taskPriority').val(o.emPriority);
            $('#taskDue').val(o.dDue);
            $('#taskShare').prop('checked', o.emShare == 'Y');
            fillCandidates(oRes.aCandidate, o.nAssignIdx, o.cAssignName, oRes.aNotify);
            renderComments(oRes.aComment);
            renderFiles(oRes.aFile);
            applyPermission(false, o.nProjectIdx > 0);
            $modal.modal('show');
        }).fail(fail);
    }

    function save(e) {
        e.preventDefault();
        var aData = [
            { name: 'nIdx',        value: $('#taskIdx').val() },
            { name: 'nProjectIdx', value: $('#taskProjectIdx').val() },
            { name: 'cTitle',      value: $.trim($('#taskTitle').val()) },
            { name: 'txContent',   value: $('#taskContent').val() },
            { name: 'emStatus',    value: $('#taskStatus').val() },
            { name: 'emPriority',  value: $('#taskPriority').val() },
            { name: 'dDue',        value: $('#taskDue').val() },
            { name: 'nAssignIdx',  value: $('#taskAssign').val() || 0 },
            { name: 'emShare',     value: $('#taskShare').is(':checked') ? 'Y' : 'N' }
        ];
        $('.task-notify:checked').each(function () { aData.push({ name: 'aNotify[]', value: this.value }); });

        $('#btnTaskSave').prop('disabled', true);
        $.post('/task/saveProc', $.param(aData), null, 'json').done(function (oRes) {
            if (oRes.result) { bFileDirty = false; $modal.modal('hide'); changed(); }
            else { alert(oRes.msg); }
        }).fail(fail).always(function () { $('#btnTaskSave').prop('disabled', false); });
    }

    function remove() {
        if (!confirm('이 업무를 삭제할까요?')) { return; }
        $.post('/task/deleteProc', { nIdx: $('#taskIdx').val() }, null, 'json').done(function (oRes) {
            if (oRes.result) { bFileDirty = false; $modal.modal('hide'); changed(); }
            else { alert(oRes.msg); }
        }).fail(fail);
    }

    function addComment() {
        var cText = $.trim($('#taskCommentInput').val());
        if (cText === '') { return; }
        $('#btnTaskComment').prop('disabled', true);
        $.post('/task/commentProc', { nTaskIdx: $('#taskIdx').val(), txContent: cText }, null, 'json').done(function (oRes) {
            if (oRes.result) { $('#taskCommentInput').val(''); renderComments(oRes.aComment); }
            else { alert(oRes.msg); }
        }).fail(fail).always(function () { $('#btnTaskComment').prop('disabled', false); });
    }

    $(function () {
        $modal = $('#taskModal');
        $form  = $('#taskForm');
        if ($modal.length == 0) { return; }

        $form.on('submit', save);
        $modal.on('hidden.bs.modal', function () { if (bFileDirty) { bFileDirty = false; changed(); } });
        $('#btnTaskDelete').on('click', remove);
        $('#btnTaskComment').on('click', addComment);
        $('#taskCommentInput').on('keydown', function (e) {
            if (e.which == 13) { e.preventDefault(); addComment(); }
        });
        $('#btnTaskFile').on('click', function () { $('#taskFileInput').trigger('click'); });
        $('#taskFileInput').on('change', uploadFiles);
        $('#taskFileList').on('click', '.task-file-del', function (e) {
            e.preventDefault();
            if (!confirm('첨부 파일을 삭제할까요?')) { return; }
            $.post('/task/fileDelete', { nIdx: $(this).closest('.task-file').data('idx') }, null, 'json').done(function (oRes) {
                if (oRes.result) { renderFiles(oRes.aFile); bFileDirty = true; }
                else { alert(oRes.msg); }
            }).fail(fail);
        });
        $('#taskCommentList').on('click', '.task-comment-del', function (e) {
            e.preventDefault();
            if (!confirm('댓글을 삭제할까요?')) { return; }
            $.post('/task/commentDeleteProc', { nIdx: $(this).closest('.task-comment').data('idx') }, null, 'json').done(function (oRes) {
                if (oRes.result) { renderComments(oRes.aComment); }
                else { alert(oRes.msg); }
            }).fail(fail);
        });

        // 주소에 nOpen 이 있으면 자동으로 열기
        var aMatch = location.search.match(/[?&]nOpen=(\d+)/);
        if (aMatch) { open(aMatch[1]); }
    });

    return { open: open, openNew: openNew };
})(jQuery);
