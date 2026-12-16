<?php
$escape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$url = static fn (string $path = '/'): string => $escape(BASE_URL . $path);
$asset = static fn (string $path): string => $escape(ASSET_URL . '/' . $path);
$money = static fn ($amount): string => number_format((float) $amount, 0, ',', '.') . ' đ';
$imageUrl = static fn (?string $image): string => $image && preg_match('~^https?://~i', $image) ? $escape($image) : $asset('images/' . ($image ?: 'halong.jpg'));
$formatDate = static fn (string $date): string => date('d/m/Y', strtotime($date));
require_once __DIR__ . '/../../Services/ChatConfig.php';
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$basePath = rtrim(BASE_URL, '/');
if ($basePath !== '' && $requestPath === $basePath) {
    $requestPath = '/';
} elseif ($basePath !== '' && str_starts_with($requestPath, $basePath . '/')) {
    $requestPath = substr($requestPath, strlen($basePath));
}
$currentPath = rtrim($requestPath, '/') ?: '/';
$chatbotRole = strtolower((string) ($_SESSION['user']['role'] ?? ''));
$chatbotAuthPage = preg_match('#^/(?:login|register|verify-email|forgot-password(?:/verify)?|reset-password|auth(?:/|$))#', $currentPath) === 1;
$chatbotAdminPage = str_starts_with($currentPath, '/admin');
$chatbotGuestPage = preg_match('#^/(?:|tours(?:/\d+)?|destinations|articles(?:/\d+)?|reviews|policies)$#', $currentPath) === 1;
$chatbotEnabled = (new ChatConfig())->isEnabled()
    && !$chatbotAuthPage
    && !$chatbotAdminPage
    && (isset($_SESSION['user']) ? $chatbotRole === 'customer' : $chatbotGuestPage);
$navigation = [
    '/' => 'Trang chủ',
    '/tours' => 'Khám phá tour',
    '/destinations' => 'Điểm đến',
    '/articles' => 'Bài viết',
    '/reviews' => 'Đánh giá',
    '/policies' => 'Chính sách',
];
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $escape($pageTitle ?? 'Du lịch và khám phá') ?> | FlyHigh</title>
    <link rel="stylesheet" href="<?= $asset('css/style.css') ?>?v=20261206-1">
    <?php if (strpos($currentPath, '/admin') !== 0): ?><link rel="stylesheet" href="<?= $asset('css/client-polish.css') ?>?v=20261206-12"><?php endif; ?>
    <?php if ($chatbotEnabled): ?><link rel="stylesheet" href="<?= $asset('css/chatbot.css') ?>?v=20261216-2"><?php endif; ?>
    <script defer src="<?= $asset('js/main.js') ?>?v=20261206-7"></script>
</head>
<body data-page="<?= $escape($currentPath) ?>" data-image-fallback="<?= $asset('images/halong.jpg') ?>">
<a class="skip-link" href="#main-content">Đến nội dung chính</a>
<header class="header">
    <div class="container site-header">
        <div class="site-brand">
            <a class="brand" href="<?= $url() ?>">
                <span class="brand-mark" aria-hidden="true">F</span>
                <span><strong>FlyHigh</strong><small>DU LỊCH &amp; KHÁM PHÁ</small></span>
            </a>
        </div>
        <button class="client-menu-toggle" type="button" style="display:grid" aria-label="Mở menu" aria-controls="navigation" aria-expanded="false"><span aria-hidden="true"></span></button>
        <nav id="navigation" aria-label="Điều hướng chính">
            <?php foreach ($navigation as $target => $label): ?>
                <?php $active = $currentPath === $target || ($target !== '/' && strpos($currentPath, $target . '/') === 0); ?>
                <a href="<?= $url($target) ?>"<?= $active ? ' aria-current="page"' : '' ?>><?= $escape($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="account auth-actions">
            <?php if (!empty($_SESSION['user'])): ?>
                <details class="account-menu">
                    <summary><?= $escape($_SESSION['user']['name'] ?? 'Tài khoản') ?></summary>
                    <div class="account-dropdown">
                        <?php if (in_array($_SESSION['user']['role'] ?? '', ['admin','staff'], true)): ?>
                            <a href="<?= $url('/admin/dashboard') ?>">Khu vực quản trị</a><a href="<?= $url('/admin/bookings') ?>">Quản lý đơn</a><a href="<?= $url('/admin/payments') ?>">Đối soát thanh toán</a><a href="<?= $url('/admin/cancellations') ?>">Yêu cầu hủy</a><a href="<?= $url('/admin/support') ?>">Hỗ trợ khách hàng</a>
                        <?php endif; ?>
                        <a href="<?= $url('/client/dashboard') ?>">Tổng quan</a>
                        <a href="<?= $url('/account') ?>">Thông tin cá nhân</a>
                        <a href="<?= $url('/bookings') ?>">Đơn đặt tour của tôi</a>
                        <a href="<?= $url('/support') ?>">Hỗ trợ khách hàng</a>
                        <form method="post" action="<?= $url('/logout') ?>">
                            <input type="hidden" name="csrf" value="<?= $escape(AuthController::token()) ?>">
                            <button type="submit">Đăng xuất</button>
                        </form>
                    </div>
                </details>
                <a class="btn primary" href="<?= $url('/tours') ?>">Đặt tour</a>
            <?php else: ?>
                <a class="btn subtle" href="<?= $url('/login') ?>">Đăng nhập</a>
                <a class="btn primary" href="<?= $url('/register') ?>">Đăng ký</a>
            <?php endif; ?>
        </div>
    </div>
</header>
<main id="main-content">
