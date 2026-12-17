/**
 * 크롬(브라우저) 알림
 * - 상단 종 버튼으로 켜고 끔 (이 브라우저 + 로그인한 직원별로 localStorage 에 저장)
 * - 새 메시지 확인은 common.js 의 안 읽음 배지 요청(/chat/unreadCount)에 얹어서 함
 * - 업무 알림(담당자 지정·댓글·완료)도 메신저 메시지로 오므로 여기서 같이 뜸
 * - 인트라넷 탭이 하나라도 열려 있어야 동작, HTTPS(또는 localhost) 에서만 동작
 */
(function ($) {
    'use strict';

    var $btn = $('#notifyToggle');
    if (!$btn.length) { return; }

    var KEY_ON     = 'notifyOn_' + $btn.data('member');
    var KEY_LAST   = 'notifyLast_' + $btn.data('member');    // 어디까지 알렸는지 (메시지 번호, 탭끼리 공유)
    var MAX_POPUP  = 3;                                      // 한 번에 이보다 많은 방이면 하나로 묶음
    var bSupported = window.isSecureContext && 'Notification' in window;
    var oWorker    = null;

    function getVal(cKey) { try { return localStorage.getItem(cKey); } catch (e) { return null; } }
    function setVal(cKey, cVal) {
        try {
            if (cVal === null) { localStorage.removeItem(cKey); } else { localStorage.setItem(cKey, cVal); }
        } catch (e) { /* 저장소를 못 쓰면 알림 꺼진 상태로 둠 */ }
    }

    function isOn() {
        return bSupported && Notification.permission === 'granted' && getVal(KEY_ON) === 'Y';
    }

    // 알림 하나 띄우기 → 성공 여부 (안드로이드 크롬은 이 방식을 지원하지 않아 예외 발생)
    function show(cTitle, cBody, cTag, cUrl) {
        try {
            var oIcon = document.querySelector('link[rel="icon"]');
            var oNoti = new Notification(cTitle, { body: cBody, tag: cTag, renotify: true, icon: oIcon ? oIcon.href : undefined });
            oNoti.onclick = function () {
                window.focus();
                // 새 탭으로 열기 : 지금 탭에서 쓰던 글이 날아가지 않게
                if (cUrl) { window.open(cUrl, '_blank'); }
                oNoti.close();
            };
            return true;
        } catch (e) {
            return false;
        }
    }

    // 오래 숨겨 둔 탭은 크롬이 타이머를 1분에 한 번으로 늦춤 → 워커 타이머로 30초 유지
    function syncWorker() {
        if (!isOn()) {
            if (oWorker) { oWorker.terminate(); oWorker = null; }
            return;
        }
        if (oWorker) { return; }
        try {
            var cUrl = URL.createObjectURL(new Blob(['setInterval(function () { postMessage(1); }, 30000);'], { type: 'text/javascript' }));
            oWorker = new Worker(cUrl);
            oWorker.onmessage = function () {
                if (document.visibilityState !== 'visible' && window.refreshChatBadge) { window.refreshChatBadge(); }
            };
        } catch (e) { /* 워커를 못 쓰면 일반 타이머로만 동작 */ }
    }

    function render() {
        var bOn = isOn();
        $btn.attr({ title: bOn ? '크롬 알림 끄기' : '크롬 알림 켜기', 'aria-pressed': bOn ? 'true' : 'false' });
        $btn.find('i').attr('class', bOn ? 'far fa-bell' : 'far fa-bell-slash');
        $btn.find('span').text(bOn ? '알림 켜짐' : '알림 켜기');
        syncWorker();
    }

    function turnOn() {
        setVal(KEY_LAST, null);      // 켜기 전에 쌓인 메시지는 알리지 않음
        setVal(KEY_ON, 'Y');
        if (!show('알림이 켜졌습니다', '새 메시지와 업무 소식을 알려 드립니다.', 'notify-on', '')) {
            setVal(KEY_ON, null);
            alert('이 브라우저에서는 알림을 쓸 수 없습니다. PC 크롬에서 이용해 주세요.');
        }
        render();
        if (window.refreshChatBadge) { window.refreshChatBadge(); }
    }

    $btn.on('click', function (e) {
        e.preventDefault();

        if (!bSupported) {
            alert('알림은 https:// 주소로 접속했을 때만 쓸 수 있습니다.');
            return;
        }
        if (isOn()) {
            setVal(KEY_ON, null);
            render();
            return;
        }
        if (Notification.permission === 'granted') {
            turnOn();
            return;
        }
        Notification.requestPermission().then(function (cPerm) {
            if (cPerm === 'granted') { turnOn(); return; }
            if (cPerm === 'denied') {
                alert('크롬에서 이 사이트의 알림이 차단되어 있습니다.\n주소창 왼쪽 아이콘 > 사이트 설정 > 알림 을 "허용" 으로 바꾼 뒤 새로고침해 주세요.');
            }
        });
    });

    // 다른 탭에서 켜고 끈 것 반영
    window.addEventListener('storage', function (e) { if (e.key === KEY_ON) { render(); } });

    window.IntranetNotify = {
        /**
         * 안 읽음 요청에 붙일 값 (꺼져 있으면 없음). nAfter 0 = 기준 번호만 받아 옴
         */
        param: function () {
            return isOn() ? { nAfter: getVal(KEY_LAST) || 0 } : {};
        },

        /**
         * 응답의 새 메시지 알림 (방마다 하나)
         */
        handle: function (oRes) {
            if (!isOn() || oRes.nLast === undefined) { return; }

            var cLast = getVal(KEY_LAST);
            var nLast = parseInt(cLast, 10) || 0;
            if (cLast !== null && oRes.nLast <= nLast) { return; }    // 다른 탭이 이미 알림
            setVal(KEY_LAST, String(oRes.nLast));

            var aNew = (oRes.aNew || []).filter(function (o) { return o.nMsgIdx > nLast; });
            if (aNew.length > MAX_POPUP) {
                var nSum = aNew.reduce(function (n, o) { return n + o.nCnt; }, 0);
                show('새 메시지 ' + nSum + '건', aNew.length + '개 대화방에 새 메시지가 있습니다.', 'chat-summary', '/chat');
                return;
            }
            aNew.forEach(function (o) {
                show(o.cTitle + (o.nCnt > 1 ? ' (' + o.nCnt + ')' : ''), o.cBody, 'chat-room-' + o.nRoomIdx, o.cUrl);
            });
        }
    };

    render();
})(jQuery);
