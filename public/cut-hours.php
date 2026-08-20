<?php
declare(strict_types=1);

/** Entry point: giờ bị cắt khỏi bảng công để tuần không vượt trần. Nạp lại qua cut-hours_data.php. */

require dirname(__DIR__) . '/bootstrap.php';
require APP_PATH . '/Repositories/AttendanceRepository.php';
require APP_PATH . '/Repositories/ShiftRepository.php';
require APP_PATH . '/Services/AttendanceQueryService.php';
require APP_PATH . '/Services/ShiftTimesheetService.php';
require APP_PATH . '/Services/AuthService.php';

$user = requireAuth();

// Vỏ trang không đọc dữ liệu nhân sự -> không có gì để ghi vào nhật ký truy cập.
auditRows(null);

view('layouts/header', ['pageTitle' => 'Giờ bị cắt', 'bodyClass' => 'page-fit', 'user' => $user]);
view('cuthours/index');
view('layouts/footer', ['scripts' => ['list-view.js', 'daily-grid.js']]);
