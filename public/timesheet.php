<?php
declare(strict_types=1);

/** Entry point: bảng công dạng lịch (nhân viên × ngày). Mọi lần nạp sau đi qua timesheet_data.php. */

require dirname(__DIR__) . '/bootstrap.php';
require APP_PATH . '/Repositories/AttendanceRepository.php';
require APP_PATH . '/Repositories/ShiftRepository.php';
require APP_PATH . '/Services/AttendanceQueryService.php';
require APP_PATH . '/Services/ShiftTimesheetService.php';

$data = resolveShiftTimesheetListing($_GET);

view('layouts/header', ['pageTitle' => 'Bảng công tháng', 'bodyClass' => 'page-fit']);
view('timesheet/index', $data);
view('layouts/footer', ['scripts' => ['list-view.js', 'daily-grid.js']]);
