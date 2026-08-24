<?php
declare(strict_types=1);

/**
 * Truy vấn dữ liệu chấm công đã đồng bộ từ ZKTime:
 *   dbo.zk_checkinout       — từng lượt quẹt thẻ
 *   dbo.zk_attendance_daily — tổng hợp mỗi người / mỗi ngày
 *
 * Nối với nhân viên qua zk_userid (KHÔNG lưu employee_code trong 2 bảng đó).
 * Toàn bộ dùng prepared statement, không nối chuỗi giá trị vào SQL.
 */

/**
 * Công theo ngày được GOM LẠI TỪ dbo.zk_checkinout, không đọc dbo.zk_attendance_daily.
 *
 * Lý do (2026-08-20): bảng tổng hợp do job dựng gom cả lượt của máy chấm cơm, nên first_in của
 * người ca đêm hay chính là giờ đi ăn — riêng kỳ 05/2026 có 2.426 ngày-người sai, lệch trung
 * bình 5,6 giờ. Job nằm ngoài repo này nên không sửa được; gom lại tại chỗ thì lọc được máy
 * không phải máy chấm công.
 *
 * Công thức tái tạo đúng bảng cũ (đã đối chiếu 05/2026, không lệch dòng nào): last_out là lượt
 * muộn nhất kể cả khi chỉ có một lượt, còn work_minutes để trống khi chỉ có một lượt vì lúc đó
 * chưa đủ căn cứ nói người ta ở lại bao lâu.
 */
const ATT_DAILY_AGG = 'SELECT zk_userid, work_date,
                              first_in     = MIN(check_time),
                              last_out     = MAX(check_time),
                              punch_count  = COUNT(*),
                              work_minutes = CASE WHEN COUNT(*) > 1
                                                  THEN DATEDIFF(MINUTE, MIN(check_time), MAX(check_time)) END
                         FROM dbo.zk_checkinout';

/**
 * Mảnh WHERE loại các máy KHÔNG phải máy chấm công (máy chấm cơm…).
 * Nạp luôn tham số vào $params; trả chuỗi rỗng khi không loại máy nào.
 */
function attSensorSkip(string $prefix, array $ignoreSensorIds, array &$params): string
{
    if (!$ignoreSensorIds) {
        return '';
    }

    // pdo_sqlsrv không cho tái dùng placeholder -> mỗi máy một tên riêng.
    $names = [];
    foreach (array_values($ignoreSensorIds) as $i => $sid) {
        $names[]                          = ':' . $prefix . $i;
        $params[':' . $prefix . $i]       = (string) $sid;
    }

    return ' AND (sensor_id IS NULL OR sensor_id NOT IN (' . implode(',', $names) . '))';
}

/** Cột được phép sắp xếp ở bảng tổng hợp — chặn SQL injection qua tham số sort. */
const ATT_SORTABLE = [
    'employee_code' => 'e.employee_code',
    'full_name'     => 'e.full_name',
    'dept_name'     => 'e.dept_name',
    'dept_code'     => 'e.dept_code',
    'days_present'  => 'COUNT(d.work_date)',
    'total_minutes' => 'SUM(d.work_minutes)',
];

/** Đầu và cuối tháng dạng 'YYYY-MM' -> ['2026-08-01', '2026-08-31']. */
function monthRange(string $month): array
{
    if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
        $month = date('Y-m');
    }
    $from = $month . '-01';
    $to   = date('Y-m-t', strtotime($from));
    return [$from, $to];
}

/** Số phút -> "8h 32p". */
function hm(?int $minutes): string
{
    if ($minutes === null) {
        return '—';
    }
    return intdiv($minutes, 60) . 'h ' . ($minutes % 60) . 'p';
}

/**
 * WHERE cho phần nhân viên. Chỉ lấy người đã đăng ký máy chấm công (có zk_userid) —
 * người chưa đăng ký thì không có gì để xem, hiện ra chỉ làm nhiễu danh sách.
 * @return array{0:string,1:array}
 */
function buildAttendanceWhere(array $f): array
{
    $where  = ['e.zk_userid IS NOT NULL'];
    $params = [];

    if (($f['status'] ?? 'active') === 'active') {
        $where[] = 'e.is_active = 1';
    } elseif (($f['status'] ?? '') === 'inactive') {
        $where[] = 'e.is_active = 0';
    }

    if (!empty($f['ltd'])) {
        $where[]        = 'e.ltd_id = :ltd';
        $params[':ltd'] = $f['ltd'];
    } elseif (!empty($f['vn_only'])) {
        $ph = [];
        foreach (array_values($GLOBALS['config']['vn_ltd_ids']) as $i => $id) {
            $ph[]              = ":vn{$i}";
            $params[":vn{$i}"] = $id;
        }
        $where[] = 'e.ltd_id IN (' . implode(',', $ph) . ')';
    }

    if (!empty($f['dept'])) {
        $where[]         = 'e.dept_code = :dept';
        $params[':dept'] = $f['dept'];
    }

    // pdo_sqlsrv không cho dùng lại một named placeholder -> tách :q1/:q2.
    if (!empty($f['q'])) {
        $where[]       = '(e.employee_code LIKE :q1 OR e.full_name LIKE :q2)';
        $params[':q1'] = '%' . $f['q'] . '%';
        $params[':q2'] = '%' . $f['q'] . '%';
    }

    // Người không có lượt quẹt nào kể từ mốc -> ẩn hẳn. EXISTS chứ không JOIN: chỉ cần biết
    // "có hay không", JOIN sẽ nhân dòng rồi lại phải DISTINCT.
    if (!empty($f['punch_since'])) {
        $where[] = 'EXISTS (SELECT 1 FROM dbo.zk_checkinout z
                             WHERE z.zk_userid = e.zk_userid AND z.work_date >= :punchSince)';
        $params[':punchSince'] = $f['punch_since'];
    }

    return ['WHERE ' . implode(' AND ', $where), $params];
}

/** Số nhân viên khớp bộ lọc (mỗi người 1 dòng ở bảng tổng hợp). */
function countAttendanceEmployees(array $f): int
{
    [$where, $params] = buildAttendanceWhere($f);
    $stmt = db()->prepare("SELECT COUNT(*) FROM dbo.hrms_employees e {$where}");
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

/**
 * Tổng hợp công của từng nhân viên trong khoảng ngày.
 * LEFT JOIN để người có đăng ký máy nhưng không đi làm ngày nào vẫn hiện (số ngày = 0) —
 * đó chính là tín hiệu cần soi, không được lọc mất.
 */
function listAttendanceEmployees(array $f, string $from, string $to, int $page, int $perPage, array $ignoreSensorIds = []): array
{
    [$where, $params] = buildAttendanceWhere($f);

    $sortKey = ATT_SORTABLE[$f['sort'] ?? ''] ?? 'e.employee_code';
    $dir     = strtolower($f['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
    $offset  = ($page - 1) * $perPage;

    $orderBy = "{$sortKey} {$dir}";
    if ($sortKey !== 'e.employee_code') {
        // Cột phụ đi cùng chiều cột chính, nếu không phần trùng giá trị sẽ không được đảo.
        $orderBy .= ", e.employee_code {$dir}";
    }

    $params[':from'] = $from;
    $params[':to']   = $to;

    // Khoảng ngày lọc BÊN TRONG phép gom, không để ở ON: gom cả bảng rồi mới lọc là quét thừa
    // vài triệu dòng cho mỗi lần mở trang.
    $skip = attSensorSkip('sk', $ignoreSensorIds, $params);
    $agg  = ATT_DAILY_AGG;

    // $sortKey/$dir lấy từ whitelist, $offset/$perPage ép kiểu int -> an toàn khi nội suy.
    $sql = "SELECT e.employee_code, e.full_name, e.dept_code, e.dept_name, e.zk_userid,
                   days_present  = COUNT(d.work_date),
                   total_minutes = SUM(d.work_minutes),
                   days_partial  = SUM(CASE WHEN d.punch_count = 1 THEN 1 ELSE 0 END),
                   last_seen     = MAX(d.work_date)
            FROM dbo.hrms_employees e
            LEFT JOIN (
                {$agg}
                 WHERE work_date >= :from AND work_date <= :to{$skip}
                 GROUP BY zk_userid, work_date
            ) d ON d.zk_userid = e.zk_userid
            {$where}
            GROUP BY e.employee_code, e.full_name, e.dept_code, e.dept_name, e.zk_userid
            ORDER BY {$orderBy}
            OFFSET {$offset} ROWS FETCH NEXT {$perPage} ROWS ONLY";

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** Số phút -> "9.5" (giờ, 1 chữ số thập phân) cho ô hẹp trong bảng lịch. */
function hoursShort(?int $minutes): string
{
    if ($minutes === null || $minutes <= 0) {
        return '';
    }
    return rtrim(rtrim(number_format($minutes / 60, 1), '0'), '.');
}

/**
 * Khoảng kỳ CÓ DỮ LIỆU QUẸT THẺ, dạng ['2024-01', '2026-08'].
 * Trả [null, null] nếu bảng rỗng — tầng trên phải chịu được.
 *
 * Khác với shiftMonthRange(): phân ca của HRMS có thể dừng sớm hơn máy chấm công rất nhiều
 * (hiện phân ca hết 12/2025 trong khi thẻ vẫn quẹt tới hôm nay). Ô chọn tháng phải giới hạn
 * theo khoảng NÀY, nếu lấy theo phân ca thì mọi kỳ đã quẹt thẻ nhưng chưa đồng bộ ca sẽ
 * không mở được, dù bảng vẫn hiện được thời gian có mặt.
 */
function punchMonthRange(): array
{
    [$a, $b] = punchDateRange();

    return [
        $a !== null ? substr($a, 0, 7) : null,
        $b !== null ? substr($b, 0, 7) : null,
    ];
}

/**
 * Ngày đầu và ngày cuối CÓ dữ liệu quẹt thẻ, dạng ['2024-01-01', '2026-08-17'].
 *
 * Ngày cuối là mốc "dữ liệu tới đây": lịch phân ca thường trải hết tháng, còn máy chấm công
 * chỉ có tới hôm nay. Không chặn ở mốc này thì những ngày chưa tới bị kết luận là vắng.
 */
function punchDateRange(): array
{
    static $range = null;
    if ($range !== null) {
        return $range;
    }

    $r = db()->query('SELECT MIN(work_date) a, MAX(work_date) b FROM dbo.zk_attendance_daily')->fetch();

    return $range = [
        $r && $r['a'] ? substr((string) $r['a'], 0, 10) : null,
        $r && $r['b'] ? substr((string) $r['b'], 0, 10) : null,
    ];
}

/**
 * Dữ liệu công theo ngày của một nhóm nhân viên (dùng cho bảng lịch).
 * Trả mảng lồng: [zk_userid][work_date] => dòng dữ liệu.
 */
function listTimesheetDaily(array $zkUserIds, string $from, string $to, array $ignoreSensorIds = []): array
{
    if (!$zkUserIds) {
        return [];
    }

    // zk_userid là int lấy từ CSDL -> ép kiểu rồi nội suy, an toàn và tránh giới hạn số placeholder.
    $ids = implode(',', array_map('intval', $zkUserIds));

    $params = [':from' => $from, ':to' => $to];
    $skip   = attSensorSkip('sk', $ignoreSensorIds, $params);
    $agg    = ATT_DAILY_AGG;

    $sql = "{$agg}
            WHERE zk_userid IN ({$ids}) AND work_date >= :from AND work_date <= :to{$skip}
            GROUP BY zk_userid, work_date";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    $map = [];
    foreach ($stmt->fetchAll() as $r) {
        $map[(int) $r['zk_userid']][$r['work_date']] = $r;
    }
    return $map;
}

/** Chi tiết công theo từng ngày của một nhân viên. */
function listAttendanceDaily(string $code, string $from, string $to, array $ignoreSensorIds = []): array
{
    $params = [':c' => $code, ':from' => $from, ':to' => $to];
    $skip   = attSensorSkip('sk', $ignoreSensorIds, $params);
    $agg    = ATT_DAILY_AGG;

    // Chốt zk_userid ngay trong WHERE thay vì join sau khi gom: gom cả bảng cho một người xem
    // là quét thừa hàng triệu dòng.
    $sql = "{$agg}
            WHERE zk_userid = (SELECT zk_userid FROM dbo.hrms_employees WHERE employee_code = :c)
              AND work_date >= :from AND work_date <= :to{$skip}
            GROUP BY zk_userid, work_date
            ORDER BY work_date DESC";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Từng lượt quẹt thẻ của một người trong các ngày công đã cho.
 *
 * Lọc theo work_date chứ không theo check_time: máy chấm công đã gom sẵn lượt rạng sáng của ca
 * đêm về ngày công của nó, cắt theo mốc 00:00 sẽ tách đôi một ca. Truyền thêm ngày hôm sau khi
 * cần xem phần đuôi ca đêm nằm ở ngày công kế tiếp.
 *
 * Khoá chính (zk_userid, check_time) là clustered nên lọc theo một người là seek, dù bảng có
 * vài triệu dòng.
 */
function listPunches(int $zkUserId, array $dates, array $ignoreSensorIds = []): array
{
    if (!$dates) {
        return [];
    }

    // pdo_sqlsrv không cho tái dùng placeholder -> mỗi ngày một tên riêng.
    $names  = [];
    $params = [':uid' => $zkUserId];
    foreach (array_values($dates) as $i => $d) {
        $names[]            = ':d' . $i;
        $params[':d' . $i]  = $d;
    }

    // Máy không phải máy chấm công (vd. máy chấm cơm) bị loại ngay ở SQL: hiện ra rồi mới bảo
    // người đọc tự bỏ qua thì chẳng khác gì không lọc.
    $skip = '';
    if ($ignoreSensorIds) {
        $skipNames = [];
        foreach (array_values($ignoreSensorIds) as $i => $sid) {
            $skipNames[]         = ':sk' . $i;
            $params[':sk' . $i]  = (string) $sid;
        }
        $skip = ' AND (sensor_id IS NULL OR sensor_id NOT IN (' . implode(',', $skipNames) . '))';
    }

    $sql = 'SELECT work_date, check_time, check_type, sensor_id, device_sn
            FROM dbo.zk_checkinout
            WHERE zk_userid = :uid AND work_date IN (' . implode(',', $names) . ')' . $skip . '
            ORDER BY check_time';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** Thông tin gọn của nhân viên đang xem chi tiết. */
function findEmployeeBrief(string $code): ?array
{
    $stmt = db()->prepare(
        'SELECT employee_code, full_name, dept_name, job_name, zk_userid, is_active
         FROM dbo.hrms_employees WHERE employee_code = :c'
    );
    $stmt->execute([':c' => $code]);
    return $stmt->fetch() ?: null;
}

/** Phòng ban trong phạm vi đang lọc — đổ vào dropdown. */
function listAttendanceDepartments(array $f): array
{
    $scope = [
        'ltd'     => $f['ltd'] ?? '',
        'vn_only' => $f['vn_only'] ?? false,
        'status'  => $f['status'] ?? 'active',
    ];
    [$where, $params] = buildAttendanceWhere($scope);

    $stmt = db()->prepare(
        "SELECT e.dept_code, dept_name = MAX(e.dept_name), total = COUNT(*)
         FROM dbo.hrms_employees e {$where}
           AND e.dept_code IS NOT NULL AND LTRIM(RTRIM(e.dept_code)) <> ''
         GROUP BY e.dept_code ORDER BY COUNT(*) DESC"
    );
    $stmt->execute($params);
    return $stmt->fetchAll();
}
