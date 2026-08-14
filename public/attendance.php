<?php
declare(strict_types=1);

/** Entry point: xem công của nhân viên. Mọi lần nạp sau đi qua attendance_data.php. */

require dirname(__DIR__) . '/bootstrap.php';
require APP_PATH . '/Repositories/AttendanceRepository.php';
require APP_PATH . '/Services/AttendanceQueryService.php';
require APP_PATH . '/Services/AuthService.php';

$user = requireAuth();

$data = resolveAttendanceListing($_GET);
auditRows(count($data['rows']));

view('layouts/header', ['pageTitle' => 'Chấm công', 'bodyClass' => 'page-fit', 'user' => $user]);
view('attendance/index', $data);
view('layouts/footer', ['scripts' => ['list-view.js']]);
