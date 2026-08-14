<?php
declare(strict_types=1);

/** Entry point: trang tổng quan. Chỉ điều phối — không SQL, không HTML. */

require dirname(__DIR__) . '/bootstrap.php';
require APP_PATH . '/Repositories/EmployeeRepository.php';
require APP_PATH . '/Services/AuthService.php';

$user = requireAuth();

try {
    $stats     = dashboardStats();
    $companies = listCompanies(true);
    $lastSync  = listSyncLogs(1)[0] ?? null;
    $error     = null;
} catch (Throwable $ex) {
    $error = $ex->getMessage();
    $stats = $companies = [];
    $lastSync = null;
}

view('layouts/header', ['pageTitle' => 'Tổng quan', 'user' => $user]);
view('dashboard/index', compact('stats', 'companies', 'lastSync', 'error'));
view('layouts/footer');
