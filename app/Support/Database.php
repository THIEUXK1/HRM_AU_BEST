<?php
declare(strict_types=1);

/** Hạ tầng kết nối CSDL. Không chứa truy vấn nghiệp vụ — chỗ đó là app/Repositories/. */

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
