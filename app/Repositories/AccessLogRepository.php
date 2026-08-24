<?php
declare(strict_types=1);

/**
 * Truy vấn bảng dbo.app_access_logs — nhật ký "ai xem dữ liệu của ai".
 *
 * Bảng APPEND-ONLY: chỉ INSERT và SELECT. Không có hàm sửa/xoá ở đây và
 * login hrm_au_app cũng bị DENY UPDATE/DELETE ở cấp CSDL — nhật ký là bằng chứng
 * vận hành, sửa được thì không còn giá trị.
 */

/** Cột được phép sắp xếp ở trang nhật ký. */
const LOG_SORTABLE = [
    'occurred_at' => 'occurred_at',
    'username'    => 'username',
    'action'      => 'action',
    'page'        => 'page',
    'target_code' => 'target_code',
    'row_count'   => 'row_count',
    'ip'          => 'ip',
];

/** Ghi một dòng nhật ký. Mọi trường đã được cắt độ dài ở tầng service. */
function insertAccessLog(array $log): void
{
    $stmt = db()->prepare(
        'INSERT INTO dbo.app_access_logs
              (user_id, username, action, page, query_string, target_code, row_count, ip, user_agent)
         VALUES (:uid, :uname, :action, :page, :qs, :target, :rows, :ip, :ua)'
    );
    $stmt->execute([
        ':uid'    => $log['user_id'],
        ':uname'  => $log['username'],
        ':action' => $log['action'],
        ':page'   => $log['page'],
        ':qs'     => $log['query_string'],
        ':target' => $log['target_code'],
        ':rows'   => $log['row_count'],
        ':ip'     => $log['ip'],
        ':ua'     => $log['user_agent'],
    ]);
}

/**
 * Dựng WHERE + tham số cho trang nhật ký.
 * @return array{0:string,1:array}
 */
function buildLogWhere(array $f): array
{
    $where  = [];
    $params = [];

    if (!empty($f['user'])) {
        $where[]         = 'username = :user';
        $params[':user'] = $f['user'];
    }

    if (!empty($f['action'])) {
        $where[]           = 'action = :action';
        $params[':action'] = $f['action'];
    }

    // Lọc theo ngày (bao gồm cả ngày kết thúc — nên so với đầu ngày hôm sau).
    if (!empty($f['from'])) {
        $where[]         = 'occurred_at >= :from';
        $params[':from'] = $f['from'] . ' 00:00:00';
    }
    if (!empty($f['to'])) {
        $where[]       = 'occurred_at < DATEADD(DAY, 1, CAST(:to AS date))';
        $params[':to'] = $f['to'];
    }

    // Tìm tự do: mã nhân viên bị xem, tên trang, hoặc IP.
    // pdo_sqlsrv không cho tái dùng một named placeholder -> tách :q1/:q2/:q3.
    if (!empty($f['q'])) {
        $where[] = '(target_code LIKE :q1 OR page LIKE :q2 OR ip LIKE :q3)';
        $like    = '%' . $f['q'] . '%';
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
    }

    return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $params];
}

function countAccessLogs(array $f): int
{
    [$where, $params] = buildLogWhere($f);
    $stmt = db()->prepare("SELECT COUNT(*) FROM dbo.app_access_logs {$where}");
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

function listAccessLogs(array $f, int $page, int $perPage): array
{
    [$where, $params] = buildLogWhere($f);

    $sortKey = LOG_SORTABLE[$f['sort'] ?? ''] ?? 'occurred_at';
    $dir     = strtolower($f['dir'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';
    $offset  = ($page - 1) * $perPage;

    // Chỉ thêm cột phụ khi khác cột chính — SQL Server cấm lặp cột trong ORDER BY.
    $orderBy = "{$sortKey} {$dir}";
    if ($sortKey !== 'id') {
        // Cột phụ đi cùng chiều cột chính, nếu không phần trùng giá trị sẽ không được đảo.
        $orderBy .= ", id {$dir}";
    }

    // $sortKey/$dir lấy từ whitelist, $offset/$perPage đã ép (int) -> an toàn khi nội suy.
    $sql = "SELECT id, occurred_at, username, action, page, query_string,
                   target_code, row_count, ip, user_agent
            FROM dbo.app_access_logs
            {$where}
            ORDER BY {$orderBy}
            OFFSET {$offset} ROWS FETCH NEXT {$perPage} ROWS ONLY";

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** Danh sách tài khoản đã từng xuất hiện trong nhật ký — đổ vào dropdown lọc. */
function listLogUsernames(): array
{
    return db()->query(
        'SELECT DISTINCT username FROM dbo.app_access_logs
          WHERE username IS NOT NULL ORDER BY username'
    )->fetchAll(PDO::FETCH_COLUMN);
}
