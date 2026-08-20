<?php
declare(strict_types=1);

/** Entry point: tài khoản cá nhân — xem thông tin và đổi mật khẩu của chính mình. */

require dirname(__DIR__) . '/bootstrap.php';
require APP_PATH . '/Repositories/AuthRepository.php';
require APP_PATH . '/Repositories/AccessLogRepository.php';
require APP_PATH . '/Services/AuthService.php';

$user   = requireAuth();
$error  = null;
$notice = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = (string) ($_POST['current'] ?? '');
    $new     = (string) ($_POST['new'] ?? '');
    $confirm = (string) ($_POST['confirm'] ?? '');

    // Đọc lại bản đầy đủ vì currentUser() đã bỏ password_hash trước khi trả ra.
    $full = findUserById((int) $user['id']);

    if (!csrfValid($_POST['csrf'] ?? null)) {
        $error = 'Phiên làm việc đã hết hạn. Vui lòng thử lại.';
    } elseif (!$full || !password_verify($current, $full['password_hash'])) {
        $error = 'Mật khẩu hiện tại không đúng.';
    } elseif (mb_strlen($new) < 10) {
        $error = 'Mật khẩu mới phải có ít nhất 10 ký tự.';
    } elseif ($new !== $confirm) {
        $error = 'Hai lần nhập mật khẩu mới không khớp.';
    } elseif ($new === $current) {
        $error = 'Mật khẩu mới phải khác mật khẩu hiện tại.';
    } else {
        updateUserPassword((int) $user['id'], password_hash($new, PASSWORD_DEFAULT));
        auditEvent('password_change', ['username' => $user['username'], 'user_id' => (int) $user['id']]);
        $notice = 'Đã đổi mật khẩu.';
    }
}

view('layouts/header', ['pageTitle' => 'Tài khoản', 'user' => $user]);
view('auth/account', compact('user', 'error', 'notice') + ['csrf' => csrfToken()]);
view('layouts/footer');
