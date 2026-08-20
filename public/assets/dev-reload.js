/* Live-reload lúc phát triển: nghe SSE từ server, sửa CSS thì thay nóng, còn lại nạp lại trang. */
(function () {
    if (!window.EventSource) return;

    var lost = false;
    var src = new EventSource('/__dev/reload');

    src.onmessage = function (ev) {
        if (/\.css$/i.test(ev.data)) {
            swapCss();
            return;
        }
        location.reload();
    };

    src.onopen = function () {
        // Mất kết nối rồi nối lại = server vừa khởi động lại (node --watch) -> code mới, nạp lại trang.
        if (lost) location.reload();
    };

    src.onerror = function () {
        lost = true;
    };

    /* Đổi query của <link> để trình duyệt tải lại CSS mà không mất trạng thái trang. */
    function swapCss() {
        var links = document.querySelectorAll('link[rel="stylesheet"]');
        for (var i = 0; i < links.length; i++) {
            var href = links[i].href.split('?')[0];
            links[i].href = href + '?v=' + Date.now();
        }
    }
})();
