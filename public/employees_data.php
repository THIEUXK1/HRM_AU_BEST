<?php
declare(strict_types=1);

/** Endpoint JSON cho employees.php: trả HTML bên trong #employees-panel theo bộ lọc trên $_GET. */

require dirname(__DIR__) . '/bootstrap.php';
require APP_PATH . '/Repositories/EmployeeRepository.php';
require APP_PATH . '/Services/EmployeesQueryService.php';
require APP_PATH . '/Services/AuthService.php';

requireAuth(true);

$data = resolveEmployeesListing($_GET);
auditRows(count($data['rows']));

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'html'     => renderToString('employees/panel', $data),
    'total'    => $data['total'],
    'page'     => $data['page'],
    'pages'    => $data['pages'],
    'perPage'  => $data['perPage'],
    'showAll'  => $data['showAll'],
    'isManual' => $data['isManual'],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
