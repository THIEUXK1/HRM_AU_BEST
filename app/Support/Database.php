<?php
declare(strict_types=1);

/** Hạ tầng kết nối CSDL. Không chứa truy vấn nghiệp vụ — chỗ đó là app/Repositories/. */

/** Mở một kết nối PDO tới CSDL chỉ định trên cùng server. */
function pdoConnect(string $database): PDO
{
    $c   = $GLOBALS['config']['db'];
    $dsn = sprintf(
        'sqlsrv:Server=%s;Database=%s;Encrypt=1;TrustServerCertificate=1',
        $c['host'],
        $database
    );

    return new PDO($dsn, $c['username'], $c['password'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

/** Kết nối PDO dùng chung cho cả request. */
function db(): PDO
{
    static $pdo = null;
    if (!$pdo instanceof PDO) {
        $pdo = pdoConnect($GLOBALS['config']['db']['database']);
    }
    return $pdo;
}

/**
 * Kết nối riêng sang CSDL HRMS để đọc phân ca. CHỈ ĐỌC.
 *
 * Dùng kết nối riêng thay vì gọi chéo "HRMS.dbo.…" từ kết nối HRM_AU2 vì hai CSDL khác
 * collation (Chinese_PRC_CI_AS vs SQL_Latin1_General_CP1_CI_AS) — gọi chéo bắt buộc phải
 * chèn COLLATE vào mọi phép so sánh chuỗi, vừa rối vừa làm mất index.
 */
function dbHrms(): PDO
{
    static $pdo = null;
    if (!$pdo instanceof PDO) {
        $pdo = pdoConnect($GLOBALS['config']['db']['hrms_database']);
    }
    return $pdo;
}
