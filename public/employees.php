<?php
declare(strict_types=1);

/** Entry point: danh sách nhân viên (render khung ban đầu). Mọi lần nạp sau đi qua employees_data.php. */

require dirname(__DIR__) . '/bootstrap.php';
require APP_PATH . '/Repositories/EmployeeRepository.php';
require APP_PATH . '/Services/EmployeesQueryService.php';

$data = resolveEmployeesListing($_GET);

view('layouts/header', ['pageTitle' => 'Danh sách nhân viên', 'bodyClass' => 'page-fit']);
view('employees/index', $data);
view('layouts/footer', ['scripts' => ['list-view.js']]);
