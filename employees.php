<?php
declare(strict_types=1);

require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/EmployeeRepository.php';
require __DIR__ . '/src/employees_query.php';

$pageTitle = 'Danh sách nhân viên';
$bodyClass = 'page-fit';

extract(resolveEmployeesListing($_GET));

require __DIR__ . '/includes/header.php';
?>

<div class="panel" id="employees-panel">
<?php require __DIR__ . '/src/employees_panel.php'; ?>
</div>

<script>
/**
 * Toàn bộ tương tác của trang (lọc, sắp xếp, phân trang, đổi số dòng/trang) chạy qua AJAX —
 * employees.php chỉ render khung ban đầu, employees_data.php là API trả lại HTML của #employees-panel.
 * Không còn full page reload khi thao tác trong trang này.
 */
(function () {
    var panel = document.getElementById('employees-panel');
    var qTimer = null;
    var resizeTimer = null;
    var fitTries = 0;
    var state = {
        isManual: <?= $isManual ? 'true' : 'false' ?>,
        perPage: <?= (int) $perPage ?>
    };

    function buildQs(form) {
        var params = new URLSearchParams(new FormData(form));
        // Bỏ tham số rỗng cho URL gọn — riêng 'pp' luôn giữ lại (kể cả rỗng) để server biết
        // đây là lựa chọn tường minh "Vừa màn hình (tự động)", không phải do thiếu tham số.
        Array.from(params.keys()).forEach(function (k) {
            if (k !== 'pp' && params.get(k) === '') { params.delete(k); }
        });
        return params.toString();
    }

    function load(qs, push) {
        fetch('employees_data.php' + (qs ? '?' + qs : ''), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                panel.innerHTML = data.html;
                state.isManual = data.isManual;
                state.perPage  = data.perPage;
                if (push) {
                    history.pushState({ qs: qs }, '', 'employees.php' + (qs ? '?' + qs : ''));
                }
                autoFit();
            })
            .catch(function () {
                // Mất kết nối / lỗi mạng — chuyển sang điều hướng thật để không kẹt trang.
                location.href = 'employees.php' + (qs ? '?' + qs : '');
            });
    }

    // ----- Form lọc: submit / đổi dropdown / gõ tìm kiếm -----
    document.addEventListener('submit', function (e) {
        if (!e.target.matches('#employees-panel form.filters')) { return; }
        e.preventDefault();
        load(buildQs(e.target), true);
    });
    document.addEventListener('change', function (e) {
        if (e.target.tagName === 'SELECT' && e.target.closest('#employees-panel form.filters')) {
            submitForm(e.target.form);
        }
    });
    document.addEventListener('input', function (e) {
        if (e.target.id === 'q' && e.target.closest('#employees-panel')) {
            clearTimeout(qTimer);
            qTimer = setTimeout(function () { submitForm(e.target.form); }, 500);
        }
    });
    function submitForm(form) {
        if (form.requestSubmit) { form.requestSubmit(); } else { form.submit(); }
    }

    // ----- Link nội bộ: sắp xếp / phân trang / đổi phạm vi / xoá lọc -----
    document.addEventListener('click', function (e) {
        var a = e.target.closest('#employees-panel a[href]');
        if (!a) { return; }
        var href = a.getAttribute('href');
        if (!href || href.indexOf('employee.php?') === 0) { return; } // link "Chi tiết" mở trang riêng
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
                var thead = panel.querySelector('#employee-table thead');
                var row   = panel.querySelector('#employee-table tbody tr[data-row]');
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
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
