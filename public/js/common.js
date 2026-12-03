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

})(jQuery);
