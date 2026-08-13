<?php
/** @var string $pageTitle */
$pageTitle = $pageTitle ?? 'Trang chủ';
$bodyClass = $bodyClass ?? '';
$current   = basename($_SERVER['SCRIPT_NAME'], '.php');

$menu = [
    'index'     => ['label' => 'Tổng quan',       'icon' => '▦'],
    'employees' => ['label' => 'Danh sách nhân viên', 'icon' => '👥'],
    'sync-logs' => ['label' => 'Log đồng bộ',     'icon' => '🔄'],
];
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

<div class="layout">
    <aside class="sidebar">
        <div class="brand">
            <span class="brand-mark">BP</span>
            <span class="brand-text"><?= e($GLOBALS['config']['app']['name']) ?></span>
        </div>

        <nav class="nav">
            <?php foreach ($menu as $file => $item): ?>
                <a class="nav-item<?= $current === $file ? ' is-active' : '' ?>" href="<?= $file ?>.php">
                    <span class="nav-icon"><?= $item['icon'] ?></span>
                    <span><?= e($item['label']) ?></span>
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
            <div class="topbar-meta"><?= date('d/m/Y H:i') ?></div>
        </header>

        <div class="content">
