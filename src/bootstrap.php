<?php
declare(strict_types=1);

mb_internal_encoding('UTF-8');

$GLOBALS['config'] = require dirname(__DIR__) . '/config.php';

/** Kết nối PDO dùng chung cho cả request. */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $c = $GLOBALS['config']['db'];
    $dsn = sprintf(
        'sqlsrv:Server=%s;Database=%s;Encrypt=1;TrustServerCertificate=1',
        $c['host'],
        $c['database']
    );

    $pdo = new PDO($dsn, $c['username'], $c['password'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    return $pdo;
}

/** Escape cho HTML. Luôn dùng khi in dữ liệu từ DB. */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Lấy query string đã trộn tham số mới — dùng cho link phân trang / sắp xếp. */
function qs(array $overrides = []): string
{
    $params = array_merge($_GET, $overrides);
    $params = array_filter($params, static fn($v) => $v !== '' && $v !== null);
    return $params ? '?' . http_build_query($params) : '';
}

/** Định dạng ngày dd/mm/yyyy. */
function d(?string $date): string
{
    if (!$date) {
        return '—';
    }
    $ts = strtotime($date);
    return $ts ? date('d/m/Y', $ts) : '—';
}

/** Trang hiện tại, tối thiểu 1. */
function currentPage(): int
{
    return max(1, (int) ($_GET['page'] ?? 1));
}

/** Link đổi cột sắp xếp (bấm lại để đảo chiều). */
function sortLink(string $key, string $label, array $f): string
{
    $isCurrent = ($f['sort'] ?? '') === $key;
    $nextDir   = $isCurrent && strtolower($f['dir']) === 'asc' ? 'desc' : 'asc';
    $arrow     = $isCurrent ? (strtolower($f['dir']) === 'asc' ? ' ▲' : ' ▼') : '';
    return '<a href="' . e(qs(['sort' => $key, 'dir' => $nextDir, 'page' => 1])) . '">'
         . e($label) . $arrow . '</a>';
}
