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
