<?php
declare(strict_types=1);

/**
 * Service: gom trạng thái lọc/phân trang cho trang nhật ký truy cập.
 * Dùng chung giữa access-logs.php và access-logs_data.php. Không in HTML.
 */

/** Các hành động được ghi nhận — đổ vào dropdown lọc và dùng để chặn giá trị lạ. */
const LOG_ACTIONS = [
    'view'           => 'Xem dữ liệu',
    'login'          => 'Đăng nhập',
    'logout'         => 'Đăng xuất',
    'login_failed'   => 'Đăng nhập thất bại',
    'password_change' => 'Đổi mật khẩu',
];

function resolveAccessLogsListing(array $get): array
{
    $action = (string) ($get['action'] ?? '');

    $filters = [
        'q'      => trim((string) ($get['q'] ?? '')),
        'user'   => (string) ($get['user'] ?? ''),
        // Chỉ nhận hành động có trong bảng trên — giá trị lạ coi như không lọc.
        'action' => isset(LOG_ACTIONS[$action]) ? $action : '',
        'from'   => logDateOrEmpty((string) ($get['from'] ?? '')),
        'to'     => logDateOrEmpty((string) ($get['to'] ?? '')),
        'sort'   => (string) ($get['sort'] ?? 'occurred_at'),
        'dir'    => (string) ($get['dir'] ?? 'desc'),
    ];

    // Giữ nguyên quy ước số dòng/trang của các trang danh sách khác (cookie pp / pp_manual).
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

    // Nhật ký có thể lên hàng trăm nghìn dòng -> không cho "tất cả".
    $showAll = false;

    $perPage = (int) $GLOBALS['config']['app']['per_page'];
    if ($ppEffective !== null && $ppEffective !== '' && ctype_digit((string) $ppEffective)) {
        $max     = $isManual ? 1000 : 200;
        $perPage = max(5, min($max, (int) $ppEffective));
    }

    $page = currentPage();

    try {
        $total = countAccessLogs($filters);
        $pages = max(1, (int) ceil($total / $perPage));
        $page  = min($page, $pages);
        $rows  = listAccessLogs($filters, $page, $perPage);
        $users = listLogUsernames();
        $error = null;
    } catch (Throwable $ex) {
        $error = $ex->getMessage();
        $rows = $users = [];
        $total = 0; $pages = 1;
    }

    return compact(
        'filters', 'ppEffective', 'showAll', 'isManual', 'perPage',
        'page', 'total', 'pages', 'rows', 'users', 'error'
    );
}

/** Nhận ngày dạng yyyy-mm-dd (input type=date), sai định dạng thì bỏ qua bộ lọc. */
function logDateOrEmpty(string $value): string
{
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? $value : '';
}
