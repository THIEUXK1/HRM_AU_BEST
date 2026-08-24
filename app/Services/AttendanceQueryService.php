<?php
declare(strict_types=1);

/**
 * Service: tổng hợp trạng thái cho trang chấm công.
 * Dùng chung giữa attendance.php (render đầy đủ) và attendance_data.php (API JSON cho AJAX).
 * Không in HTML — chỉ trả mảng state cho tầng View.
 *
 * Hai chế độ:
 *   - Không có tham số 'code' -> bảng tổng hợp công của mọi nhân viên trong tháng.
 *   - Có 'code'               -> chi tiết từng ngày của một người.
 */
function resolveAttendanceListing(array $get): array
{
    $month = (string) ($get['month'] ?? date('Y-m'));

    // Chặn ở đây chứ không chỉ đặt min= trên ô chọn: thuộc tính min chỉ là gợi ý của trình
    // duyệt, gõ thẳng ?month=2023-05 vào URL vẫn lọt. Xem lý do chọn mốc ở config.
    $periodMin = $GLOBALS['config']['app']['period_min'] ?? null;
    if ($periodMin !== null && $month < $periodMin) {
        $month = $periodMin;
    }

    [$from, $to] = monthRange($month);
    $month = substr($from, 0, 7);   // chuẩn hoá lại nếu tham số không hợp lệ

    $filters = [
        'q'       => trim((string) ($get['q'] ?? '')),
        'dept'    => (string) ($get['dept'] ?? ''),
        'ltd'     => (string) ($get['ltd'] ?? ''),
        'status'  => (string) ($get['status'] ?? 'active'),
        'sort'    => (string) ($get['sort'] ?? 'employee_code'),
        // Mặc định đảo ngược danh sách: bản ghi cuối (mã lớn nhất) lên đầu.
        'dir'     => (string) ($get['dir'] ?? 'desc'),
        'month'   => $month,
        'vn_only' => ($get['scope'] ?? 'vn') === 'vn',
        // Ẩn người không còn chấm công từ mốc này — xem app.punch_since ở config.
        'punch_since' => $GLOBALS['config']['app']['punch_since'] ?? '',
    ];

    $code = trim((string) ($get['code'] ?? ''));

    // Số dòng/trang: giống trang nhân viên — mặc định auto-fit theo màn hình, cookie 'pp'.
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
        $max     = $isManual ? 1000 : 200;
        $perPage = max(5, min($max, (int) $ppEffective));
    }

    $page = currentPage();

    $emp = null; $daily = []; $rows = [];
    $total = 0; $pages = 1; $summary = [];

    try {
        if ($code !== '') {
            // --- Chế độ chi tiết một người ---
            $emp   = findEmployeeBrief($code);
            $daily = $emp ? listAttendanceDaily($code, $from, $to, $GLOBALS['config']['app']['ignore_sensor_ids'] ?? []) : [];

            $minutes = array_sum(array_map(
                static fn($r) => (int) ($r['work_minutes'] ?? 0),
                $daily
            ));
            $summary = [
                'days_present'  => count($daily),
                'total_minutes' => $minutes,
                'days_partial'  => count(array_filter($daily, static fn($r) => (int) $r['punch_count'] === 1)),
            ];
        } else {
            // --- Chế độ tổng hợp toàn bộ ---
            $total = countAttendanceEmployees($filters);
            if ($showAll) {
                $perPage = max(1, $total);
            }
            $pages = max(1, (int) ceil($total / $perPage));
            $page  = min($page, $pages);
            $rows  = listAttendanceEmployees($filters, $from, $to, $page, $perPage, $GLOBALS['config']['app']['ignore_sensor_ids'] ?? []);
        }

        $depts = listAttendanceDepartments($filters);
        $error = null;
    } catch (Throwable $ex) {
        $error = $ex->getMessage();
        $depts = [];
    }

    return compact(
        'filters', 'month', 'from', 'to', 'code', 'emp', 'daily', 'summary',
        'rows', 'depts', 'page', 'pages', 'total', 'perPage',
        'ppEffective', 'showAll', 'isManual', 'error', 'periodMin'
    );
}

/**
 * Service cho bảng công dạng lịch: mỗi nhân viên một dòng, mỗi ngày trong tháng một cột.
 * Dùng chung giữa timesheet.php và timesheet_data.php.
 */
function resolveTimesheetListing(array $get): array
{
    // Dùng lại toàn bộ logic lọc/phân trang/số dòng của trang chấm công.
    // Bỏ 'code' để luôn ở chế độ danh sách — bảng lịch không có chế độ xem một người.
    unset($get['code']);
    $state = resolveAttendanceListing($get);

    $days = [];
    $cursor = strtotime($state['from']);
    $last   = strtotime($state['to']);
    while ($cursor <= $last) {
        $days[] = [
            'date'       => date('Y-m-d', $cursor),
            'day'        => (int) date('j', $cursor),
            'dow'        => ['Sun' => 'CN', 'Mon' => 'T2', 'Tue' => 'T3', 'Wed' => 'T4',
                             'Thu' => 'T5', 'Fri' => 'T6', 'Sat' => 'T7'][date('D', $cursor)],
            'is_weekend' => in_array(date('D', $cursor), ['Sat', 'Sun'], true),
        ];
        $cursor = strtotime('+1 day', $cursor);
    }

    $state['days'] = $days;
    $state['grid'] = [];

    // Khoảng tháng ô chọn kỳ cho phép — theo dữ liệu quẹt thẻ, không theo phân ca.
    try {
        $state['punchRange'] = punchMonthRange();
    } catch (Throwable $ex) {
        $state['punchRange'] = [null, null];
    }

    // Không cho lùi trước sàn kỳ, kể cả khi máy chấm công có dữ liệu cũ hơn.
    $min = $state['periodMin'] ?? null;
    if ($min !== null && ($state['punchRange'][0] === null || $state['punchRange'][0] < $min)) {
        $state['punchRange'][0] = $min;
    }

    // Kỳ liền trước / liền sau cho hai nút chuyển nhanh. Để rỗng khi đã chạm mép khoảng cho
    // phép — template dựa vào đó để hiện nút mờ thay vì link chết.
    [$lo, $hi] = $state['punchRange'];
    $prev = addMonthsToPeriod($state['month'], -1);
    $next = addMonthsToPeriod($state['month'], 1);

    $state['monthPrev'] = (!$lo || $prev >= $lo) ? $prev : '';
    $state['monthNext'] = (!$hi || $next <= $hi) ? $next : '';

    if (!$state['error'] && $state['rows']) {
        try {
            $state['grid'] = listTimesheetDaily(
                array_column($state['rows'], 'zk_userid'),
                $state['from'],
                $state['to'],
                $GLOBALS['config']['app']['ignore_sensor_ids'] ?? []
            );
        } catch (Throwable $ex) {
            $state['error'] = $ex->getMessage();
        }
    }

    return $state;
}

/**
 * Kỳ 'YYYY-MM' cộng/trừ delta tháng.
 *
 * Cộng trên NGÀY 1 của kỳ, không phải trên ngày bất kỳ: strtotime('+1 month') tính từ 31/01
 * ra 03/03, sẽ nhảy cóc mất một kỳ ở các tháng 30/31 ngày.
 */
function addMonthsToPeriod(string $month, int $delta): string
{
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        return '';
    }

    return date('Y-m', (int) strtotime($month . '-01 ' . ($delta >= 0 ? '+' : '-') . abs($delta) . ' month'));
}
