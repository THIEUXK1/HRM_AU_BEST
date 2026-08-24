<?php
declare(strict_types=1);

/**
 * Service: tổng hợp trạng thái lọc/phân trang từ $_GET + cookie cho trang danh sách nhân viên.
 * Dùng chung giữa employees.php (render đầy đủ) và employees_data.php (API JSON cho AJAX).
 * Không in HTML — chỉ trả mảng state cho tầng View.
 */
function resolveEmployeesListing(array $get): array
{
    $filters = [
        'q'       => trim((string) ($get['q'] ?? '')),
        'ltd'     => (string) ($get['ltd'] ?? ''),
        'dept'    => (string) ($get['dept'] ?? ''),
        'status'  => (string) ($get['status'] ?? 'active'),
        'sort'    => (string) ($get['sort'] ?? 'employee_code'),
        // Mặc định đảo ngược danh sách: bản ghi cuối (mã lớn nhất) lên đầu.
        'dir'     => (string) ($get['dir'] ?? 'desc'),
        // Mặc định chỉ hiện nhân sự Việt Nam; bỏ chọn công ty cụ thể thì vẫn giữ phạm vi VN.
        'vn_only' => ($get['scope'] ?? 'vn') === 'vn',
    ];

    // Số dòng/trang: mặc định co theo chiều cao màn hình (JS đo, tự ghi cookie 'pp' — không qua form).
    // Khi người dùng chọn thủ công qua dropdown, form luôn gửi kèm tham số 'pp' tường minh (kể cả
    // rỗng khi chọn lại "Tự động") — chỉ request đó mới được coi là lựa chọn thật và ghi cookie
    // 'pp_manual', để phân biệt với giá trị auto-fit JS tự đồng bộ (không được tính là thủ công).
    $ppSubmitted = array_key_exists('pp', $get) ? (string) $get['pp'] : null;

    if ($ppSubmitted !== null) {
        if ($ppSubmitted === '') {
            setcookie('pp', '', time() - 3600, '/');
            setcookie('pp_manual', '', time() - 3600, '/');
        } else {
            setcookie('pp', $ppSubmitted, time() + 60 * 60 * 24 * 365, '/');
            setcookie('pp_manual', '1', time() + 60 * 60 * 24 * 365, '/');
        }
        $ppEffective = $ppSubmitted;
        $isManual    = $ppSubmitted !== '';
    } else {
        $ppEffective = $_COOKIE['pp'] ?? null;
        $isManual    = ($_COOKIE['pp_manual'] ?? '') === '1';
    }

    $showAll = $isManual && $ppEffective === 'all';

    $perPage = (int) $GLOBALS['config']['app']['per_page'];
    if ($ppEffective !== null && $ppEffective !== '' && ctype_digit((string) $ppEffective)) {
        // Thủ công: cho tới 1000 dòng/trang. Auto-fit JS: giới hạn an toàn ở 200.
        $max     = $isManual ? 1000 : 200;
        $perPage = max(5, min($max, (int) $ppEffective));
    }

    $page = currentPage();

    try {
        $total = countEmployees($filters);
        if ($showAll) {
            $perPage = max(1, $total);
        }
        $pages     = max(1, (int) ceil($total / $perPage));
        $page      = min($page, $pages);
        $rows      = listEmployees($filters, $page, $perPage);
        $companies = listCompanies(!empty($filters['vn_only']));
        $depts     = listDepartments($filters);
        $error     = null;
    } catch (Throwable $ex) {
        $error = $ex->getMessage();
        $rows = $companies = $depts = [];
        $total = 0; $pages = 1;
    }

    return compact(
        'filters', 'ppEffective', 'showAll', 'isManual', 'perPage',
        'page', 'total', 'pages', 'rows', 'companies', 'depts', 'error'
    );
}
