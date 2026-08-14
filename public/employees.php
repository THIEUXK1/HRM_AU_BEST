<?php
declare(strict_types=1);

/** Entry point: danh sách nhân viên (render khung ban đầu). Mọi lần nạp sau đi qua employees_data.php. */

require dirname(__DIR__) . '/bootstrap.php';
require APP_PATH . '/Repositories/EmployeeRepository.php';
require APP_PATH . '/Services/EmployeesQueryService.php';
require APP_PATH . '/Services/AuthService.php';

$user = requireAuth();

$data = resolveEmployeesListing($_GET);
auditRows(count($data['rows']));

view('layouts/header', ['pageTitle' => 'Danh sách nhân viên', 'bodyClass' => 'page-fit', 'user' => $user]);
view('employees/index', $data);
view('layouts/footer', ['scripts' => ['list-view.js']]);
