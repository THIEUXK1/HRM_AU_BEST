<?php
declare(strict_types=1);
/**
 * Trang đăng nhập. Không dùng layout chung vì chưa có người dùng — sidebar/menu
 * sẽ để lộ cấu trúc hệ thống cho người chưa xác thực.
 * Biến cần có: $error (?string), $username (string), $next (string), $csrf (string).
 */
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Đăng nhập · <?= e($GLOBALS['config']['app']['name']) ?></title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="page-auth">

<div class="auth-box">
    <div class="auth-brand">
        <span class="brand-mark">BP</span>
        <span><?= e($GLOBALS['config']['app']['name']) ?></span>
    </div>
    <p class="auth-sub">Cổng tra cứu nhân sự nội bộ</p>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="login.php" class="auth-form">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="next" value="<?= e($next) ?>">

        <div class="field">
            <label for="username">Tên đăng nhập</label>
            <input type="text" id="username" name="username" value="<?= e($username) ?>"
                   autocomplete="username" autofocus required>
        </div>

        <div class="field">
            <label for="password">Mật khẩu</label>
            <input type="password" id="password" name="password"
                   autocomplete="current-password" required>
        </div>

        <button class="btn btn-primary" type="submit">Đăng nhập</button>
    </form>

    <p class="auth-note">
        Mọi lượt xem dữ liệu nhân sự đều được ghi nhật ký.
    </p>
</div>

</body>
</html>
