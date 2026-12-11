<?php
$clientUser = $_SESSION['user'] ?? null;
$clientPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$clientNav = [
    '/' => 'Trang chủ', '/tours' => 'Khám phá tour', '/destinations' => 'Điểm đến',
    '/articles' => 'Bài viết', '/reviews' => 'Đánh giá', '/policies' => 'Chính sách',
];
?>
<a class="client-skip" href="#main-content">Đến nội dung chính</a>
<header class="client-header" data-client-header>
    <div class="client-container client-header-content">
        <a class="client-brand" href="<?= e(base_url('/')) ?>">
            <span class="client-brand-mark" aria-hidden="true">F</span>
            <strong>Fly<span>High</span></strong>
        </a>
        <button type="button" class="client-menu-toggle" aria-controls="client-navigation" aria-expanded="false" data-client-menu-toggle hidden>
            <span class="client-menu-icon" aria-hidden="true"></span> Menu
        </button>
        <div id="client-navigation" class="client-header-menu">
        <nav class="client-nav" aria-label="Điều hướng chính">
            <?php foreach ($clientNav as $clientHref => $clientLabel): ?>
                <?php $clientUrl = base_url($clientHref); ?>
                <?php $clientNavActive = $clientUrl === $clientPath || ($clientHref !== '/' && is_string($clientPath)
                    && (str_starts_with($clientPath, $clientUrl . '/') || ($clientHref === '/tours' && str_starts_with($clientPath, base_url('/tour/'))))); ?>
                <a href="<?= e($clientUrl) ?>"<?= $clientNavActive ? ' aria-current="page"' : '' ?>><?= e($clientLabel) ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="client-actions">
            <?php if ($clientUser): ?>
                <details class="client-account-menu">
                    <summary><span><?= e($clientUser['name'] ?? 'Tài khoản') ?></span></summary>
                    <div>
                        <a href="<?= e(base_url('/client/dashboard')) ?>">Khu vực khách hàng</a>
                        <a href="<?= e(base_url('/bookings')) ?>">Đơn của tôi</a>
                        <a href="<?= e(base_url('/account')) ?>">Thông tin cá nhân</a>
                        <a href="<?= e(base_url('/support')) ?>">Hỗ trợ khách hàng</a>
                        <form method="post" action="<?= e(base_url('/logout')) ?>">
                            <?= csrf_field() ?>
                            <button type="submit">Đăng xuất</button>
                        </form>
                    </div>
                </details>
            <?php else: ?>
                <a class="client-btn client-btn-outline" href="<?= e(base_url('/login')) ?>">Đăng nhập</a>
                <a class="client-btn" href="<?= e(base_url('/register')) ?>">Đăng ký</a>
            <?php endif; ?>
        </div>
        </div>
    </div>
</header>
