<?php
declare(strict_types=1);

/** API JSON cho trang employees.php: trả HTML của #employees-panel theo bộ lọc trên $_GET. */

require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/EmployeeRepository.php';
require __DIR__ . '/src/employees_query.php';

extract(resolveEmployeesListing($_GET));

ob_start();
require __DIR__ . '/src/employees_panel.php';
$html = ob_get_clean();

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'html'     => $html,
    'total'    => $total,
    'page'     => $page,
    'pages'    => $pages,
    'perPage'  => $perPage,
    'showAll'  => $showAll,
    'isManual' => $isManual,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
