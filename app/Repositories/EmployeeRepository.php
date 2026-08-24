<?php
declare(strict_types=1);

/**
 * Truy vấn bảng dbo.hrms_employees (dữ liệu đồng bộ từ HRMS).
 * Toàn bộ dùng prepared statement, không nối chuỗi giá trị vào SQL.
 */

/** Các cột được phép sắp xếp — chặn SQL injection qua tham số sort. */
const SORTABLE = [
    'employee_code' => 'employee_code',
    'full_name'     => 'full_name',
    'dept_name'     => 'dept_name',
    'job_name'      => 'job_name',
    'hire_date'     => 'hire_date',
    'zk_userid'     => 'zk_userid',
];

/**
 * Dựng mệnh đề WHERE + mảng tham số từ bộ lọc.
 * @return array{0:string,1:array}
 */
function buildWhere(array $f): array
{
    $where  = [];
    $params = [];

    // Phạm vi công ty
    if (!empty($f['ltd'])) {
        $where[]        = 'ltd_id = :ltd';
        $params[':ltd'] = $f['ltd'];
    } elseif (!empty($f['vn_only'])) {
        $ids = $GLOBALS['config']['vn_ltd_ids'];
        $ph  = [];
        foreach (array_values($ids) as $i => $id) {
            $ph[]                  = ":vn{$i}";
            $params[":vn{$i}"]     = $id;
        }
        $where[] = 'ltd_id IN (' . implode(',', $ph) . ')';
    }

    // Trạng thái
    if (($f['status'] ?? 'active') === 'active') {
        $where[] = 'is_active = 1';
    } elseif (($f['status'] ?? '') === 'inactive') {
        $where[] = 'is_active = 0';
    }

    // Phòng ban
    if (!empty($f['dept'])) {
        $where[]         = 'dept_code = :dept';
        $params[':dept'] = $f['dept'];
    }

    // Tìm kiếm theo mã hoặc tên.
    // pdo_sqlsrv không cho dùng lại một named placeholder nhiều lần -> phải tách :q1/:q2/:q3.
    if (!empty($f['q'])) {
        $where[] = '(employee_code LIKE :q1 OR full_name LIKE :q2 OR full_name_en LIKE :q3)';
        $like    = '%' . $f['q'] . '%';
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
    }

    return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $params];
}

function countEmployees(array $f): int
{
    [$where, $params] = buildWhere($f);
    $stmt = db()->prepare("SELECT COUNT(*) FROM dbo.hrms_employees {$where}");
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

function listEmployees(array $f, int $page, int $perPage): array
{
    [$where, $params] = buildWhere($f);

    $sortKey = SORTABLE[$f['sort'] ?? ''] ?? 'employee_code';
    $dir     = strtolower($f['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
    $offset  = ($page - 1) * $perPage;

    // Chỉ thêm cột phụ khi khác cột chính — SQL Server cấm lặp cột trong ORDER BY.
    $orderBy = "{$sortKey} {$dir}";
    if ($sortKey !== 'employee_code') {
        // Cột phụ đi cùng chiều cột chính, nếu không phần trùng giá trị sẽ không được đảo.
        $orderBy .= ", employee_code {$dir}";
    }

    // $sortKey/$dir lấy từ whitelist, $offset/$perPage ép kiểu int -> an toàn khi nội suy.
    $sql = "SELECT employee_code, full_name, full_name_en, gender,
                   ltd_id, ltd_name, ltd_name_en,
                   dept_code, dept_name, job_name, hire_date, is_active, zk_userid
            FROM dbo.hrms_employees
            {$where}
            ORDER BY {$orderBy}
            OFFSET {$offset} ROWS FETCH NEXT {$perPage} ROWS ONLY";

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function findEmployee(string $code): ?array
{
    $stmt = db()->prepare('SELECT * FROM dbo.hrms_employees WHERE employee_code = :c');
    $stmt->execute([':c' => $code]);
    return $stmt->fetch() ?: null;
}

/** Danh sách công ty (pháp nhân) kèm số nhân viên đang làm việc. */
function listCompanies(bool $vnOnly = true): array
{
    $where  = 'WHERE is_active = 1 AND ltd_id IS NOT NULL';
    $params = [];

    if ($vnOnly) {
        $ids = $GLOBALS['config']['vn_ltd_ids'];
        $ph  = [];
        foreach (array_values($ids) as $i => $id) {
            $ph[]              = ":vn{$i}";
            $params[":vn{$i}"] = $id;
        }
        $where .= ' AND ltd_id IN (' . implode(',', $ph) . ')';
    }

    $stmt = db()->prepare(
        "SELECT ltd_id, MAX(ltd_name) AS ltd_name, MAX(ltd_name_en) AS ltd_name_en, COUNT(*) AS total
         FROM dbo.hrms_employees {$where}
         GROUP BY ltd_id ORDER BY COUNT(*) DESC"
    );
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** Phòng ban trong phạm vi đang lọc — để đổ vào dropdown. */
function listDepartments(array $f): array
{
    $scope = ['ltd' => $f['ltd'] ?? '', 'vn_only' => $f['vn_only'] ?? false, 'status' => 'active'];
    [$where, $params] = buildWhere($scope);

    // Loại cả NULL lẫn chuỗi rỗng: mã rỗng không phải một phòng ban, mà option value="" của nó
    // trùng giá trị với mục "— Tất cả —" nên trình duyệt hiện nhầm mục đó khi không lọc.
    $empty = "dept_code IS NOT NULL AND LTRIM(RTRIM(dept_code)) <> ''";
    $extra = $where ? $where . ' AND ' . $empty : 'WHERE ' . $empty;

    $stmt = db()->prepare(
        "SELECT dept_code, MAX(dept_name) AS dept_name, COUNT(*) AS total
         FROM dbo.hrms_employees {$extra}
         GROUP BY dept_code ORDER BY COUNT(*) DESC"
    );
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** Số liệu tổng quan cho trang chủ. */
function dashboardStats(): array
{
    $ids = $GLOBALS['config']['vn_ltd_ids'];
    $ph  = [];
    $params = [];
    foreach (array_values($ids) as $i => $id) {
        $ph[]              = ":vn{$i}";
        $params[":vn{$i}"] = $id;
    }
    $in = implode(',', $ph);

    $stmt = db()->prepare(
        "SELECT
            SUM(CASE WHEN is_active = 1 AND ltd_id IN ({$in}) THEN 1 ELSE 0 END) AS vn_active,
            SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END)                       AS all_active,
            SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END)                       AS inactive,
            COUNT(*)                                                             AS total
         FROM dbo.hrms_employees"
    );
    $stmt->execute($params);
    $row = $stmt->fetch();

    $stmt2 = db()->prepare(
        "SELECT COUNT(DISTINCT dept_code) FROM dbo.hrms_employees
         WHERE is_active = 1 AND dept_code IS NOT NULL AND ltd_id IN ({$in})"
    );
    $stmt2->execute($params);
    $row['vn_departments'] = (int) $stmt2->fetchColumn();

    return $row;
}

/** Lịch sử các lần chạy job đồng bộ. */
function listSyncLogs(int $limit = 30): array
{
    $limit = max(1, min(200, $limit));
    return db()->query(
        "SELECT TOP {$limit} id, started_at, finished_at, source_rows,
                rows_inserted, rows_updated, rows_deactivated, status, error_message
         FROM dbo.hrms_employee_sync_logs ORDER BY id DESC"
    )->fetchAll();
}
