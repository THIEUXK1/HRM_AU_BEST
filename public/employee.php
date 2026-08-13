<?php
declare(strict_types=1);

/** Entry point: chi tiết một nhân viên theo ?code=. */

require dirname(__DIR__) . '/bootstrap.php';
require APP_PATH . '/Repositories/EmployeeRepository.php';

$code = trim((string) ($_GET['code'] ?? ''));

try {
    $emp = $code !== '' ? findEmployee($code) : null;
} catch (Throwable $ex) {
    $emp = null;
}

view('layouts/header', ['pageTitle' => $emp ? ($emp['full_name'] ?: $emp['employee_code']) : 'Không tìm thấy']);
view('employees/show', compact('emp', 'code'));
view('layouts/footer');
