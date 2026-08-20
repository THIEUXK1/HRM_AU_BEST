/**
 * Driver chung cho các trang danh sách chạy hoàn toàn bằng AJAX (view chỉ là view).
 *
 * Server KHÔNG render dữ liệu cho trang: nó chỉ trả cái vỏ panel rỗng. Ngay khi trang mở,
 * file này gọi endpoint JSON để lấy HTML của panel, và mọi thao tác lọc / sắp xếp / phân trang /
 * đổi số dòng sau đó cũng đi cùng một đường. Nhờ vậy chỉ có MỘT chỗ sinh HTML (panel.njk),
 * không có full page reload, và thanh địa chỉ không bao giờ bị thêm tham số.
 *
 * Cách dùng: đặt các data-attribute lên phần tử panel, JS tự đọc — nhờ vậy file này là
 * JS tĩnh, cache được, không nhúng biến server:
 *   <div class="panel" id="..." data-list-view
 *        data-endpoint="/employees/data" data-page="/employees">
 */
(function () {
    var panel = document.querySelector('[data-list-view]');
    if (!panel) { return; }

    var endpoint = panel.dataset.endpoint;
    var pageUrl  = panel.dataset.page;
    // Đường dẫn trang đăng nhập khác nhau giữa hai bản (/login của bản Node, login.php của bản
    // PHP) -> để template khai báo, mặc định giữ nguyên đường cũ cho bản Node.
    var loginUrl = panel.dataset.loginUrl || '/login';

    var qTimer = null;
    var resizeTimer = null;
    var fitTries = 0;
    // Giá trị tạm cho tới khi response đầu tiên về — server không còn in trạng thái này ra HTML.
    var state = {
        isManual: false,
        perPage: 25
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

    /**
     * Nhớ chỗ đang xem để F5 (hoặc quay lại trang từ menu) không mất gì.
     *
     * Bộ lọc vốn đã nằm trên URL, nhưng URL trơn — vào lại từ menu, hay gõ lại địa chỉ — thì
     * mất sạch; còn vị trí cuộn thì URL không mang được. Dùng sessionStorage nên mỗi tab nhớ
     * riêng, đóng trình duyệt là quên: đúng nghĩa "chỗ tôi đang làm dở".
     */
    var STORE_KEY = 'list-view:' + pageUrl;
    var scrollTimer = null;

    // Trạng thái lọc hiện tại KHÔNG nằm trên URL (xem ghi chú ở load()) nên phải tự giữ ở đây.
    // Chỉ lần vào trang đầu tiên mới đọc từ URL — để link chia sẻ vẫn mở đúng thứ được chia sẻ.
    var curQs = location.search.replace(/^\?/, '');

    function readSaved() {
        // sessionStorage bị chặn (chế độ riêng tư) thì thôi, đừng vỡ trang.
        try {
            return JSON.parse(sessionStorage.getItem(STORE_KEY) || 'null');
        } catch (err) {
            return null;
        }
    }

    function saveNow() {
        var wrap = panel.querySelector('.table-wrap');
        try {
            sessionStorage.setItem(STORE_KEY, JSON.stringify({
                qs: curQs,
                top: wrap ? wrap.scrollTop : 0,
                left: wrap ? wrap.scrollLeft : 0,
                y: window.scrollY || 0
            }));
        } catch (err) {}
    }

    /**
     * Đưa bảng về đúng chỗ đã lưu. Đợi 2 lần rAF cho bảng dựng xong bề rộng cột rồi mới cuộn —
     * cuộn sớm thì bảng còn hẹp, vị trí ngang sẽ trượt.
     */
    function applyScroll() {
        var want = readSaved();
        if (!want || want.qs !== curQs) { return; }

        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                var wrap = panel.querySelector('.table-wrap');
                if (wrap) {
                    wrap.scrollTop  = want.top || 0;
                    wrap.scrollLeft = want.left || 0;
                }
                window.scrollTo(0, want.y || 0);
            });
        });
    }

    // Cuộn trong bảng: phần tử bị thay sau mỗi lần lọc nên nghe ở pha capture trên document.
    document.addEventListener('scroll', function (e) {
        if (e.target !== document && !inPanel(e.target)) { return; }
        clearTimeout(scrollTimer);
        scrollTimer = setTimeout(saveNow, 200);
    }, true);

    // Chốt lại ngay trước khi rời trang: F5 xảy ra nhanh hơn debounce ở trên.
    window.addEventListener('pagehide', saveNow);

    /**
     * Nạp lại panel bằng AJAX. `remember` = có ghi lại chỗ đang xem hay không.
     *
     * Cố tình KHÔNG đụng vào history/URL: thanh địa chỉ phải luôn sạch (`/timesheet`), thao tác
     * lọc là chuyện của view. Trạng thái giữ ở `curQs` + sessionStorage nên F5 hay vào lại từ
     * menu vẫn đúng chỗ cũ. Đánh đổi: nút Back rời khỏi trang thay vì lùi một bước lọc, và URL
     * không còn chia sẻ được bộ lọc đang xem.
     */
    /**
     * Báo lỗi ngay trong panel thay vì điều hướng thật.
     *
     * Trước đây lỗi nạp -> `location.href` = trang kèm query: vừa reload vừa nhét tham số vào
     * thanh địa chỉ, mà reload cũng không chữa được lỗi. Giữ nguyên bảng đang có, chỉ chèn dải
     * cảnh báo lên đầu; lần nạp thành công kế tiếp thay innerHTML là dải này tự biến mất.
     */
    function showError(err) {
        var box = panel.querySelector('[data-list-error]');
        if (!box) {
            box = document.createElement('div');
            box.className = 'alert alert-error';
            box.setAttribute('data-list-error', '');
            panel.insertBefore(box, panel.firstChild);
        }
        box.textContent = 'Không nạp được dữ liệu: ' + ((err && err.message) || 'lỗi mạng')
                        + '. Thử lọc lại; nếu vẫn lỗi thì xem log server.';
        if (window.console) { console.error('[list-view] ' + endpoint, err); }
    }

    function load(qs, remember) {
        fetch(endpoint + (qs ? '?' + qs : ''), { credentials: 'same-origin' })
            .then(function (r) {
                // Phiên đăng nhập hết hạn giữa chừng — về trang đăng nhập thay vì đổ JSON lỗi vào
                // panel, kèm 'next' để đăng nhập xong quay lại đúng trang (bộ lọc nằm ở sessionStorage).
                if (r.status === 401) {
                    location.href = loginUrl + '?next=' + encodeURIComponent(pageUrl);
                    return null;
                }
                // Lỗi server trả trang HTML -> r.json() sẽ ném lỗi khó hiểu. Nêu thẳng mã HTTP.
                if (!r.ok) { throw new Error('HTTP ' + r.status); }
                return r.json();
            })
            .then(function (data) {
                if (!data) { return; }
                var focused = captureFocus();
                panel.innerHTML = data.html;
                restoreFocus(focused);
                state.isManual = data.isManual;
                state.perPage  = data.perPage;
                curQs = qs;
                if (remember) {
                    // Vừa lọc / đổi trang -> ghi đè chỗ cũ ngay, bảng mới thì cuộn cũ hết nghĩa.
                    saveNow();
                }
                applyScroll();
                autoFit();
            })
            .catch(showError);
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
        // Công tắc (checkbox) cũng lọc ngay như dropdown — bấm xong còn phải bấm "Lọc" là thừa.
        var isPicker = el.tagName === 'SELECT'
                    || (el.tagName === 'INPUT' && (el.type === 'month' || el.type === 'date' || el.type === 'checkbox'));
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

    // ----- Công tắc chuẩn hoá ở layout: nạp lại bảng với cookie mới, URL không đổi -----
    window.addEventListener('hrm:norm-changed', function () {
        load(curQs, false);
    });

    // Không có handler popstate: trang không đẩy gì vào history nên cũng không có bước nào để lùi.

    // ----- Nạp dữ liệu lần đầu -----
    // Vỏ panel từ server là rỗng nên luôn phải nạp, không có nhánh "đã có sẵn dữ liệu".
    // Tham số trên URL THẮNG bộ lọc đã lưu: link chia sẻ phải mở ra đúng thứ được chia sẻ.
    (function boot() {
        var saved = readSaved();
        load(curQs || (saved && saved.qs) || '', false);
    })();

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
                load(curQs, false);
            });
        });
    }

    // Không gọi autoFit() ở đây: lúc này panel còn rỗng, chưa có dòng nào để đo.
    // load() tự gọi sau mỗi lần nạp, kể cả lần đầu.

    window.addEventListener('resize', function () {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(function () {
            fitTries = 0;
            autoFit();
        }, 400);
    });
})();
