/**
 * Hộp thoại "lượt quẹt của một ngày" cho hai lưới bảng công.
 *
 * Ấn vào một ô ngày -> nạp fragment qua endpoint, đổ vào vỏ modal có sẵn trong trang.
 * Dùng chung cho bản Node và bản PHP: đường dẫn endpoint đọc từ data-punch-endpoint, không
 * hardcode.
 *
 * Listener gắn trên document vì list-view.js thay toàn bộ innerHTML của panel sau mỗi lần lọc —
 * listener gắn thẳng vào ô sẽ chết ngay lần lọc đầu tiên.
 */
(function () {
    var modal = document.getElementById('punch-modal');
    if (!modal) { return; }

    var endpoint = modal.dataset.punchEndpoint || '/timesheet/punches';
    var body     = modal.querySelector('[data-punch-body]');
    var lastCell = null;
    var seq      = 0;

    function open() {
        modal.hidden = false;
        document.body.classList.add('has-modal');
    }

    function close() {
        modal.hidden = true;
        document.body.classList.remove('has-modal');
        // Trả tiêu điểm về ô vừa xem để bàn phím không nhảy về đầu bảng.
        if (lastCell && document.contains(lastCell)) { lastCell.focus(); }
    }

    function fail(message) {
        body.innerHTML = '';
        var box = document.createElement('div');
        box.className = 'alert alert-error';
        box.textContent = 'Không xem được lượt quẹt: ' + message + '.';
        body.appendChild(box);
    }

    function load(code, date) {
        // Mỗi lần mở tăng một số: người dùng bấm nhanh sang ô khác thì kết quả về muộn của ô cũ
        // không được phép ghi đè ô đang xem.
        seq += 1;
        var mine = seq;

        body.innerHTML = '<div class="empty">Đang tải…</div>';

        fetch(endpoint + '?code=' + encodeURIComponent(code) + '&date=' + encodeURIComponent(date),
              { credentials: 'same-origin' })
            .then(function (r) {
                if (r.status === 401) {
                    // Phiên hết hạn giữa chừng: về trang đăng nhập như list-view.js vẫn làm.
                    location.reload();
                    return null;
                }
                if (!r.ok) { throw new Error('HTTP ' + r.status); }
                return r.json();
            })
            .then(function (data) {
                if (!data || mine !== seq) { return; }
                body.innerHTML = data.html;
            })
            .catch(function (err) {
                if (mine !== seq) { return; }
                fail((err && err.message) || 'lỗi mạng');
            });
    }

    document.addEventListener('click', function (e) {
        var closer = e.target.closest('[data-punch-close]');
        if (closer && modal.contains(closer)) {
            close();
            return;
        }

        var cell = e.target.closest('[data-punch-cell]');
        if (!cell) { return; }

        var code = cell.dataset.code;
        var date = cell.dataset.date;
        if (!code || !date) { return; }

        lastCell = cell;
        open();
        load(code, date);
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && !modal.hidden) { close(); }
    });
})();
