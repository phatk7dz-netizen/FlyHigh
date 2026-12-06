<?php $title = $title ?? 'FlyHigh'; ?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= e($title) ?> · FlyHigh</title>
    <link rel="stylesheet" href="<?= e(asset_url('css/app.css')) ?>">
</head>
<body>
<header>
    <a href="<?= e(base_url('/')) ?>">FlyHigh</a>
    <nav aria-label="Điều hướng chính">
        <a href="<?= e(base_url('/tours')) ?>">Tour du lịch</a>
        <?php if (isset($_SESSION['user'])): ?>
            <?php if (($_SESSION['user']['role'] ?? '') === 'customer'): ?>
                <a href="<?= e(base_url('/client/dashboard')) ?>">Khu vực khách hàng</a>
            <?php endif; ?>
            <?php if (strtolower($_SESSION['user']['role'] ?? '') === 'admin'): ?>
                <a href="<?= e(base_url('/admin/dashboard')) ?>">Quản trị</a>
            <?php elseif (in_array(strtolower($_SESSION['user']['role'] ?? ''), ['staff','employee'], true)): ?>
                <a href="<?= e(base_url('/staff/dashboard')) ?>">Nhân viên</a>
            <?php endif; ?>
            <a href="<?= e(base_url('/bookings')) ?>">Đơn của tôi</a>
            <a href="<?= e(base_url('/account')) ?>">Tài khoản</a>
            <form method="post" action="<?= e(base_url('/logout')) ?>"><?= csrf_field() ?><button>Đăng xuất</button></form>
        <?php else: ?>
            <a href="<?= e(base_url('/login')) ?>">Đăng nhập</a>
        <?php endif; ?>
    </nav>
</header>
<main>
<?php if ($success = flash('success')): ?><p class="notice success" role="status"><?= e($success) ?></p><?php endif; ?>
<?php if ($errorMessage = flash('error')): ?><p class="notice error" role="alert"><?= e($errorMessage) ?></p><?php endif; ?>
