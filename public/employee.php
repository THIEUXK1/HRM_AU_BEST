<?php
declare(strict_types=1);

/** Entry point: chi tiết một nhân viên theo ?code=. */

require dirname(__DIR__) . '/bootstrap.php';
require APP_PATH . '/Repositories/EmployeeRepository.php';
require APP_PATH . '/Services/AuthService.php';

$user = requireAuth();

$code = trim((string) ($_GET['code'] ?? ''));

try {
    $emp = $code !== '' ? findEmployee($code) : null;
} catch (Throwable $ex) {
    $emp = null;
}

// Xem hồ sơ một người là hành vi nhạy cảm nhất trong app — ghi rõ đã mở hồ sơ nào.
auditTarget($emp ? $emp['employee_code'] : null);
auditRows($emp ? 1 : 0);

view('layouts/header', ['pageTitle' => $emp ? ($emp['full_name'] ?: $emp['employee_code']) : 'Không tìm thấy', 'user' => $user]);
view('employees/show', compact('emp', 'code'));
view('layouts/footer');
