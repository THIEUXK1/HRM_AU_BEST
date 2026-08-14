/**
 * Driver chung cho các trang danh sách chạy hoàn toàn bằng AJAX (view chỉ là view).
 * Trang chủ chỉ render khung ban đầu; mọi thao tác lọc / sắp xếp / phân trang / đổi số dòng
 * đều gọi endpoint JSON rồi thay HTML bên trong panel. Không có full page reload.
 *
 * Cách dùng: đặt các data-attribute lên phần tử panel, JS tự đọc — nhờ vậy file này là
 * JS tĩnh, cache được, không nhúng biến PHP:
 *   <div class="panel" id="..." data-list-view
 *        data-endpoint="employees_data.php" data-page="employees.php"
 *        data-per-page="25" data-is-manual="0">
 */
(function () {
    var panel = document.querySelector('[data-list-view]');
    if (!panel) { return; }

    var endpoint = panel.dataset.endpoint;
    var pageUrl  = panel.dataset.page;

    var qTimer = null;
    var resizeTimer = null;
    var fitTries = 0;
    var state = {
        isManual: panel.dataset.isManual === '1',
        perPage: parseInt(panel.dataset.perPage, 10) || 25
    };

    function inPanel(el) {
        return el && panel.contains(el);
    }

    function buildQs(form) {
        var params = new URLSearchParams(new FormData(form));
        // Bỏ tham số rỗng cho URL gọn — riêng 'pp' luôn giữ lại (kể cả rỗng) để server biết
        // đây là lựa chọn tường minh "Vừa màn hình (tự động)", không phải do thiếu tham số.
        Array.from(params.keys()).forEach(function (k) {
            if (k !== 'pp' && params.get(k) === '') { params.delete(k); }
        });
        return params.toString();
    }

    /**
     * Ghi lại ô đang gõ trước khi thay innerHTML và khôi phục sau đó — nếu không, ô tìm kiếm
     * bị huỷ cùng DOM cũ nên mất focus và không gõ tiếp được. Giá trị lấy ngay lúc thay DOM
     * để giữ cả những ký tự người dùng gõ thêm trong lúc chờ response.
     */
    function captureFocus() {
        var el = document.activeElement;
        if (!inPanel(el) || (el.tagName !== 'INPUT' && el.tagName !== 'SELECT')) {
            return null;
        }
        return {
            id: el.id,
            value: el.value,
            start: typeof el.selectionStart === 'number' ? el.selectionStart : null,
            end: typeof el.selectionEnd === 'number' ? el.selectionEnd : null
        };
    }

    function restoreFocus(info) {
        if (!info || !info.id) { return; }
        var el = panel.querySelector('#' + info.id);
        if (!el) { return; }
        if (el.value !== info.value) { el.value = info.value; }
        el.focus();
        if (info.start !== null && el.setSelectionRange) {
            el.setSelectionRange(info.start, info.end);
        }
    }

    function load(qs, push) {
        fetch(endpoint + (qs ? '?' + qs : ''), { credentials: 'same-origin' })
            .then(function (r) {
                // Phiên đăng nhập hết hạn giữa chừng — về trang đăng nhập thay vì đổ JSON lỗi vào panel.
                if (r.status === 401) { location.href = 'login.php'; return null; }
                return r.json();
            })
            .then(function (data) {
                if (!data) { return; }
                var focused = captureFocus();
                panel.innerHTML = data.html;
                restoreFocus(focused);
                state.isManual = data.isManual;
                state.perPage  = data.perPage;
                if (push) {
                    history.pushState({ qs: qs }, '', pageUrl + (qs ? '?' + qs : ''));
                }
                autoFit();
            })
            .catch(function () {
                // Mất kết nối / lỗi mạng — chuyển sang điều hướng thật để không kẹt trang.
                location.href = pageUrl + (qs ? '?' + qs : '');
            });
    }

    // ----- Form lọc: submit / đổi dropdown / gõ tìm kiếm -----
    document.addEventListener('submit', function (e) {
        if (!inPanel(e.target) || !e.target.matches('form.filters')) { return; }
        e.preventDefault();
        load(buildQs(e.target), true);
    });
    document.addEventListener('change', function (e) {
        var el = e.target;
        if (!inPanel(el) || !el.closest('form.filters')) { return; }
        var isPicker = el.tagName === 'SELECT'
                    || (el.tagName === 'INPUT' && (el.type === 'month' || el.type === 'date'));
        if (isPicker) { submitForm(el.form); }
    });
    document.addEventListener('input', function (e) {
        if (e.target.id !== 'q' || !inPanel(e.target)) { return; }
        // Đang ghép chữ bằng bộ gõ (IME) thì chờ gõ xong mới lọc, tránh thay DOM giữa chừng.
        if (e.isComposing) { return; }
        scheduleSearch(e.target);
    });
    document.addEventListener('compositionend', function (e) {
        if (e.target.id === 'q' && inPanel(e.target)) {
            scheduleSearch(e.target);
        }
    });
    function scheduleSearch(input) {
        clearTimeout(qTimer);
        qTimer = setTimeout(function () { submitForm(input.form); }, 500);
    }
    function submitForm(form) {
        if (form.requestSubmit) { form.requestSubmit(); } else { form.submit(); }
    }

    // ----- Link nội bộ: sắp xếp / phân trang / xoá lọc / xem chi tiết trong trang -----
    document.addEventListener('click', function (e) {
        var a = e.target.closest('a[href]');
        if (!a || !inPanel(a)) { return; }
        var href = a.getAttribute('href');
        if (!href) { return; }

        // Chỉ chặn link ở lại trong trang này; link sang trang khác giữ điều hướng bình thường.
        var isInternal = href.indexOf('?') === 0 || href === pageUrl || href.indexOf(pageUrl + '?') === 0;
        if (!isInternal) { return; }

        e.preventDefault();
        var qs = href.indexOf('?') === 0 ? href.slice(1) : (href.split('?')[1] || '');
        load(qs, true);
    });

    // ----- Nút back/forward trình duyệt -----
    window.addEventListener('popstate', function (e) {
        var qs = (e.state && typeof e.state.qs === 'string') ? e.state.qs : location.search.replace(/^\?/, '');
        load(qs, false);
    });
    history.replaceState({ qs: location.search.replace(/^\?/, '') }, '', location.href);

    // ----- Auto-fit: co số dòng/trang theo chiều cao khả dụng khi đang ở chế độ tự động -----
    function autoFit() {
        if (state.isManual) { fitTries = 0; return; }

        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                var wrap  = panel.querySelector('.table-wrap');
                var thead = panel.querySelector('table thead');
                var row   = panel.querySelector('table tbody tr[data-row]');
                if (!wrap || !thead || !row) { fitTries = 0; return; }

                var rowH = row.getBoundingClientRect().height;
                if (!rowH) { return; }

                var avail = wrap.clientHeight - thead.getBoundingClientRect().height;
                var fit   = Math.max(5, Math.min(200, Math.floor(avail / rowH)));

                if (fit === state.perPage) { fitTries = 0; return; }
                if (fitTries >= 4) { fitTries = 0; return; }
                fitTries++;

                document.cookie = 'pp=' + fit + ';path=/;max-age=' + (60 * 60 * 24 * 30);
                // Nạp lại đúng bộ lọc hiện tại (không đổi URL) — cookie mới sẽ tự áp dụng phía server.
                load(location.search.replace(/^\?/, ''), false);
            });
        });
    }

    autoFit();

    window.addEventListener('resize', function () {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(function () {
            fitTries = 0;
            autoFit();
        }, 400);
    });
})();
