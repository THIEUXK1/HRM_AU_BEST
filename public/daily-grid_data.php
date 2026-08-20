<?php
declare(strict_types=1);

/** Endpoint JSON cho daily-grid.php: trả HTML bên trong #dailygrid-panel theo bộ lọc trên $_GET. */

require dirname(__DIR__) . '/bootstrap.php';
require APP_PATH . '/Repositories/AttendanceRepository.php';
require APP_PATH . '/Repositories/ShiftRepository.php';
require APP_PATH . '/Services/AttendanceQueryService.php';
require APP_PATH . '/Services/ShiftTimesheetService.php';
require APP_PATH . '/Services/AuthService.php';

requireAuth(true);

$data = resolveShiftTimesheetListing($_GET);
auditRows(count($data['rows']));

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'html'     => renderToString('dailygrid/panel', $data),
    'total'    => $data['total'],
    'page'     => $data['page'],
    'pages'    => $data['pages'],
    'perPage'  => $data['perPage'],
    'showAll'  => $data['showAll'],
    'isManual' => $data['isManual'],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
