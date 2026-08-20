<?php
declare(strict_types=1);

/** Entry point: nhật ký truy cập (chỉ quản trị viên). Mọi lần nạp sau đi qua access-logs_data.php. */

require dirname(__DIR__) . '/bootstrap.php';
require APP_PATH . '/Repositories/AuthRepository.php';
require APP_PATH . '/Repositories/AccessLogRepository.php';
require APP_PATH . '/Services/AuthService.php';
require APP_PATH . '/Services/AccessLogQueryService.php';

$user = requireAuth();
requireAdmin($user);

// Vỏ trang không đọc dữ liệu nhân sự -> không có gì để ghi vào nhật ký truy cập.
auditRows(null);

view('layouts/header', ['pageTitle' => 'Nhật ký truy cập', 'bodyClass' => 'page-fit', 'user' => $user]);
view('accesslogs/index');
view('layouts/footer', ['scripts' => ['list-view.js']]);
