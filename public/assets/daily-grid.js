/**
 * Ẩn/hiện khối chú thích của bảng công theo ngày.
 *
 * Cờ đặt trên <body> chứ không phải trong khối chú thích: list-view.js thay toàn bộ innerHTML
 * của #dailygrid-panel sau mỗi lần lọc, nên trạng thái để trong đó sẽ mất sau lần nạp đầu tiên.
 */
(function () {
    var KEY  = 'dg-legend-hidden';
    var CLS  = 'is-legend-hidden';
    var body = document.body;

    function store(hidden) {
        // localStorage có thể bị chặn (chế độ riêng tư) — mất chỗ nhớ thì thôi, đừng vỡ trang.
        try {
            localStorage.setItem(KEY, hidden ? '1' : '0');
        } catch (err) {}
    }

    function restore() {
        try {
            return localStorage.getItem(KEY) === '1';
        } catch (err) {
            return false;
        }
    }

    body.classList.toggle(CLS, restore());

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-legend-toggle]');
        if (!btn) { return; }

        var hidden = !body.classList.contains(CLS);
        body.classList.toggle(CLS, hidden);
        store(hidden);

        // Khối chú thích chiếm chiều cao thật, ẩn đi là bảng có thêm chỗ -> để list-view.js
        // tính lại số dòng vừa màn hình bằng chính đường resize sẵn có của nó.
        window.dispatchEvent(new Event('resize'));
    });
})();
