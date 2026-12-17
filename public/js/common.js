/**
 * 인트라넷 공통 스크립트
 */
(function ($) {
    'use strict';

    // ajax 공통 : 로그인 만료 응답이면 로그인 화면으로
    $(document).ajaxSuccess(function (event, xhr) {
        var oRes = xhr.responseJSON;
        if (oRes && oRes.login === false) {
            location.href = '/member/login?ret=' + encodeURIComponent(location.pathname + location.search);
        }
    });

    /**
     * 상단 메신저 안 읽음 배지
     * - 보고 있을 때 10초, 다른 탭일 때 30초마다 확인
     * - 배지 요소가 있는 화면(로그인 후 레이아웃)에서만 동작
     */
    var $badge = $('#chatUnreadBadge');
    if ($badge.length) {
        var cBaseTitle = document.title;
        var oTimer = null;

        var oNotify = window.IntranetNotify;    // 크롬 알림 (notify.js)

        var checkUnread = function () {
            clearTimeout(oTimer);
            $.getJSON('/chat/unreadCount', oNotify ? oNotify.param() : {}).done(function (oRes) {
                if (!oRes || !oRes.result) { return; }
                var n = parseInt(oRes.nCnt, 10) || 0;
                $badge.text(n > 99 ? '99+' : n).toggle(n > 0);
                // 브라우저 탭 제목에도 표시 → 다른 탭에 있어도 새 메시지를 알 수 있음
                document.title = (n > 0 ? '(' + (n > 99 ? '99+' : n) + ') ' : '') + cBaseTitle;
                if (oNotify) { oNotify.handle(oRes); }
            }).always(function () {
                oTimer = setTimeout(checkUnread, document.visibilityState === 'visible' ? 10000 : 30000);
            });
        };

        window.refreshChatBadge = checkUnread;
        checkUnread();
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible') { checkUnread(); }
        });
    }

    /**
     * 사이드바 업무 메뉴 배지 : 내 미완료 업무 수
     * - 60초마다, 탭으로 돌아올 때 확인 (업무 화면에서 완료 처리 시 window.refreshTaskBadge() 로 즉시 갱신)
     */
    var $taskBadge = $('#taskOpenBadge');
    if ($taskBadge.length) {
        var oTaskTimer = null;

        var checkTaskCount = function () {
            clearTimeout(oTaskTimer);
            $.getJSON('/task/myCount').done(function (oRes) {
                if (!oRes || !oRes.result) { return; }
                var n = parseInt(oRes.nCnt, 10) || 0;
                $taskBadge.text(n > 99 ? '99+' : n).toggle(n > 0);
            }).always(function () {
                oTaskTimer = setTimeout(checkTaskCount, 60000);
            });
        };

        window.refreshTaskBadge = checkTaskCount;
        checkTaskCount();
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible') { checkTaskCount(); }
        });
    }

})(jQuery);
