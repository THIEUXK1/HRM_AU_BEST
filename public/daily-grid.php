<?php
declare(strict_types=1);

/** Entry point: bảng công theo ngày, bố cục theo mẫu HRM. Nạp lại qua daily-grid_data.php. */

require dirname(__DIR__) . '/bootstrap.php';
require APP_PATH . '/Repositories/AttendanceRepository.php';
require APP_PATH . '/Services/AttendanceQueryService.php';

$data = resolveTimesheetListing($_GET);

view('layouts/header', ['pageTitle' => 'Bảng công theo ngày', 'bodyClass' => 'page-fit']);
view('dailygrid/index', $data);
view('layouts/footer', ['scripts' => ['list-view.js']]);
