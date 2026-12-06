<?php
$title = $title ?? 'FlyHigh';
$staffLayout = !empty($staffLayout);
$adminLayout = !empty($adminLayout);
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?></title>
    <link rel="stylesheet" href="<?= e(asset_url('css/app.css')) ?>">
</head>
<body>
<header>
    <a href="<?= e(base_url('/')) ?>">FlyHigh</a>
    <nav>
        <?php if ($staffLayout): ?>
            <a href="<?= e(base_url('/staff/dashboard')) ?>">Khu vực nhân viên</a>
        <?php elseif ($adminLayout): ?>
            <a href="<?= e(base_url('/admin/dashboard')) ?>">Quản trị</a>
            <a href="<?= e(base_url('/tours')) ?>">Tours</a>
        <?php else: ?>
            <a href="<?= e(base_url('/tours')) ?>">Tours</a>
            <?php if (isset($_SESSION['user'])): ?>
                <a href="<?= e(base_url('/account')) ?>">Tài khoản</a>
                <form method="post" action="<?= e(base_url('/logout')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit">Đăng xuất</button>
                </form>
            <?php else: ?>
                <a href="<?= e(base_url('/login')) ?>">Đăng nhập</a>
            <?php endif; ?>
        <?php endif; ?>
    </nav>
</header>
<main<?= ($staffLayout || $adminLayout) ? ' class="staff-main"' : '' ?>>
