<?php
declare(strict_types=1);

/** Entry point: xem công của nhân viên. Mọi lần nạp sau đi qua attendance_data.php. */

require dirname(__DIR__) . '/bootstrap.php';
require APP_PATH . '/Repositories/AttendanceRepository.php';
require APP_PATH . '/Services/AttendanceQueryService.php';
require APP_PATH . '/Services/AuthService.php';

$user = requireAuth();

// Vỏ trang không đọc dữ liệu nhân sự -> không có gì để ghi vào nhật ký truy cập.
auditRows(null);

view('layouts/header', ['pageTitle' => 'Chấm công', 'bodyClass' => 'page-fit', 'user' => $user]);
view('attendance/index');
view('layouts/footer', ['scripts' => ['list-view.js']]);
