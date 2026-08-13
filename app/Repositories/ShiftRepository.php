<?php
declare(strict_types=1);

/**
 * Truy vấn phân ca từ CSDL HRMS — CHỈ ĐỌC, không ghi gì sang đó.
 *
 *   dbo.KQ_CALENDAR_<năm>  — mỗi nhân viên / mỗi ngày một dòng: ca nào, loại ngày gì
 *   dbo.DEF_KQ_BAN_M       — danh mục ca (tên, ca đêm hay không)
 *   dbo.DEF_KQ_BAN_D       — giờ vào/ra từng chặng của mỗi ca
 *
 * Nối với nhân viên qua employee_code = HR_HR_GH.
 *
 * HRMS ngừng ghi phân ca từ 2026-01-01 (KQ_CALENDAR_2026 rỗng, KQ_DAYRPT_2026xx rỗng),
 * nên kỳ từ 2026 trở đi không có ca — mọi hàm ở đây phải trả mảng rỗng thay vì lỗi.
 */

/** Loại ngày trong KQ_CALENDAR: V1 ngày làm việc · V2 thứ bảy · V3 chủ nhật. */
const SHIFT_WORKDAY = 'V1';

/** Tên bảng lịch của kỳ, hoặc null nếu HRMS không có bảng năm đó. */
function shiftCalendarTable(string $month): ?string
{
    if (!preg_match('/^(\d{4})-\d{2}$/', $month, $m)) {
        return null;
    }
    $table = 'KQ_CALENDAR_' . $m[1];

    // Nhớ lại giữa các lần gọi trong cùng request — kiểm tra sự tồn tại là truy vấn thừa.
    static $known = [];
    if (!array_key_exists($table, $known)) {
        $stmt = dbHrms()->prepare('SELECT 1 FROM sys.tables WHERE name = :t');
        $stmt->execute([':t' => $table]);
        $known[$table] = (bool) $stmt->fetchColumn();
    }

    return $known[$table] ? $table : null;
}

/**
 * Khoảng kỳ có phân ca trong HRMS, dạng ['2017-10', '2025-12'].
 * Trả [null, null] nếu không đọc được — tầng trên phải chịu được.
 *
 * Lấy MIN/MAX WORK_DATE chứ không phải YM: WORK_DATE là cột đầu của khoá phân cụm nên
 * chỉ tốn một lần seek, còn quét YM trên 1,5 triệu dòng thì mất cả giây.
 */
function shiftMonthRange(): array
{
    static $range = null;
    if ($range !== null) {
        return $range;
    }

    // Chỉ bảng theo năm (KQ_CALENDAR_2024…), loại _HIS / _LTD / _TEMP.
    $sql = "SELECT t.name
              FROM sys.tables t
              JOIN sys.partitions p ON p.object_id = t.object_id AND p.index_id IN (0, 1)
             WHERE t.name LIKE 'KQ[_]CALENDAR[_]20[0-9][0-9]'
             GROUP BY t.name
            HAVING SUM(p.rows) > 0";

    $tables = dbHrms()->query($sql)->fetchAll(PDO::FETCH_COLUMN);
    if (!$tables) {
        return $range = [null, null];
    }

    sort($tables);
    $first = $tables[0];
    $last  = $tables[count($tables) - 1];

    // Tên bảng lấy từ sys.tables, không phải từ người dùng -> an toàn khi nội suy.
    $min = dbHrms()->query("SELECT MIN(WORK_DATE) FROM dbo.{$first}")->fetchColumn();
    $max = dbHrms()->query("SELECT MAX(WORK_DATE) FROM dbo.{$last}")->fetchColumn();

    return $range = [
        $min ? substr((string) $min, 0, 7) : null,
        $max ? substr((string) $max, 0, 7) : null,
    ];
}

/** Kỳ này có phân ca không — quyết định giao diện hiện cột công hay báo "chưa có ca". */
function hasShiftData(string $from, string $to): bool
{
    $table = shiftCalendarTable(substr($from, 0, 7));
    if ($table === null) {
        return false;
    }

    // $table lấy từ shiftCalendarTable() (đã đối chiếu sys.tables) -> an toàn khi nội suy.
    $stmt = dbHrms()->prepare(
        "SELECT TOP 1 1 FROM dbo.{$table} WHERE WORK_DATE >= :from AND WORK_DATE <= :to"
    );
    $stmt->execute([':from' => $from, ':to' => $to]);
    return (bool) $stmt->fetchColumn();
}

/**
 * Danh mục ca kèm các chặng giờ.
 * Trả [mã ca => ['name','note','night','minutes','segments' => [['from','to','minutes','required']]]].
 *
 * Chặng MUSTBAN_YN = 1 là giờ công bắt buộc; chặng còn lại (thường là chặng C) là khung tăng ca.
 */
function listShiftCatalog(): array
{
    $sql = 'SELECT m.DEF_BAN_ID, m.CNAME, m.ENAME, m.REM, m.NIGHTBAN_YN,
                   d.DEF_SUBBAN_ID, d.TOWORK_TIME, d.OFFWORK_TIME, d.WORKTIME, d.MUSTBAN_YN
              FROM dbo.DEF_KQ_BAN_M m
              LEFT JOIN dbo.DEF_KQ_BAN_D d ON d.DEF_BAN_ID = m.DEF_BAN_ID
             ORDER BY m.DEF_BAN_ID, d.DEF_SUBBAN_ID';

    $catalog = [];
    foreach (dbHrms()->query($sql) as $r) {
        $id = (string) $r['DEF_BAN_ID'];

        if (!isset($catalog[$id])) {
            $catalog[$id] = [
                // ENAME thường là mô tả tiếng Việt ("Ca sáng"), CNAME hay chỉ lặp lại mã.
                'name'     => trim((string) ($r['ENAME'] ?: $r['CNAME'] ?: $id)),
                'note'     => trim((string) $r['REM']),
                'night'    => (bool) $r['NIGHTBAN_YN'],
                'minutes'  => 0,
                'segments' => [],
            ];
        }

        if ($r['TOWORK_TIME'] === null || $r['OFFWORK_TIME'] === null) {
            continue;
        }

        $required = (bool) $r['MUSTBAN_YN'];
        $minutes  = (int) $r['WORKTIME'];

        $catalog[$id]['segments'][] = [
            'from'     => (string) $r['TOWORK_TIME'],
            'to'       => (string) $r['OFFWORK_TIME'],
            'minutes'  => $minutes,
            'required' => $required,
        ];

        if ($required) {
            $catalog[$id]['minutes'] += $minutes;
        }
    }

    return $catalog;
}

/**
 * Phân ca của một nhóm nhân viên trong khoảng ngày.
 * Trả mảng lồng: [employee_code][work_date] => ['ban' => mã ca, 'daytype' => V1/V2/V3].
 *
 * Chi phí ~13ms mỗi nhân viên: KQ_CALENDAR khoá phân cụm là (WORK_DATE, HR_HR_GH) và không có
 * index phụ trên HR_HR_GH, nên lọc theo danh sách mã luôn phải quét dải ngày. Không sửa được
 * từ phía ứng dụng (HRMS là CSDL của hệ thống khác) — vì vậy chỉ truy vấn đúng số dòng đang
 * hiển thị trên trang, đừng gọi cho toàn bộ danh sách.
 */
function listShiftAssignments(array $codes, string $from, string $to): array
{
    $codes = array_values(array_filter(array_unique($codes), static fn($c) => (string) $c !== ''));
    if (!$codes) {
        return [];
    }

    // pdo_sqlsrv không cho tái dùng placeholder -> mỗi mã một tên riêng.
    $params = [':from' => $from, ':to' => $to];
    $ph     = [];
    foreach ($codes as $i => $code) {
        $ph[]             = ":c{$i}";
        $params[":c{$i}"] = (string) $code;
    }
    $in = implode(',', $ph);

    $map = [];

    // Lịch chia theo năm, mà khoảng cần lấy có thể vắt qua giao thừa (tuần đầu tháng 1) -> quét
    // từng năm trong khoảng, bảng năm nào không có thì bỏ qua.
    for ($year = (int) substr($from, 0, 4); $year <= (int) substr($to, 0, 4); $year++) {
        $table = shiftCalendarTable($year . '-01');
        if ($table === null) {
            continue;
        }

        $sql = "SELECT HR_HR_GH, WORK_DATE, DEF_BAN_ID, DEF_WORK_DAYTYPE
                  FROM dbo.{$table}
                 WHERE WORK_DATE >= :from AND WORK_DATE <= :to
                   AND HR_HR_GH IN ({$in})";

        $stmt = dbHrms()->prepare($sql);
        $stmt->execute($params);

        foreach ($stmt->fetchAll() as $r) {
            $map[(string) $r['HR_HR_GH']][substr((string) $r['WORK_DATE'], 0, 10)] = [
                'ban'     => (string) $r['DEF_BAN_ID'],
                'daytype' => (string) $r['DEF_WORK_DAYTYPE'],
            ];
        }
    }

    return $map;
}
