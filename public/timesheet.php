<?php
declare(strict_types=1);

/** Entry point: bảng công dạng lịch (nhân viên × ngày). Mọi lần nạp sau đi qua timesheet_data.php. */

require dirname(__DIR__) . '/bootstrap.php';
require APP_PATH . '/Repositories/AttendanceRepository.php';
require APP_PATH . '/Repositories/ShiftRepository.php';
require APP_PATH . '/Services/AttendanceQueryService.php';
require APP_PATH . '/Services/ShiftTimesheetService.php';
require APP_PATH . '/Services/AuthService.php';

$user = requireAuth();

// Vỏ trang không đọc dữ liệu nhân sự -> không có gì để ghi vào nhật ký truy cập.
auditRows(null);

view('layouts/header', ['pageTitle' => 'Bảng công tháng', 'bodyClass' => 'page-fit', 'user' => $user]);
view('timesheet/index');

// Hộp thoại lượt quẹt: mở khi ấn vào một ô của lưới.
view('layouts/punch_modal');
view('layouts/footer', ['scripts' => ['list-view.js', 'daily-grid.js', 'punch-modal.js']]);
