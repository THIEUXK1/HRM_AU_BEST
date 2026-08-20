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
 * Nguồn phân ca có thể là bảng theo năm hoặc dbo.KQ_CALENDAR_Backup, tuỳ kỳ nào có dòng —
 * xem shiftCalendarSource(). Bảng dự phòng chỉ có 4 cột, thiếu DEF_WORK_DAYTYPE.
 * Kỳ nào không bảng nào có dòng thì mọi hàm ở đây trả mảng rỗng thay vì lỗi.
 */

/** Loại ngày trong KQ_CALENDAR: V1 ngày làm việc · V2 thứ bảy · V3 chủ nhật · V4 ngày lễ. */
const SHIFT_WORKDAY = 'V1';

/**
 * Bảng dùng khi KQ_CALENDAR_<năm> không có dòng nào cho kỳ đó. Tên có hậu tố "_Backup" nhưng
 * chủ dự án xác nhận (2026-08-17) đây là nguồn chính thức, không phải bảng nháp.
 *
 * Vẫn ưu tiên bảng theo năm khi nó có dữ liệu: bảng dự phòng thiếu cột loại ngày (mất dấu ngày
 * lễ), thiếu 23 ngày đầu 01/2026, và tháng 06/2026 trong đó chỉ còn 2 loại ca.
 */
const SHIFT_CALENDAR_FALLBACK = 'KQ_CALENDAR_Backup';

/**
 * Kỳ mà bảng KQ_CALENDAR_<năm> CÓ dòng nhưng phân ca không dùng được — phải bỏ qua để rơi
 * xuống bảng dự phòng. Mỗi phần tử là một khoảng [kỳ đầu, kỳ cuối].
 *
 * 05–12/2025: cả công ty bị đổ về ca 'H', ca đêm về 0. Đối chiếu trên cùng người + cùng ngày
 * với KQ_CALENDAR_Backup: 01–03/2025 hai bảng khớp 97–98%, từ 05/2025 chỉ còn ~54% — và phía
 * lệch khỏi thực tế là bảng theo năm, vì Backup vẫn giữ 19–22 loại ca cùng ~20.000 dòng ca đêm
 * mỗi tháng suốt cả năm.
 *
 * Liệt kê tay chứ không dò tự động: "tháng chỉ còn vài loại ca" cũng có thể là thật (tháng
 * nghỉ dài), nên tự đoán sẽ có ngày chuyển nhầm một kỳ lành sang nguồn thiếu ngày lễ.
 */
const SHIFT_CALENDAR_UNTRUSTED = [['2025-05', '2025-12']];

/**
 * Số mã nhân viên tối đa cho mỗi câu lệnh: SQL Server chỉ nhận 2100 tham số, phải chừa
 * chỗ cho :from/:to nên lấy tròn 2000.
 */
const SHIFT_CODE_CHUNK = 2000;

/** Bảng có dòng nào trong khoảng ngày không. $table phải là hằng hoặc tên đã đối chiếu sys.tables. */
function shiftTableHasRows(string $table, string $from, string $to): bool
{
    $stmt = dbHrms()->prepare(
        "SELECT TOP 1 1 FROM dbo.{$table} WHERE WORK_DATE >= :from AND WORK_DATE <= :to"
    );
    $stmt->execute([':from' => $from, ':to' => $to]);
    return (bool) $stmt->fetchColumn();
}

/** Ngày đầu và ngày cuối của kỳ 'YYYY-MM'. */
function shiftMonthBounds(string $month): array
{
    $first = $month . '-01';

    return [$first, date('Y-m-t', (int) strtotime($first))];
}

/** Danh sách kỳ 'YYYY-MM' mà khoảng ngày [$from, $to] chạm vào. */
function shiftMonthsBetween(string $from, string $to): array
{
    $out    = [];
    $last   = substr($to, 0, 7);
    $cursor = (int) strtotime(substr($from, 0, 7) . '-01');

    while (date('Y-m', $cursor) <= $last) {
        $out[] = date('Y-m', $cursor);
        // Cộng theo ngày đầu tháng chứ không "+1 month" trên ngày bất kỳ — 31/01 + 1 tháng
        // trong PHP ra 03/03, sẽ nhảy cóc mất một kỳ.
        $cursor = (int) strtotime(date('Y-m', $cursor) . '-01 +1 month');
    }

    return $out;
}

/** Kỳ này có nằm trong danh sách bảng theo năm không đáng tin không. */
function shiftUntrusted(string $month): bool
{
    foreach (SHIFT_CALENDAR_UNTRUSTED as [$lo, $hi]) {
        if ($month >= $lo && $month <= $hi) {
            return true;
        }
    }

    return false;
}

/**
 * Nguồn phân ca phục vụ kỳ này: ['table' => tên bảng, 'daytype' => bảng có sẵn cột loại ngày].
 * Trả null nếu không bảng nào có dòng cho kỳ đó.
 *
 * Chọn theo TỪNG KỲ chứ không theo năm: 2025 có nửa năm đầu dùng được ở bảng theo năm (còn
 * loại ngày lễ V4) và nửa cuối phải lấy từ bảng dự phòng. Chọn theo năm thì buộc phải hi sinh
 * một trong hai nửa.
 *
 * Phải ĐẾM DÒNG chứ không chỉ kiểm tên bảng: KQ_CALENDAR_2027 vẫn tồn tại nhưng rỗng, kiểm
 * theo tên thì kỳ đó sẽ trỏ vào bảng rỗng và không bao giờ tìm tới bảng dự phòng.
 */
function shiftCalendarSource(string $month): ?array
{
    if (!preg_match('/^(\d{4})-\d{2}$/', $month, $m)) {
        return null;
    }

    // Nhớ theo KỲ giữa các lần gọi trong cùng request — dò nguồn là truy vấn thừa.
    static $known = [];
    if (array_key_exists($month, $known)) {
        return $known[$month];
    }

    [$from, $to] = shiftMonthBounds($month);

    $source = null;

    if (!shiftUntrusted($month)) {
        $table = 'KQ_CALENDAR_' . $m[1];
        $stmt  = dbHrms()->prepare('SELECT 1 FROM sys.tables WHERE name = :t');
        $stmt->execute([':t' => $table]);

        if ($stmt->fetchColumn() && shiftTableHasRows($table, $from, $to)) {
            $source = ['table' => $table, 'daytype' => true];
        }
    }

    if ($source === null && shiftTableHasRows(SHIFT_CALENDAR_FALLBACK, $from, $to)) {
        $source = ['table' => SHIFT_CALENDAR_FALLBACK, 'daytype' => false];
    }

    return $known[$month] = $source;
}

/**
 * Suy loại ngày từ thứ trong tuần, cho bảng thiếu cột DEF_WORK_DAYTYPE.
 *
 * Đối chiếu KQ_CALENDAR_2025 quý I: T2–T6 = V1, T7 = V2, CN = V3 — thuần tuý theo thứ.
 * KHÔNG suy được V4 (ngày lễ) vì nó phụ thuộc lịch nghỉ công bố từng năm. Hệ quả: ngày lễ bị
 * tính như ngày làm việc, ai nghỉ lễ sẽ bị đếm là vắng.
 *
 * Chỉ dùng khi bảng nguồn thiếu cột. Quy ước T7/CN cũng không cố định giữa các năm — 2026 có
 * chủ nhật ghi cả 2 lẫn 3 — nên đây là phương án chống lỗi, không phải nguồn đáng tin.
 */
function shiftDaytypeFromDate(string $date): string
{
    $dow = (int) date('N', strtotime($date));   // 1 = thứ hai … 7 = chủ nhật

    if ($dow === 7) {
        return 'V3';
    }
    if ($dow === 6) {
        return 'V2';
    }
    return SHIFT_WORKDAY;
}

/**
 * Chuẩn hoá loại ngày về dạng 'V1'…'V4'.
 *
 * Hai bảng ghi KHÁC ĐỊNH DẠNG cùng một thứ: KQ_CALENDAR_2025 ghi 'V1'/'V4', KQ_CALENDAR_2026
 * ghi '1'/'4'. So thẳng chuỗi thì kỳ 2026 không khớp SHIFT_WORKDAY, mọi ngày thành ngày nghỉ —
 * giờ chuẩn về 0 và toàn bộ giờ làm bị dồn sang tăng ca, số liệu sai mà nhìn vẫn có vẻ hợp lý.
 *
 * Không có giá trị (bảng dự phòng thiếu cột) thì suy theo thứ trong tuần.
 */
function shiftNormalizeDaytype(?string $raw, string $date): string
{
    $raw = $raw === null ? '' : trim($raw);
    if ($raw === '') {
        return shiftDaytypeFromDate($date);
    }

    $digit = ltrim($raw, 'Vv');

    return ctype_digit($digit) ? 'V' . $digit : $raw;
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

    $min = $max = null;

    if ($tables) {
        sort($tables);
        $first = $tables[0];
        $last  = $tables[count($tables) - 1];

        // Tên bảng lấy từ sys.tables, không phải từ người dùng -> an toàn khi nội suy.
        $min = dbHrms()->query("SELECT MIN(WORK_DATE) FROM dbo.{$first}")->fetchColumn();
        $max = dbHrms()->query("SELECT MAX(WORK_DATE) FROM dbo.{$last}")->fetchColumn();
    }

    // Phân ca từ 2026 nằm ở bảng dự phòng, không thuộc bảng KQ_CALENDAR_<năm> nào -> bỏ qua nó
    // thì khoảng kỳ dừng ở 2025 và các kỳ 2026 sẽ bị coi như không có ca.
    $alt = dbHrms()->query('SELECT MIN(WORK_DATE) a, MAX(WORK_DATE) b FROM dbo.' . SHIFT_CALENDAR_FALLBACK)->fetch();

    if ($alt && $alt['a'] !== null && ($min === null || (string) $alt['a'] < (string) $min)) {
        $min = $alt['a'];
    }
    if ($alt && $alt['b'] !== null && ($max === null || (string) $alt['b'] > (string) $max)) {
        $max = $alt['b'];
    }

    return $range = [
        $min ? substr((string) $min, 0, 7) : null,
        $max ? substr((string) $max, 0, 7) : null,
    ];
}

/** Kỳ này có phân ca không — quyết định giao diện hiện cột công hay báo "chưa có ca". */
function hasShiftData(string $from, string $to): bool
{
    $src = shiftCalendarSource(substr($from, 0, 7));
    if ($src === null) {
        return false;
    }

    return shiftTableHasRows($src['table'], $from, $to);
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

    $map = [];

    // Nguồn phân ca chọn theo từng kỳ, mà khoảng cần lấy luôn nới ra trọn tuần nên hay vắt qua
    // ranh giới tháng -> cắt khoảng theo kỳ, kỳ nào không có nguồn thì bỏ qua. Không gộp thành
    // một câu: hai kỳ liền nhau có thể nằm ở hai bảng khác nhau (xem SHIFT_CALENDAR_UNTRUSTED).
    foreach (shiftMonthsBetween($from, $to) as $month) {
        $src = shiftCalendarSource($month);
        if ($src === null) {
            continue;
        }
        $table = $src['table'];

        // Tổng số ngày quét không đổi so với việc gộp một câu, chỉ là chia nhỏ theo kỳ.
        [$monthFrom, $monthTo] = shiftMonthBounds($month);
        $lo = $monthFrom > $from ? $monthFrom : $from;
        $hi = $monthTo < $to ? $monthTo : $to;

        // Bảng dự phòng không có cột loại ngày -> chọn NULL để giữ nguyên hình dạng kết quả,
        // rồi suy theo thứ ở dưới. Làm vậy đỡ phải viết hai nhánh vòng lặp đọc dữ liệu.
        $daytypeCol = $src['daytype'] ? 'DEF_WORK_DAYTYPE' : 'NULL AS DEF_WORK_DAYTYPE';

        // Cắt mẻ để không vượt trần 2100 tham số của SQL Server khi trang có nhiều dòng.
        foreach (array_chunk($codes, SHIFT_CODE_CHUNK) as $chunk) {
            // pdo_sqlsrv không cho tái dùng placeholder -> mỗi mã một tên riêng.
            $params = [':from' => $lo, ':to' => $hi];
            $ph     = [];
            foreach ($chunk as $i => $code) {
                $ph[]             = ":c{$i}";
                $params[":c{$i}"] = (string) $code;
            }
            $in = implode(',', $ph);

            $sql = "SELECT HR_HR_GH, WORK_DATE, DEF_BAN_ID, {$daytypeCol}
                      FROM dbo.{$table}
                     WHERE WORK_DATE >= :from AND WORK_DATE <= :to
                       AND HR_HR_GH IN ({$in})";

            $stmt = dbHrms()->prepare($sql);
            $stmt->execute($params);

            foreach ($stmt->fetchAll() as $r) {
                $date = substr((string) $r['WORK_DATE'], 0, 10);

                $map[(string) $r['HR_HR_GH']][$date] = [
                    'ban'     => (string) $r['DEF_BAN_ID'],
                    'daytype' => shiftNormalizeDaytype($r['DEF_WORK_DAYTYPE'], $date),
                ];
            }
        }
    }

    return $map;
}
