/**
 * Công tắc "Chuẩn hoá 66h/tuần" ở thanh trên: lựa chọn của CẢ HỆ THỐNG, không của riêng trang.
 *
 * Trạng thái nằm ở cookie 'norm' (giống cookie 'pp' của số dòng/trang) nên mọi trang và mọi
 * endpoint AJAX đọc cùng một chỗ, không phải kéo tham số qua từng URL.
 */
(function () {
    var COOKIE_MAX_AGE = 365 * 24 * 60 * 60; // giây

    document.addEventListener('change', function (e) {
        var box = e.target;
        if (!box.matches || !box.matches('[data-norm-switch]')) { return; }

        // Ghi hẳn '0' khi tắt chứ không xoá cookie: mặc định của hệ thống là BẬT, xoá cookie
        // sẽ làm công tắc tự bật lại ở lần vào sau.
        document.cookie = 'norm=' + (box.checked ? '1' : '0') + ';path=/;max-age=' + COOKIE_MAX_AGE;

        // Trang danh sách tự nạp lại bảng qua AJAX; trang khác thì không có gì để vẽ lại.
        if (document.querySelector('[data-list-view]')) {
            window.dispatchEvent(new Event('hrm:norm-changed'));
        }
    });
})();

(function () {
    var html = document.documentElement;
    var btn = document.getElementById('sidebarToggle');
    if (!btn) return;

    function apply() {
        var collapsed = html.classList.contains('sidebar-collapsed');
        btn.textContent = collapsed ? '›' : '‹';
        btn.title = collapsed ? 'Mở rộng menu' : 'Thu gọn menu';
    }

    btn.addEventListener('click', function () {
        html.classList.toggle('sidebar-collapsed');
        localStorage.setItem('sidebarCollapsed', html.classList.contains('sidebar-collapsed') ? '1' : '0');
        apply();
    });

    apply();
})();
