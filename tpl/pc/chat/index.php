<?php
/**
 * 메신저 (폴링 방식)
 * 사용 변수 : $nOpenRoomIdx (주소로 지정한 방), $nFileMaxSize, $member
 *
 * 동작
 *   - 방 목록 : 10초마다 새로고침 (안 읽은 수)
 *   - 열린 방 : 2.5초마다 새 메시지 확인 (탭을 안 보고 있으면 10초)
 *   - 읽음 숫자 : 서버가 준 참여자별 "읽은 위치"로 화면에서 계산
 *   - 모든 글자는 .text() 로 넣음 → 메시지에 HTML 을 써도 실행되지 않음
 */
?>
<div class="row chat-wrap">
    <!-- 방 목록 -->
    <div class="col-md-4 mb-3">
        <div class="card card-outline card-main h-100 mb-0">
            <div class="card-header d-flex align-items-center">
                <h3 class="card-title">대화</h3>
                <button type="button" class="btn btn-sm btn-main ml-auto" id="btnNewChat"><i class="fas fa-plus mr-1"></i>새 대화</button>
            </div>
            <div class="card-body p-0 chat-room-scroll">
                <ul class="list-group list-group-flush" id="roomList">
                    <li class="list-group-item text-muted small">불러오는 중...</li>
                </ul>
            </div>
        </div>
    </div>

    <!-- 대화창 -->
    <div class="col-md-8 mb-3">
        <div class="card card-outline card-main h-100 mb-0" id="chatPanel">
            <div id="chatEmpty" class="card-body d-flex align-items-center justify-content-center text-muted">
                왼쪽에서 대화를 고르거나 새 대화를 시작하세요.
            </div>

            <div id="chatRoom" class="d-none flex-column h-100">
                <div class="card-header d-flex align-items-center">
                    <div class="text-truncate">
                        <h3 class="card-title font-weight-bold" id="roomTitle"></h3>
                        <div class="small text-muted text-truncate" id="roomMembers"></div>
                    </div>
                    <div class="dropdown ml-auto">
                        <button class="btn btn-sm btn-light" data-toggle="dropdown"><i class="fas fa-ellipsis-v"></i></button>
                        <div class="dropdown-menu dropdown-menu-right">
                            <a class="dropdown-item group-only" href="#" id="btnInvite"><i class="fas fa-user-plus mr-2"></i>초대</a>
                            <a class="dropdown-item group-only" href="#" id="btnRename"><i class="fas fa-edit mr-2"></i>방 이름 변경</a>
                            <div class="dropdown-divider group-only"></div>
                            <a class="dropdown-item text-danger" href="#" id="btnLeave"><i class="fas fa-sign-out-alt mr-2"></i>나가기</a>
                        </div>
                    </div>
                </div>

                <div class="card-body chat-msg-scroll" id="msgScroll">
                    <div class="text-center small d-none" id="moreLoading"><i class="fas fa-spinner fa-spin"></i></div>
                    <div id="msgList"></div>
                </div>

                <div class="card-footer p-2">
                    <form id="sendForm" class="d-flex align-items-end">
                        <label class="btn btn-light mb-0 mr-1" title="파일 보내기">
                            <i class="fas fa-paperclip"></i>
                            <input type="file" id="fileInput" class="d-none">
                        </label>
                        <textarea id="msgInput" class="form-control" rows="1" maxlength="2000" placeholder="메시지 입력 (Enter 보내기, Shift+Enter 줄바꿈)"></textarea>
                        <button type="submit" class="btn btn-main ml-1" id="btnSend"><i class="fas fa-paper-plane"></i></button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- 대화 상대 선택 모달 (새 대화 / 초대 공용) -->
<div class="modal fade" id="memberModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="memberModalTitle">새 대화</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="닫기"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <input type="text" class="form-control form-control-sm mb-2" id="memberSearch" placeholder="이름·부서 검색">
                <div id="memberPick" class="border rounded" style="max-height:320px;overflow:auto;"></div>
                <div class="mt-2" id="groupNameBox" style="display:none;">
                    <input type="text" class="form-control form-control-sm" id="groupName" maxlength="100" placeholder="그룹 대화 이름 (비우면 참여자 이름)">
                </div>
                <div class="small text-muted mt-2">1명을 고르면 1:1 대화, 2명 이상이면 그룹 대화가 됩니다.</div>
            </div>
            <div class="modal-footer">
                <span class="small text-muted mr-auto" id="pickCount">0명 선택</span>
                <button type="button" class="btn btn-secondary" data-dismiss="modal">취소</button>
                <button type="button" class="btn btn-main" id="btnPickOk">확인</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var nMyIdx       = <?= intval($member['nIdx']) ?>;
    var nFileMaxSize = <?= intval($nFileMaxSize) ?>;
    var nOpenRoomIdx = <?= intval($nOpenRoomIdx) ?>;

    var POLL_ACTIVE = 2500;    // 보고 있을 때 새 메시지 확인 간격
    var POLL_HIDDEN = 10000;   // 다른 탭일 때
    var ROOM_LIST   = 10000;   // 방 목록 새로고침

    var oState = {
        nRoomIdx: 0,
        oRoom: null,
        nLastIdx: 0,          // 화면에 있는 가장 최근 메시지 번호
        nFirstIdx: 0,         // 화면에 있는 가장 오래된 메시지 번호
        bMore: false,         // 더 이전 메시지가 있는지
        bLoadingMore: false,
        aReads: [],           // 참여자별 읽은 위치
        pollTimer: null,
        pollSeq: 0,           // 방을 바꾸면 이전 방 응답은 버림
        pollReq: 0            // 가장 최근 폴링 요청 번호 (보내기 직후 즉시 폴링해도 폴링 루프가 두 개로 늘지 않게)
    };

    var $roomList = $('#roomList'), $msgList = $('#msgList'), $scroll = $('#msgScroll'), $input = $('#msgInput');

    /* ================= 공통 ================= */
    function isVisible() { return document.visibilityState === 'visible'; }
    function hhmm(dt) { return dt.substr(11, 5); }
    function dateLabel(dt) {
        var d = new Date(dt.substr(0, 10) + 'T00:00:00');
        return d.getFullYear() + '년 ' + (d.getMonth() + 1) + '월 ' + d.getDate() + '일 ' + '일월화수목금토'.charAt(d.getDay()) + '요일';
    }
    function nearBottom() { return $scroll[0].scrollHeight - $scroll.scrollTop() - $scroll.innerHeight() < 80; }
    function toBottom() { $scroll.scrollTop($scroll[0].scrollHeight); }
    function failMsg(oRes) { if (oRes && oRes.msg) { alert(oRes.msg); } }

    /* ================= 방 목록 ================= */
    function loadRooms() {
        return $.getJSON('/chat/rooms').done(function (oRes) {
            if (!oRes.result) { return; }
            $roomList.empty();

            if (!oRes.rows.length) {
                $roomList.append($('<li class="list-group-item text-muted small">').text('대화가 없습니다. 새 대화를 시작해 보세요.'));
                return;
            }

            $.each(oRes.rows, function (i, r) {
                var $li = $('<li class="list-group-item list-group-item-action chat-room-item">').attr('data-idx', r.nIdx);
                if (r.nIdx === oState.nRoomIdx) { $li.addClass('active-room'); }

                var $top = $('<div class="d-flex align-items-center">');
                $top.append($('<i class="mr-2 text-muted">').addClass(r.emType === 'GROUP' ? 'fas fa-users' : 'fas fa-user'));
                $top.append($('<span class="font-weight-bold text-truncate">').text(r.cName || '그룹 대화'));
                if (r.emType === 'GROUP') { $top.append($('<span class="text-muted small ml-1">').text(r.nMemberCnt)); }
                $top.append($('<span class="ml-auto small text-muted text-nowrap pl-2">').text(r.dtLastMsg ? r.dtLastMsg.substr(5, 11).replace('-', '/') : ''));

                var $bottom = $('<div class="d-flex align-items-center">');
                $bottom.append($('<span class="small text-muted text-truncate">').text(r.cPreview));
                if (r.nUnread > 0) { $bottom.append($('<span class="badge badge-danger ml-auto">').text(r.nUnread > 99 ? '99+' : r.nUnread)); }

                $li.append($top, $bottom).on('click', function () { openRoom(r.nIdx); });
                $roomList.append($li);
            });
        });
    }

    /* ================= 메시지 그리기 ================= */
    // 메시지 하나 → DOM (글자는 전부 .text() 로 넣어 XSS 차단)
    function buildMsg(m) {
        if (m.emType === 'SYSTEM') {
            return $('<div class="chat-system">').append($('<span>').text(m.txContent)).attr('data-idx', m.nIdx);
        }

        var $row = $('<div class="chat-row">').toggleClass('mine', m.bMine).attr('data-idx', m.nIdx);
        var $box = $('<div class="chat-box">');

        if (!m.bMine) { $box.append($('<div class="chat-name">').text(m.cName || '(알 수 없음)')); }

        var $bubble = $('<div class="chat-bubble">');
        if (m.emType === 'IMAGE') {
            // 이미지 : 클릭하면 새 탭에서 크게 보기 + 아래 다운로드 버튼
            var cUrl = '/chat/image?nIdx=' + m.nIdx;
            $bubble.addClass('chat-bubble-img').append(
                $('<a target="_blank" rel="noopener" title="크게 보기">').attr('href', cUrl).append($('<img loading="lazy">').attr({ src: cUrl, alt: m.cOrgName })),
                $('<a class="btn btn-xs btn-light chat-dl mt-1">').attr({ href: '/chat/download?nIdx=' + m.nIdx, title: m.cOrgName })
                    .append($('<i class="fas fa-download mr-1">'), document.createTextNode('다운로드'))
            );
        } else if (m.emType === 'FILE') {
            // 파일 : 이름·크기 + 다운로드 버튼
            $bubble.addClass('chat-bubble-file').append(
                $('<div class="d-flex align-items-center">').append(
                    $('<i class="fas fa-file-alt fa-2x text-muted mr-2">'),
                    $('<div class="mr-2" style="min-width:0;">').append(
                        $('<div class="text-break font-weight-bold">').text(m.cOrgName),
                        $('<div class="small text-muted">').text(m.cSize)
                    )
                ),
                $('<a class="btn btn-sm btn-main btn-block mt-2">').attr('href', '/chat/download?nIdx=' + m.nIdx)
                    .append($('<i class="fas fa-download mr-1">'), document.createTextNode('다운로드'))
            );
        } else {
            // 업무 링크(/task/view?nIdx=N)만 링크로, 나머지는 텍스트 노드로 (html() 사용 금지)
            var cText = String(m.txContent), oRe = /\/task\/view\?nIdx=(\d+)/g, nPos = 0, oHit;
            while ((oHit = oRe.exec(cText)) !== null) {
                if (oHit.index > nPos) {
                    $bubble.append(document.createTextNode(cText.substring(nPos, oHit.index)));
                }
                $bubble.append($('<a>').attr('href', '/task/view?nIdx=' + oHit[1]).text(oHit[0]));
                nPos = oHit.index + oHit[0].length;
            }
            if (nPos < cText.length) {
                $bubble.append(document.createTextNode(cText.substring(nPos)));
            }
        }

        var $meta = $('<div class="chat-meta">');
        $meta.append($('<span class="chat-unread">'));       // 안 읽은 사람 수 (updateUnread 에서 채움)
        $meta.append($('<span>').text(hhmm(m.dtDate)));

        $box.append($('<div class="d-flex align-items-end">').append(m.bMine ? [$meta, $bubble] : [$bubble, $meta]));
        return $row.append($box);
    }

    // 여러 메시지 → 조각 (날짜가 바뀌면 날짜 구분선)
    function buildList(aMsgs, cPrevDate) {
        var $frag = $('<div>');
        $.each(aMsgs, function (i, m) {
            var cDate = m.dtDate.substr(0, 10);
            if (cDate !== cPrevDate) {
                $frag.append($('<div class="chat-date">').attr('data-date', cDate).append($('<span>').text(dateLabel(m.dtDate))));
                cPrevDate = cDate;
            }
            $frag.append(buildMsg(m));
        });
        return $frag.children();
    }

    function lastRenderedDate() {
        var $d = $msgList.find('.chat-date').last();
        return $d.length ? $d.attr('data-date') : '';
    }

    // 메시지별 안 읽은 사람 수 = 읽은 위치가 그 메시지보다 앞인 참여자 수
    function updateUnread() {
        $msgList.find('.chat-row').each(function () {
            var nIdx = parseInt(this.getAttribute('data-idx'), 10), nCnt = 0;
            for (var i = 0; i < oState.aReads.length; i++) { if (oState.aReads[i] < nIdx) { nCnt++; } }
            $(this).find('.chat-unread').text(nCnt > 0 ? nCnt : '');
        });
    }

    function appendMsgs(aMsgs) {
        if (!aMsgs.length) { return; }
        var bStick = nearBottom() || aMsgs[aMsgs.length - 1].bMine;

        // 폴링이 겹쳐도 같은 메시지가 두 번 붙지 않게
        aMsgs = $.grep(aMsgs, function (m) { return m.nIdx > oState.nLastIdx; });
        if (!aMsgs.length) { return; }

        $msgList.append(buildList(aMsgs, lastRenderedDate()));
        oState.nLastIdx = aMsgs[aMsgs.length - 1].nIdx;
        if (!oState.nFirstIdx) { oState.nFirstIdx = aMsgs[0].nIdx; }

        if (bStick) {
            toBottom();
            // 이미지가 나중에 로드되면 높이가 바뀌므로 한 번 더
            $msgList.find('img').last().one('load', function () { if (nearBottom() || bStick) { toBottom(); } });
        }
    }

    function prependMsgs(aMsgs) {
        if (!aMsgs.length) { return; }
        var nOldHeight = $scroll[0].scrollHeight;
        var $chunk     = buildList(aMsgs, '');

        // 경계의 날짜 구분선 중복 제거
        var $firstSep = $msgList.find('.chat-date').first();
        var cChunkLast = aMsgs[aMsgs.length - 1].dtDate.substr(0, 10);
        if ($firstSep.length && $firstSep.attr('data-date') === cChunkLast && $msgList.children().first().is($firstSep)) {
            $firstSep.remove();
        }

        $msgList.prepend($chunk);
        oState.nFirstIdx = aMsgs[0].nIdx;
        // 위에 붙인 만큼 스크롤을 내려서 보던 위치 유지
        $scroll.scrollTop($scroll[0].scrollHeight - nOldHeight);
    }

    /* ================= 방 열기 · 폴링 ================= */
    function openRoom(nRoomIdx) {
        clearTimeout(oState.pollTimer);
        oState.pollSeq++;
        oState.pollReq++;
        $.extend(oState, { nRoomIdx: nRoomIdx, oRoom: null, nLastIdx: 0, nFirstIdx: 0, bMore: false, aReads: [] });

        $msgList.empty();
        $('#chatEmpty').addClass('d-none').removeClass('d-flex');
        $('#chatRoom').removeClass('d-none').addClass('d-flex');
        $roomList.find('.chat-room-item').removeClass('active-room').filter('[data-idx="' + nRoomIdx + '"]').addClass('active-room');
        history.replaceState(null, '', '/chat?nRoomIdx=' + nRoomIdx);

        var nSeq = oState.pollSeq;
        $.getJSON('/chat/history', { nRoomIdx: nRoomIdx, nBeforeIdx: 0 }).done(function (oRes) {
            if (nSeq !== oState.pollSeq) { return; }
            if (!oRes.result) { failMsg(oRes); closeRoom(); return; }

            oState.oRoom  = oRes.room;
            oState.bMore  = oRes.bMore;
            oState.aReads = oRes.reads;

            $('#roomTitle').text(oRes.room.cName || '그룹 대화');
            $('#roomMembers').text(
                (oRes.room.emType === 'GROUP' ? oRes.room.members.length + '명 · ' : '') +
                $.map(oRes.room.members, function (m) { return m.cName; }).join(', ')
            );
            $('.group-only').toggle(oRes.room.emType === 'GROUP');

            appendMsgs(oRes.msgs);
            updateUnread();
            toBottom();
            $input.trigger('focus');
            poll();
        });
    }

    function closeRoom() {
        clearTimeout(oState.pollTimer);
        oState.pollSeq++;
        oState.pollReq++;
        oState.nRoomIdx = 0;
        $('#chatRoom').addClass('d-none').removeClass('d-flex');
        $('#chatEmpty').removeClass('d-none').addClass('d-flex');
        history.replaceState(null, '', '/chat');
    }

    function poll() {
        clearTimeout(oState.pollTimer);
        if (!oState.nRoomIdx) { return; }

        var nReq = ++oState.pollReq;
        $.getJSON('/chat/poll', {
            nRoomIdx: oState.nRoomIdx,
            nAfterIdx: oState.nLastIdx,
            bRead: (isVisible() && document.hasFocus()) ? 'Y' : 'N'
        }).done(function (oRes) {
            if (nReq !== oState.pollReq) { return; }     // 더 새 요청이 나갔으면 이 응답은 버림
            if (!oRes.result) { failMsg(oRes); closeRoom(); loadRooms(); return; }

            var bNew = oRes.msgs.length > 0;
            appendMsgs(oRes.msgs);
            oState.aReads = oRes.reads;
            updateUnread();
            if (bNew) { loadRooms(); }
        }).always(function () {
            if (nReq !== oState.pollReq) { return; }     // 다음 예약은 가장 최근 요청만 → 루프는 항상 하나
            oState.pollTimer = setTimeout(poll, isVisible() ? POLL_ACTIVE : POLL_HIDDEN);
        });
    }

    // 다시 이 탭을 보면 바로 확인 (읽음 처리 포함)
    document.addEventListener('visibilitychange', function () { if (isVisible() && oState.nRoomIdx) { poll(); } });
    window.addEventListener('focus', function () { if (oState.nRoomIdx) { poll(); } });

    // 위로 끝까지 올리면 이전 메시지
    $scroll.on('scroll', function () {
        if ($scroll.scrollTop() > 40 || !oState.bMore || oState.bLoadingMore || !oState.nFirstIdx) { return; }
        oState.bLoadingMore = true;
        $('#moreLoading').removeClass('d-none');

        var nSeq = oState.pollSeq;
        $.getJSON('/chat/history', { nRoomIdx: oState.nRoomIdx, nBeforeIdx: oState.nFirstIdx }).done(function (oRes) {
            if (nSeq !== oState.pollSeq || !oRes.result) { return; }
            oState.bMore = oRes.bMore;
            prependMsgs(oRes.msgs);
            updateUnread();
        }).always(function () {
            oState.bLoadingMore = false;
            $('#moreLoading').addClass('d-none');
        });
    });

    /* ================= 보내기 ================= */
    function sendText() {
        var cText = $.trim($input.val());
        if (!cText || !oState.nRoomIdx) { return; }

        $('#btnSend').prop('disabled', true);
        $.post('/chat/send', { nRoomIdx: oState.nRoomIdx, txContent: cText }, null, 'json').done(function (oRes) {
            if (oRes.result) {
                $input.val('').css('height', '');
                poll();
            } else {
                failMsg(oRes);
            }
        }).fail(function () {
            alert('전송 중 오류가 발생했습니다.');
        }).always(function () {
            $('#btnSend').prop('disabled', false);
            $input.trigger('focus');
        });
    }

    $('#sendForm').on('submit', function (e) { e.preventDefault(); sendText(); });

    // Enter 보내기 / Shift+Enter 줄바꿈 (한글 조합 중 Enter 는 무시 : 마지막 글자 중복 전송 방지)
    $input.on('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey && !e.originalEvent.isComposing && e.keyCode !== 229) {
            e.preventDefault();
            sendText();
        }
    });
    // 입력 길이에 맞춰 높이 자동 조절 (최대 5줄 정도)
    $input.on('input', function () { this.style.height = ''; this.style.height = Math.min(this.scrollHeight, 120) + 'px'; });

    $('#fileInput').on('change', function () {
        var oFile = this.files[0];
        this.value = '';
        if (!oFile || !oState.nRoomIdx) { return; }
        if (oFile.size > nFileMaxSize) { alert('파일은 ' + Math.round(nFileMaxSize / 1048576) + 'MB 이하만 보낼 수 있습니다.'); return; }

        var oData = new FormData();
        oData.append('nRoomIdx', oState.nRoomIdx);
        oData.append('file', oFile);

        $('#btnSend').prop('disabled', true);
        $.ajax({ url: '/chat/upload', type: 'POST', data: oData, processData: false, contentType: false, dataType: 'json' })
            .done(function (oRes) { if (oRes.result) { poll(); } else { failMsg(oRes); } })
            .fail(function () { alert('파일 전송 중 오류가 발생했습니다.'); })
            .always(function () { $('#btnSend').prop('disabled', false); });
    });

    /* ================= 새 대화 · 초대 ================= */
    var cPickMode = 'create';

    function openPicker(cMode) {
        cPickMode = cMode;
        $('#memberModalTitle').text(cMode === 'create' ? '새 대화' : '초대하기');
        $('#memberSearch, #groupName').val('');
        $('#groupNameBox').hide();
        $('#pickCount').text('0명 선택');

        var aExclude = [];
        if (cMode === 'invite' && oState.oRoom) { aExclude = $.map(oState.oRoom.members, function (m) { return m.nIdx; }); }

        $('#memberPick').html('<div class="p-2 small text-muted">불러오는 중...</div>');
        $.getJSON('/chat/memberList').done(function (oRes) {
            var $box = $('#memberPick').empty();
            $.each(oRes.rows || [], function (i, m) {
                if ($.inArray(m.nIdx, aExclude) >= 0) { return; }
                var cId = 'pick_' + m.nIdx;
                $box.append(
                    $('<div class="custom-control custom-checkbox px-4 py-1 border-bottom member-pick-item">')
                        .attr('data-search', (m.cName + ' ' + m.cDeptName).toLowerCase())
                        .append(
                            $('<input type="checkbox" class="custom-control-input">').attr({ id: cId, value: m.nIdx }),
                            $('<label class="custom-control-label w-100">').attr('for', cId).text(m.cName).append($('<span class="small text-muted ml-1">').text(m.cDeptName))
                        )
                );
            });
            if (!$box.children().length) { $box.html('<div class="p-2 small text-muted">고를 수 있는 사람이 없습니다.</div>'); }
        });

        $('#memberModal').modal('show');
    }

    $('#memberSearch').on('input', function () {
        var q = $.trim(this.value).toLowerCase();
        $('.member-pick-item').each(function () { $(this).toggle(!q || this.getAttribute('data-search').indexOf(q) >= 0); });
    });

    $('#memberPick').on('change', 'input', function () {
        var n = $('#memberPick input:checked').length;
        $('#pickCount').text(n + '명 선택');
        $('#groupNameBox').toggle(cPickMode === 'create' && n >= 2);
    });

    $('#btnPickOk').on('click', function () {
        var aIdx = $('#memberPick input:checked').map(function () { return this.value; }).get();
        if (!aIdx.length) { alert('대화 상대를 선택해 주세요.'); return; }

        var cUrl  = cPickMode === 'create' ? '/chat/createRoom' : '/chat/invite';
        var oData = { aMemberIdx: aIdx, cName: $('#groupName').val() };
        if (cPickMode === 'invite') { oData.nRoomIdx = oState.nRoomIdx; }

        $.post(cUrl, $.param(oData), null, 'json').done(function (oRes) {
            if (!oRes.result) { failMsg(oRes); return; }
            $('#memberModal').modal('hide');
            loadRooms();
            openRoom(cPickMode === 'create' ? oRes.nRoomIdx : oState.nRoomIdx);
        });
    });

    $('#btnNewChat').on('click', function () { openPicker('create'); });
    $('#btnInvite').on('click', function (e) { e.preventDefault(); openPicker('invite'); });

    $('#btnRename').on('click', function (e) {
        e.preventDefault();
        var cName = prompt('새 방 이름', $('#roomTitle').text());
        if (cName === null || !$.trim(cName)) { return; }
        $.post('/chat/rename', { nRoomIdx: oState.nRoomIdx, cName: $.trim(cName) }, null, 'json').done(function (oRes) {
            if (!oRes.result) { failMsg(oRes); return; }
            $('#roomTitle').text($.trim(cName));
            loadRooms(); poll();
        });
    });

    $('#btnLeave').on('click', function (e) {
        e.preventDefault();
        var bGroup = oState.oRoom && oState.oRoom.emType === 'GROUP';
        if (!confirm(bGroup ? '대화방을 나가면 다시 초대받기 전까지 볼 수 없습니다. 나갈까요?' : '대화 목록에서 숨길까요? 상대가 메시지를 보내면 다시 나타납니다.')) { return; }
        $.post('/chat/leave', { nRoomIdx: oState.nRoomIdx }, null, 'json').done(function (oRes) {
            if (!oRes.result) { failMsg(oRes); return; }
            closeRoom();
            loadRooms();
        });
    });

    /* ================= 시작 ================= */
    loadRooms().always(function () { if (nOpenRoomIdx) { openRoom(nOpenRoomIdx); } });
    setInterval(function () { if (isVisible()) { loadRooms(); } }, ROOM_LIST);
});
</script>
