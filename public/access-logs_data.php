<?php
declare(strict_types=1);

/** Endpoint JSON cho access-logs.php: trả HTML bên trong #accesslogs-panel theo bộ lọc trên $_GET. */

require dirname(__DIR__) . '/bootstrap.php';
require APP_PATH . '/Repositories/AuthRepository.php';
require APP_PATH . '/Repositories/AccessLogRepository.php';
require APP_PATH . '/Services/AuthService.php';
require APP_PATH . '/Services/AccessLogQueryService.php';

$user = requireAuth(true);
requireAdmin($user, true);

$data = resolveAccessLogsListing($_GET);
auditRows(count($data['rows']));

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'html'     => renderToString('accesslogs/panel', $data),
    'total'    => $data['total'],
    'page'     => $data['page'],
    'pages'    => $data['pages'],
    'perPage'  => $data['perPage'],
    'showAll'  => $data['showAll'],
    'isManual' => $data['isManual'],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
