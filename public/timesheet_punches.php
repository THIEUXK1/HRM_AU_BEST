<?php
declare(strict_types=1);

/**
 * Endpoint JSON cho hộp thoại lượt quẹt của một ô lưới.
 * Dùng chung cho timesheet.php và daily-grid.php — cả hai là lưới ngày × người.
 */

require dirname(__DIR__) . '/bootstrap.php';
require APP_PATH . '/Repositories/AttendanceRepository.php';
require APP_PATH . '/Repositories/ShiftRepository.php';
require APP_PATH . '/Services/ShiftTimesheetService.php';
require APP_PATH . '/Services/PunchDetailService.php';
require APP_PATH . '/Services/AuthService.php';

requireAuth(true);

$p = resolvePunchDetail((string) ($_GET['code'] ?? ''), (string) ($_GET['date'] ?? ''));

// Ghi nhật ký đúng khối lượng dữ liệu nhân sự đã xem: số lượt quẹt đọc được.
auditRows(count($p['punches']) + count($p['punches_next']));

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'html'  => renderToString('timesheet/punches', ['p' => $p]),
    'error' => $p['error'],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
