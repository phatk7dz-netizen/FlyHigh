<?php
$title = $title ?? 'FlyHigh';
$clientLayout = FLYHIGH_PORTAL === 'customer';
$adminPortal = FLYHIGH_PORTAL === 'admin';
$portalRoot = '/' . FLYHIGH_PORTAL;
$portalSignedIn = isset($_SESSION['user']);
$stylesheet = $clientLayout ? 'css/client.css' : 'css/app.css';
$styleVersion = filemtime(__DIR__ . '/../../../public/assets/' . $stylesheet);
$chatbotConfig = $clientLayout ? new ChatConfig() : null;
$chatbotEnabled = $chatbotConfig?->isEnabled() ?? false;
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= e($title) ?> · FlyHigh</title>
    <link rel="stylesheet" href="<?= e(asset_url('css/fonts.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url($stylesheet) . '?v=' . $styleVersion) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('css/validation.css') . '?v=' . filemtime(__DIR__ . '/../../../public/assets/css/validation.css')) ?>">
    <?php if ($chatbotEnabled): ?>
        <link rel="stylesheet" href="<?= e(asset_url('css/chatbot.css') . '?v=' . filemtime(__DIR__ . '/../../../public/assets/css/chatbot.css')) ?>">
    <?php endif; ?>
    <?php if (!$clientLayout): ?>
        <link rel="stylesheet" href="<?= e(asset_url('css/staff.css') . '?v=' . filemtime(__DIR__ . '/../../../public/assets/css/staff.css')) ?>">
    <?php endif; ?>
</head>
<body<?= $clientLayout ? ' class="client-site"' : ' class="staff-app-body"' ?>>
<?php if ($clientLayout): ?>
    <?php require __DIR__ . '/client-header.php'; ?>
<?php else: ?>
    <header class="staff-app-header">
        <a class="staff-site-brand" href="<?= e(base_url($adminPortal ? $portalRoot . ($portalSignedIn ? '/dashboard' : '/login') : '/')) ?>">
            <span class="staff-brand-mark" aria-hidden="true">F</span>
            <span>FlyHigh<small><?= $adminPortal ? 'QUẢN TRỊ' : 'TRAVEL OPERATIONS' ?></small></span>
        </a>
        <nav class="staff-header-nav" aria-label="Điều hướng nhanh">
            <span class="staff-header-status"><i aria-hidden="true"></i><?= $portalSignedIn ? 'Không gian làm việc' : ($adminPortal ? 'Cổng quản trị' : 'Cổng nhân viên') ?></span>
            <?php if ($portalSignedIn): ?>
                <a href="<?= e(base_url($portalRoot . '/dashboard')) ?>">Tổng quan <span aria-hidden="true">↗</span></a>
                <form method="post" action="<?= e(base_url($portalRoot . '/logout')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit">Đăng xuất</button>
                </form>
            <?php else: ?>
                <a href="<?= e(base_url('/')) ?>">Trang chủ <span aria-hidden="true">↗</span></a>
            <?php endif; ?>
        </nav>
    </header>
<?php endif; ?>
<main<?= $clientLayout ? ' id="main-content" class="client-main"' : ' class="staff-main"' ?>>
<?php if ($success = flash('success')): ?><p class="notice success" role="status"><?= e($success) ?></p><?php endif; ?>
<?php if ($errorMessage = flash('error')): ?><p class="notice error" role="alert"><?= e($errorMessage) ?></p><?php endif; ?>
