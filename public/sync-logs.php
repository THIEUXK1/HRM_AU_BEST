<?php
declare(strict_types=1);

/** Entry point: lịch sử các lần chạy job đồng bộ. */

require dirname(__DIR__) . '/bootstrap.php';
require APP_PATH . '/Repositories/EmployeeRepository.php';
require APP_PATH . '/Services/AuthService.php';

$user = requireAuth();

try {
    $logs  = listSyncLogs(50);
    $error = null;
} catch (Throwable $ex) {
    $error = $ex->getMessage();
    $logs  = [];
}

view('layouts/header', ['pageTitle' => 'Log đồng bộ', 'user' => $user]);
view('sync/index', compact('logs', 'error'));
view('layouts/footer');
