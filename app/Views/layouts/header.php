<?php $title = $title ?? 'FlyHigh'; ?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?></title>
    <link rel="stylesheet" href="<?= e(asset_url('css/app.css')) ?>">
</head>
<body class="<?= !empty($staffLayout) ? 'staff-app-body' : '' ?>">
<?php if (!empty($staffLayout)): ?>
<header class="staff-app-header">
    <a class="staff-site-brand" href="<?= e(base_url('/')) ?>"><span class="staff-brand-mark">F</span><span>FlyHigh<small>TRAVEL OPERATIONS</small></span></a>
    <nav class="staff-header-nav" aria-label="Điều hướng nhanh">
        <span class="staff-header-status"><i></i><?= isset($_SESSION['user']) ? 'Không gian làm việc' : 'Cổng nhân viên' ?></span>
        <?php if (isset($_SESSION['user'])): ?>
            <a href="<?= e(base_url('/staff/dashboard')) ?>">Tổng quan <span aria-hidden="true">↗</span></a>
        <?php else: ?>
            <a href="<?= e(base_url('/')) ?>">Trang chủ <span aria-hidden="true">↗</span></a>
        <?php endif; ?>
    </nav>
</header>
<?php else: ?>
<header class="site-header">
    <a href="<?= e(base_url('/')) ?>">FlyHigh</a>
    <nav>
        <a href="<?= e(base_url('/tours')) ?>">Tours</a>
        <?php if (isset($_SESSION['user'])): ?>
            <form method="post" action="<?= e(base_url('/logout')) ?>"><?= csrf_field() ?><button>Đăng xuất</button></form>
        <?php else: ?>
            <a href="<?= e(base_url('/login')) ?>">Đăng nhập</a>
        <?php endif; ?>
    </nav>
</header>
<?php endif; ?>
<main<?= !empty($staffLayout) ? ' class="staff-main"' : '' ?>>
