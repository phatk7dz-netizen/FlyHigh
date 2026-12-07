<?php require __DIR__ . '/../layouts/header.php'; ?>
<section class="section container client-dashboard">
    <p class="eyebrow">KHU VỰC KHÁCH HÀNG</p>
    <h1>Xin chào, <?= $escape($_SESSION['user']['name'] ?? '') ?></h1>
    <p>Quản lý hồ sơ, đặt tour và theo dõi các đơn của bạn tại đây.</p>
    <div class="home-panels">
        <a class="home-panel" href="<?= $url('/tours') ?>"><span>01</span><h3>Đặt tour</h3><p>Khám phá lịch khởi hành và chọn hành trình phù hợp.</p><b>Xem tour →</b></a>
        <a class="home-panel" href="<?= $url('/bookings') ?>"><span>02</span><h3>Đơn của tôi</h3><p>Kiểm tra trạng thái đơn và thông tin thanh toán.</p><b>Xem đơn →</b></a>
        <a class="home-panel" href="<?= $url('/account') ?>"><span>03</span><h3>Hồ sơ cá nhân</h3><p>Cập nhật thông tin liên hệ của bạn.</p><b>Quản lý hồ sơ →</b></a>
    </div>
    <h2 class="client-subheading">Đơn gần đây</h2>
    <?php if (!$bookings): ?>
        <p class="empty">Bạn chưa có đơn đặt tour nào.</p>
    <?php else: ?>
        <div class="article-grid">
            <?php foreach ($bookings as $booking): ?>
                <article class="home-panel"><h3><?= $escape($booking['tour_name']) ?></h3><p>Mã đơn: <?= $escape($booking['booking_code']) ?></p><p><?= $escape($booking['departure_date']) ?> · <?= $escape($booking['status']) ?></p><b><a href="<?= $url('/bookings/' . $booking['id']) ?>">Xem chi tiết →</a></b></article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
