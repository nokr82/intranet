<?php
/**
 * 캘린더 (FullCalendar 6)
 * 사용 변수 : $aScopeColor, $aScopeName, $bIsAdmin, $aDeptList (관리자만, 사용 중인 부서)
 */
use App\func\CommonClass As C;

// 색상 고르기 목록 (빈 값 = 공개 범위 기본색)
$aColorList = [ '' => '기본', '#3b82f6' => '파랑', '#16a34a' => '초록', '#dc2626' => '빨강', '#f59e0b' => '주황', '#8b5cf6' => '보라', '#0891b2' => '청록', '#6b7280' => '회색' ];
?>
<div class="card card-outline card-main">
    <div class="card-header d-flex flex-wrap align-items-center">
        <!-- 공개 범위 필터 -->
        <div id="scopeFilter" class="mr-auto">
            <?php foreach ($aScopeName As $cScope => $cName) { ?>
            <div class="custom-control custom-checkbox custom-control-inline">
                <input type="checkbox" class="custom-control-input" id="scope_<?= $cScope ?>" value="<?= $cScope ?>" checked>
                <label class="custom-control-label" for="scope_<?= $cScope ?>">
                    <span class="scope-dot" style="background:<?= $aScopeColor[$cScope] ?>;"></span><?= $cName ?>
                </label>
            </div>
            <?php } ?>
        </div>
        <button type="button" class="btn btn-sm btn-main" id="btnAdd"><i class="fas fa-plus mr-1"></i>일정 등록</button>
    </div>
    <div class="card-body">
        <div id="calendar"></div>
    </div>
</div>

<!-- 일정 등록·수정·보기 모달 -->
<div class="modal fade" id="eventModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form class="modal-content" id="eventForm" autocomplete="off">
            <input type="hidden" name="nIdx" id="nIdx" value="0">
            <div class="modal-header">
                <h5 class="modal-title" id="eventModalTitle">일정 등록</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="닫기"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <input type="text" class="form-control" name="cTitle" id="cTitle" maxlength="100" placeholder="제목" required>
                </div>

                <div class="custom-control custom-checkbox mb-2">
                    <input type="checkbox" class="custom-control-input" id="emAllDay">
                    <label class="custom-control-label" for="emAllDay">종일</label>
                </div>

                <div class="form-row">
                    <div class="col-7 form-group mb-2"><input type="date" class="form-control" name="cStartDate" id="cStartDate" required></div>
                    <div class="col-5 form-group mb-2 time-field"><input type="time" class="form-control" name="cStartTime" id="cStartTime" step="600"></div>
                </div>
                <div class="form-row">
                    <div class="col-7 form-group"><input type="date" class="form-control" name="cEndDate" id="cEndDate" required></div>
                    <div class="col-5 form-group time-field"><input type="time" class="form-control" name="cEndTime" id="cEndTime" step="600"></div>
                </div>

                <div class="form-row">
                    <div class="col-6 form-group">
                        <label class="small mb-1">공개 범위</label>
                        <select class="form-control" name="emScope" id="emScope">
                            <option value="PERSONAL">개인 (나만)</option>
                            <option value="DEPT"><?= $bIsAdmin ? '부서' : '부서 ('.C::h($member['cDeptName']).')' ?></option>
                            <?php if ($bIsAdmin) { ?><option value="COMPANY">전사 (전체)</option><?php } ?>
                        </select>
                    </div>
                    <div class="col-6 form-group">
                        <label class="small mb-1">색상</label>
                        <select class="form-control" name="cColor" id="cColor">
                            <?php foreach ($aColorList As $cVal => $cName) { ?>
                            <option value="<?= $cVal ?>"><?= $cName ?></option>
                            <?php } ?>
                        </select>
                    </div>
                </div>

                <?php if ($bIsAdmin) { ?>
                <!-- 관리자 : 부서 일정 대상 부서 (공개 범위가 부서일 때만) -->
                <div class="form-group" id="deptField" style="display:none;">
                    <label class="small mb-1">대상 부서</label>
                    <select class="form-control" name="nDeptIdx" id="nDeptIdx">
                        <?php foreach ($aDeptList As $aDept) { ?>
                        <option value="<?= intval($aDept['nIdx']) ?>"><?= C::h($aDept['cName']) ?></option>
                        <?php } ?>
                    </select>
                </div>
                <?php } ?>

                <div class="form-group mb-0">
                    <textarea class="form-control" name="txMemo" id="txMemo" rows="3" maxlength="2000" placeholder="메모 (선택)"></textarea>
                </div>

                <!-- 남의 일정 보기 전용 -->
                <div id="eventReadonly" class="small text-muted mt-2" style="display:none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-danger mr-auto" id="btnDelete" style="display:none;">삭제</button>
                <button type="button" class="btn btn-secondary" data-dismiss="modal">닫기</button>
                <button type="submit" class="btn btn-main" id="btnSave">저장</button>
            </div>
        </form>
    </div>
</div>

<script>
// FullCalendar·jQuery 는 bottom 에서 로드 → DOMContentLoaded 이후 실행
document.addEventListener('DOMContentLoaded', function () {
    var aScopeName = <?= json_encode($aScopeName, JSON_UNESCAPED_UNICODE) ?>;
    var bIsAdmin   = <?= $bIsAdmin ? 'true' : 'false' ?>;
    var nMyDeptIdx = <?= intval($member['nDeptIdx']) ?>;
    var $modal     = $('#eventModal');

    /* ---------------- 날짜 도우미 ---------------- */
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function ymd(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
    function hm(d)  { return pad(d.getHours()) + ':' + pad(d.getMinutes()); }
    function addDays(d, n) { var r = new Date(d.getTime()); r.setDate(r.getDate() + n); return r; }
    // FullCalendar 의 Date → 서버로 보낼 문자열 (한국 시간 그대로, 시간대 표기 없음)
    function toLocalIso(d, bAllDay) { return d ? (bAllDay ? ymd(d) : ymd(d) + 'T' + hm(d) + ':00') : ''; }

    // 선택된 공개 범위
    function getScopes() {
        return $('#scopeFilter input:checked').map(function () { return this.value; }).get();
    }

    /* ---------------- 캘린더 ---------------- */
    var oCalendar = new FullCalendar.Calendar(document.getElementById('calendar'), {
        locale: 'ko',
        timeZone: 'local',
        initialView: 'dayGridMonth',
        headerToolbar: { left: 'prev,next today', center: 'title', right: 'dayGridMonth,timeGridWeek,listWeek' },
        buttonText: { today: '오늘', month: '월', week: '주', list: '목록' },
        height: 'auto',
        dayMaxEvents: 4,             // 하루 칸에 4개 넘으면 "+N개" 로 묶음
        nowIndicator: true,
        selectable: true,            // 날짜 끌어서 기간 선택 → 등록
        editable: true,              // 일정별 editable 값으로 다시 제한 (권한 있는 것만)
        eventDisplay: 'block',

        // 일정 불러오기 : jQuery ajax 로 호출해야 로그인 만료 처리(common.js)가 동작
        events: function (info, success, failure) {
            $.ajax({
                url: '/calendar/events',
                data: { start: info.startStr, end: info.endStr, aScope: getScopes() },
                dataType: 'json'
            }).done(function (aList) {
                success(Array.isArray(aList) ? aList : []);
            }).fail(failure);
        },

        // 날짜 칸 클릭·드래그 → 새 일정
        select: function (info) {
            openForm(null, info.start, info.end, info.allDay);
            oCalendar.unselect();
        },

        // 일정 클릭 → 수정 또는 보기
        eventClick: function (info) {
            openForm(info.event);
        },

        // 드래그 이동·기간 조절 → 서버 저장 (실패 시 원위치)
        eventDrop:   function (info) { saveMove(info); },
        eventResize: function (info) { saveMove(info); }
    });
    oCalendar.render();

    $('#scopeFilter input').on('change', function () { oCalendar.refetchEvents(); });

    $('#btnAdd').on('click', function () {
        var dNow = new Date();
        dNow.setMinutes(0, 0, 0);
        dNow.setHours(dNow.getHours() + 1);
        openForm(null, dNow, new Date(dNow.getTime() + 3600000), false);
    });

    /* ---------------- 모달 ---------------- */
    function setAllDay(bAllDay) {
        $('#emAllDay').prop('checked', bAllDay);
        $('.time-field').toggle(!bAllDay);
    }
    $('#emAllDay').on('change', function () { setAllDay(this.checked); });

    // 관리자 : 공개 범위가 부서일 때만 대상 부서 선택 (숨길 때는 전송도 안 함)
    function toggleDept() {
        var bDept = $('#emScope').val() === 'DEPT';
        $('#deptField').toggle(bDept);
        $('#nDeptIdx').prop('disabled', !bDept || $('#emScope').prop('disabled'));
    }
    $('#emScope').on('change', toggleDept);

    // 대상 부서 값 고르기 (목록에 없는 부서 = 사용 중지된 부서면 임시로 추가)
    function setDept(nDeptIdx, cDeptName) {
        if (!bIsAdmin) { return; }
        if (nDeptIdx && !$('#nDeptIdx option[value="' + nDeptIdx + '"]').length) {
            $('#nDeptIdx').append($('<option>').val(nDeptIdx).text(cDeptName || '(사용 중지된 부서)'));
        }
        $('#nDeptIdx').val(nDeptIdx);
    }

    // oEvent 가 있으면 수정/보기, 없으면 새 일정 (dStart, dEnd, bAllDay)
    function openForm(oEvent, dStart, dEnd, bAllDay) {
        var bEdit = true;
        $('#eventForm')[0].reset();
        $('#eventReadonly').hide().text('');

        if (oEvent) {
            var p = oEvent.extendedProps;
            bEdit   = p.canEdit;
            bAllDay = oEvent.allDay;
            dStart  = oEvent.start;
            // 종료 없음 = 하루짜리 종일 또는 시간 미지정
            dEnd    = oEvent.end || (bAllDay ? addDays(dStart, 1) : new Date(dStart.getTime() + 3600000));

            $('#nIdx').val(oEvent.id);
            $('#cTitle').val(p.rawTitle);   // 관리자 화면의 [부서명] 이 제목에 저장되지 않게 원래 제목 사용
            $('#txMemo').val(p.memo);
            $('#cColor').val(p.color);

            // 관리자가 아닌데 전사 일정을 열면 선택지에 없으므로 임시로 추가
            if (p.scope === 'COMPANY' && !bIsAdmin && !$('#emScope option[value="COMPANY"]').length) {
                $('#emScope').append('<option value="COMPANY">전사 (전체)</option>');
            }
            $('#emScope').val(p.scope);
            setDept(p.scope === 'DEPT' ? p.deptIdx : nMyDeptIdx, p.deptName);

            $('#eventModalTitle').text(bEdit ? '일정 수정' : '일정 보기');
            $('#eventReadonly').text('등록 : ' + p.author + ' · ' + aScopeName[p.scope] + ' 일정').show();
        } else {
            $('#nIdx').val(0);
            $('#emScope').val('PERSONAL');
            setDept(nMyDeptIdx);
            $('#eventModalTitle').text('일정 등록');
        }

        setAllDay(bAllDay);
        $('#cStartDate').val(ymd(dStart));
        $('#cStartTime').val(hm(dStart));
        // 종일 일정 종료는 "다음날 00:00" 으로 들어오므로 화면에는 하루 빼서 마지막 날로 표시
        $('#cEndDate').val(ymd(bAllDay ? addDays(dEnd, -1) : dEnd));
        $('#cEndTime').val(hm(dEnd));

        // 권한 없으면 읽기 전용
        $('#eventForm').find('input, select, textarea').prop('disabled', !bEdit);
        toggleDept();
        $('#btnSave').toggle(bEdit);
        $('#btnDelete').toggle(!!oEvent && bEdit);

        $modal.modal('show');
    }

    $modal.on('shown.bs.modal', function () { $('#cTitle').trigger('focus'); });

    // 저장
    $('#eventForm').on('submit', function (e) {
        e.preventDefault();
        var oData = $(this).serializeArray();
        oData.push({ name: 'emAllDay', value: $('#emAllDay').is(':checked') ? 'Y' : 'N' });

        $('#btnSave').prop('disabled', true);
        $.post('/calendar/saveProc', $.param(oData), null, 'json').done(function (oRes) {
            if (oRes.result) {
                $modal.modal('hide');
                oCalendar.refetchEvents();
            } else {
                alert(oRes.msg);
            }
        }).fail(function () {
            alert('저장 중 오류가 발생했습니다.');
        }).always(function () {
            $('#btnSave').prop('disabled', false);
        });
    });

    // 삭제
    $('#btnDelete').on('click', function () {
        if (!confirm('이 일정을 삭제할까요?')) { return; }
        $.post('/calendar/deleteProc', { nIdx: $('#nIdx').val() }, null, 'json').done(function (oRes) {
            if (oRes.result) {
                $modal.modal('hide');
                oCalendar.refetchEvents();
            } else {
                alert(oRes.msg);
            }
        });
    });

    // 드래그 결과 저장
    function saveMove(info) {
        var ev = info.event;
        $.post('/calendar/moveProc', {
            nIdx:   ev.id,
            start:  toLocalIso(ev.start, ev.allDay),
            end:    toLocalIso(ev.end, ev.allDay),
            allDay: ev.allDay ? 'Y' : 'N'
        }, null, 'json').done(function (oRes) {
            if (!oRes.result) {
                alert(oRes.msg);
                info.revert();
            }
        }).fail(function () {
            alert('저장 중 오류가 발생했습니다.');
            info.revert();
        });
    }
});
</script>
