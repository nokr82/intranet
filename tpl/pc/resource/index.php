<?php
/**
 * 자원 예약 (FullCalendar 6 주간·일간 시간 보기)
 * 사용 변수 : $aResourceList(사용 중인 자원), $aTypeName, $aInUseIdx(지금 사용 중인 자원 번호), $bIsAdmin
 */
use App\func\CommonClass As C;

// 종류별로 묶기 (회의실 → 장비)
$aGroup = [];
foreach ($aResourceList As $aRes) {
    $aGroup[ $aRes['emType'] ][] = $aRes;
}

// 화면 JS 로 넘길 자원 정보
$aResJs = [];
foreach ($aResourceList As $aRes) {
    $aResJs[] = [ 'nIdx' => intval($aRes['nIdx']), 'cName' => $aRes['cName'], 'cDesc' => $aRes['cDesc'] ];
}
?>
<style>
    .res-tabs .res-group { font-size: .8rem; color: #6b7280; margin: 0 .5rem 0 .25rem; }
    .res-tabs .btn { margin: 0 .25rem .35rem 0; }
    .res-tabs .in-use-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; background: #dc2626; margin-left: 5px; vertical-align: middle; }
    .fc .bk-mine { border-width: 3px !important; border-color: #111827 !important; }
</style>

<div class="card card-outline card-main">
    <?php if (COUNT($aResourceList) == 0) { ?>
    <div class="card-body text-center text-muted py-5">
        등록된 자원이 없습니다.
        <?php if ($bIsAdmin) { ?><br><a href="/admin/resource" class="btn btn-sm btn-main mt-3">자원 관리에서 회의실·장비 추가</a><?php } ?>
    </div>
    <?php } else { ?>
    <div class="card-header">
        <!-- 자원 탭 (● = 지금 사용 중) -->
        <div class="res-tabs d-flex flex-wrap align-items-center" id="resTabs">
            <?php foreach ($aTypeName As $cType => $cTypeName) { if (empty($aGroup[$cType])) { continue; } ?>
            <span class="res-group"><?= $cTypeName ?></span>
            <?php foreach ($aGroup[$cType] As $aRes) { ?>
            <button type="button" class="btn btn-sm btn-outline-secondary" data-idx="<?= intval($aRes['nIdx']) ?>">
                <span class="scope-dot" style="background:<?= C::h($aRes['cColor']) ?>;"></span><?= C::h($aRes['cName']) ?>
                <?php if (in_array(intval($aRes['nIdx']), $aInUseIdx, true)) { ?><span class="in-use-dot" title="지금 사용 중"></span><?php } ?>
            </button>
            <?php } ?>
            <?php } ?>
        </div>
        <div class="small text-muted mt-1" id="resDesc"></div>
    </div>
    <div class="card-body">
        <div id="calendar"></div>
        <div class="small text-muted mt-2">빈 시간을 드래그하면 예약됩니다. 굵은 테두리는 내 예약입니다.</div>
    </div>
    <?php } ?>
</div>

<?php if (COUNT($aResourceList) > 0) { ?>
<!-- 예약 등록·수정·보기 모달 -->
<div class="modal fade" id="bookModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <form class="modal-content" id="bookForm" autocomplete="off">
            <input type="hidden" name="nIdx" id="nIdx" value="0">
            <input type="hidden" name="nResourceIdx" id="nResourceIdx" value="0">
            <div class="modal-header">
                <h5 class="modal-title" id="bookModalTitle">예약</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="닫기"><span aria-hidden="true">&times;</span></button>
            </div>
            <div class="modal-body">
                <div class="small text-muted mb-2" id="bookResName"></div>
                <div class="form-group">
                    <input type="text" class="form-control" name="cTitle" id="cTitle" maxlength="100" placeholder="용도 (예: 영업팀 주간회의)" required>
                </div>
                <div class="form-row">
                    <div class="col-7 form-group mb-2"><input type="date" class="form-control" name="cStartDate" id="cStartDate" required></div>
                    <div class="col-5 form-group mb-2"><input type="time" class="form-control" name="cStartTime" id="cStartTime" step="600" required></div>
                </div>
                <div class="form-row">
                    <div class="col-7 form-group mb-0"><input type="date" class="form-control" name="cEndDate" id="cEndDate" required></div>
                    <div class="col-5 form-group mb-0"><input type="time" class="form-control" name="cEndTime" id="cEndTime" step="600" required></div>
                </div>
                <div id="bookInfo" class="small text-muted mt-2" style="display:none;"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-danger mr-auto" id="btnCancel" style="display:none;">예약 취소</button>
                <button type="button" class="btn btn-secondary" data-dismiss="modal">닫기</button>
                <button type="submit" class="btn btn-main" id="btnSave">저장</button>
            </div>
        </form>
    </div>
</div>

<script>
// FullCalendar·jQuery 는 bottom 에서 로드 → DOMContentLoaded 이후 실행
document.addEventListener('DOMContentLoaded', function () {
    var aResList = <?= json_encode($aResJs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
    var GRACE_MS = 30 * 60000;   // 시작은 지금보다 30분 전까지 허용 (서버 규칙과 같음)
    var $modal   = $('#bookModal');
    var nCurIdx  = 0;

    /* ---------------- 날짜 도우미 ---------------- */
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function ymd(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
    function hm(d)  { return pad(d.getHours()) + ':' + pad(d.getMinutes()); }
    // 서버로 보낼 문자열 (한국 시간 그대로, 시간대 표기 없음)
    function toLocalIso(d) { return d ? ymd(d) + 'T' + hm(d) + ':00' : ''; }

    function findRes(nIdx) {
        for (var i = 0; i < aResList.length; i++) { if (aResList[i].nIdx === nIdx) { return aResList[i]; } }
        return null;
    }

    /* ---------------- 자원 탭 ---------------- */
    function selectRes(nIdx) {
        var oRes = findRes(nIdx) || aResList[0];
        nCurIdx = oRes.nIdx;
        $('#resTabs .btn').removeClass('active btn-secondary').addClass('btn-outline-secondary');
        $('#resTabs .btn[data-idx="' + nCurIdx + '"]').removeClass('btn-outline-secondary').addClass('active btn-secondary');
        $('#resDesc').text(oRes.cDesc);
        try { localStorage.setItem('resourceTab', String(nCurIdx)); } catch (e) { }
    }

    $('#resTabs').on('click', '.btn', function () {
        selectRes(parseInt($(this).data('idx'), 10));
        oCalendar.refetchEvents();
    });

    var nSaved = 0;
    try { nSaved = parseInt(localStorage.getItem('resourceTab') || '0', 10); } catch (e) { }
    selectRes(nSaved);   // 저장된 자원이 없으면 첫 번째

    /* ---------------- 캘린더 ---------------- */
    var oCalendar = new FullCalendar.Calendar(document.getElementById('calendar'), {
        locale: 'ko',
        timeZone: 'local',
        initialView: 'timeGridWeek',
        headerToolbar: { left: 'prev,next today', center: 'title', right: 'timeGridWeek,timeGridDay' },
        buttonText: { today: '오늘', week: '주', day: '일' },
        allDaySlot: false,
        slotDuration: '00:30:00',
        scrollTime: '08:00:00',
        height: 'auto',
        contentHeight: 650,
        nowIndicator: true,
        selectable: true,
        selectMirror: true,
        selectOverlap: false,          // 화면에서도 겹치는 칸은 못 고르게 (판정은 서버)
        eventOverlap: false,
        editable: true,                // 예약별 editable 값으로 다시 제한
        // 너무 지난 시간은 선택 불가 (지금 칸은 허용)
        selectAllow: function (info) { return info.start.getTime() >= Date.now() - GRACE_MS; },

        // 예약 불러오기 : jQuery ajax 로 호출해야 로그인 만료 처리(common.js)가 동작
        events: function (info, success, failure) {
            $.ajax({
                url: '/resource/events',
                data: { nResourceIdx: nCurIdx, start: info.startStr, end: info.endStr },
                dataType: 'json'
            }).done(function (aList) {
                success(Array.isArray(aList) ? aList : []);
            }).fail(failure);
        },

        // 빈 칸 드래그 → 새 예약
        select: function (info) {
            openForm(null, info.start, info.end);
            oCalendar.unselect();
        },

        eventClick: function (info) { openForm(info.event); },

        // 드래그 이동·늘리기 → 서버 저장 (실패 시 원위치)
        eventDrop:   function (info) { saveMove(info); },
        eventResize: function (info) { saveMove(info); }
    });
    oCalendar.render();

    /* ---------------- 모달 ---------------- */
    // oEvent 가 있으면 수정/보기, 없으면 새 예약 (dStart, dEnd)
    function openForm(oEvent, dStart, dEnd) {
        var bEdit = true, cState = 'BEFORE';
        $('#bookForm')[0].reset();
        $('#bookInfo').hide().text('');
        $('#bookResName').text((findRes(nCurIdx) || {}).cName || '');

        if (oEvent) {
            var p = oEvent.extendedProps;
            cState = p.state;
            bEdit  = p.canEdit && cState !== 'ENDED';
            dStart = oEvent.start;
            dEnd   = oEvent.end || new Date(dStart.getTime() + 3600000);

            $('#nIdx').val(oEvent.id);
            $('#cTitle').val(oEvent.title);
            $('#bookModalTitle').text(bEdit ? '예약 수정' : '예약 보기');
            $('#bookInfo').text('예약 : ' + p.author + (cState === 'ONGOING' ? ' · 지금 사용 중' : (cState === 'ENDED' ? ' · 끝난 예약' : ''))).show();
        } else {
            $('#nIdx').val(0);
            $('#bookModalTitle').text('예약하기');
        }
        $('#nResourceIdx').val(nCurIdx);

        $('#cStartDate').val(ymd(dStart));
        $('#cStartTime').val(hm(dStart));
        $('#cEndDate').val(ymd(dEnd));
        $('#cEndTime').val(hm(dEnd));

        // 권한 없거나 끝난 예약은 읽기 전용, 사용 중이면 시작 고정
        $('#bookForm').find('input').prop('disabled', !bEdit);
        $('#cStartDate, #cStartTime').prop('disabled', !bEdit || cState === 'ONGOING');
        $('#btnSave').toggle(bEdit);
        $('#btnCancel').toggle(!!oEvent && bEdit).text(cState === 'ONGOING' ? '지금 종료' : '예약 취소');

        $modal.modal('show');
    }

    $modal.on('shown.bs.modal', function () { $('#cTitle').trigger('focus'); });

    // 저장 (사용 중인 예약은 시작 칸이 비활성이라 전송 안 됨 → 직접 넣어 줌)
    $('#bookForm').on('submit', function (e) {
        e.preventDefault();
        var oData = $(this).serializeArray();
        if ($('#cStartDate').prop('disabled')) {
            oData.push({ name: 'cStartDate', value: $('#cStartDate').val() });
            oData.push({ name: 'cStartTime', value: $('#cStartTime').val() });
        }

        $('#btnSave').prop('disabled', true);
        $.post('/resource/saveProc', $.param(oData), null, 'json').done(function (oRes) {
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

    // 취소 / 지금 종료
    $('#btnCancel').on('click', function () {
        var bEnd = $(this).text() === '지금 종료';
        if (!confirm(bEnd ? '지금 사용을 끝낼까요?' : '이 예약을 취소할까요?')) { return; }
        $.post('/resource/cancelProc', { nIdx: $('#nIdx').val() }, null, 'json').done(function (oRes) {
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
        $.post('/resource/moveProc', {
            nIdx:  ev.id,
            start: toLocalIso(ev.start),
            end:   toLocalIso(ev.end)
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
<?php } ?>
