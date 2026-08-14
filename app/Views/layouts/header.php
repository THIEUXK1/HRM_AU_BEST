<?php
/** @var string $pageTitle */
$pageTitle = $pageTitle ?? 'Trang chủ';
$bodyClass = $bodyClass ?? '';
$current   = basename($_SERVER['SCRIPT_NAME'], '.php');

// Entry point truyền vào từ requireAuth(); mảng rỗng chỉ xảy ra ở trang không cần đăng nhập.
$user = $user ?? [];

$menu = [
    'index'     => ['label' => 'Tổng quan',       'icon' => '▦'],
    'employees'  => ['label' => 'Danh sách nhân viên', 'icon' => '👥'],
    'attendance' => ['label' => 'Chấm công',       'icon' => '🕒'],
    'timesheet'  => ['label' => 'Bảng công tháng', 'icon' => '📅'],
    'daily-grid' => ['label' => 'Bảng công theo ngày', 'icon' => '📋'],
    'sync-logs'  => ['label' => 'Log đồng bộ',     'icon' => '🔄'],
];

// Nhật ký truy cập chứa dấu vết của mọi người dùng -> chỉ quản trị viên thấy mục này.
if (($user['role'] ?? '') === 'admin') {
    $menu['access-logs'] = ['label' => 'Nhật ký truy cập', 'icon' => '🛡'];
}
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> · <?= e($GLOBALS['config']['app']['name']) ?></title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body<?= $bodyClass ? ' class="' . e($bodyClass) . '"' : '' ?>>
<script>
/* Đọc trạng thái thu gọn menu trước khi vẽ trang, tránh nháy sidebar rộng rồi mới co lại. */
if (localStorage.getItem('sidebarCollapsed') === '1') {
    document.documentElement.classList.add('sidebar-collapsed');
}
</script>

<div class="layout">
    <aside class="sidebar">
        <div class="brand">
            <span class="brand-mark">BP</span>
            <span class="brand-text"><?= e($GLOBALS['config']['app']['name']) ?></span>
            <button type="button" class="sidebar-toggle" id="sidebarToggle" title="Thu gọn menu" aria-label="Thu gọn menu">‹</button>
        </div>

        <nav class="nav">
            <?php foreach ($menu as $file => $item): ?>
                <a class="nav-item<?= $current === $file ? ' is-active' : '' ?>" href="<?= $file ?>.php" title="<?= e($item['label']) ?>">
                    <span class="nav-icon"><?= $item['icon'] ?></span>
                    <span class="nav-label"><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-foot">
            <div class="muted-sm">Nguồn dữ liệu</div>
            <div class="mono-sm">HRMS → HRM_AU2</div>
        </div>
    </aside>

    <main class="main">
        <header class="topbar">
            <h1><?= e($pageTitle) ?></h1>
            <div class="topbar-meta">
                <span><?= date('d/m/Y H:i') ?></span>
                <?php if ($user): ?>
                    <a class="user-chip" href="account.php" title="Tài khoản của tôi">
                        <?= e($user['full_name'] ?: $user['username']) ?>
                    </a>
                    <a class="btn btn-ghost btn-sm" href="logout.php">Đăng xuất</a>
                <?php endif; ?>
            </div>
        </header>

        <div class="content">
