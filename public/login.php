<?php
declare(strict_types=1);

/** Entry point: đăng nhập. Trang DUY NHẤT không gọi requireAuth(). */

require dirname(__DIR__) . '/bootstrap.php';
require APP_PATH . '/Repositories/AuthRepository.php';
require APP_PATH . '/Repositories/AccessLogRepository.php';
require APP_PATH . '/Services/AuthService.php';

$next = safeNextUrl((string) ($_POST['next'] ?? $_GET['next'] ?? ''));

// Đã đăng nhập rồi thì không cần thấy form nữa.
if (currentUser()) {
    header('Location: ' . ($next ?: 'index.php'));
    exit;
}

$error    = null;
$username = trim((string) ($_POST['username'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValid($_POST['csrf'] ?? null)) {
        $error = 'Phiên làm việc đã hết hạn. Vui lòng thử lại.';
    } else {
        try {
            $result = attemptLogin($username, (string) ($_POST['password'] ?? ''));
            if ($result['ok']) {
                header('Location: ' . ($next ?: 'index.php'));
                exit;
            }
            $error = $result['error'];
        } catch (Throwable $ex) {
            // Không lộ chuỗi kết nối / stack trace cho người chưa xác thực.
            $error = 'Không kết nối được cơ sở dữ liệu. Báo quản trị viên.';
        }
    }
}

view('auth/login', [
    'error'    => $error,
    'username' => $username,
    'next'     => $next,
    'csrf'     => csrfToken(),
]);
