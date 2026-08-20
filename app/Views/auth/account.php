<?php
declare(strict_types=1);
/**
 * Trang tài khoản cá nhân: xem thông tin và đổi mật khẩu của chính mình.
 * Biến cần có: $user (array), $error (?string), $notice (?string), $csrf (string).
 */
?>
<div class="panel">
    <div class="detail-grid">
        <?php
        detailRow('Tên đăng nhập', $user['username']);
        detailRow('Họ và tên',     $user['full_name']);
        detailRow('Vai trò',       $user['role'] === 'admin' ? 'Quản trị viên' : 'Người xem');
        detailRow('Đăng nhập lần trước', $user['last_login_at'] ? date('d/m/Y H:i', strtotime((string) $user['last_login_at'])) : null);
        ?>
    </div>
</div>

<div class="panel">
    <h2 class="panel-title">Đổi mật khẩu</h2>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if ($notice): ?>
        <div class="alert alert-ok"><?= e($notice) ?></div>
    <?php endif; ?>

    <form method="post" action="account.php" class="auth-form auth-form-inline">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">

        <div class="field">
            <label for="current">Mật khẩu hiện tại</label>
            <input type="password" id="current" name="current" autocomplete="current-password" required>
        </div>

        <div class="field">
            <label for="new">Mật khẩu mới</label>
            <input type="password" id="new" name="new" autocomplete="new-password" minlength="10" required>
        </div>

        <div class="field">
            <label for="confirm">Nhập lại mật khẩu mới</label>
            <input type="password" id="confirm" name="confirm" autocomplete="new-password" minlength="10" required>
        </div>

        <button class="btn btn-primary" type="submit">Cập nhật</button>
    </form>

    <p class="muted-sm">Mật khẩu tối thiểu 10 ký tự.</p>
</div>
