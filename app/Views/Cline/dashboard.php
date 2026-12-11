<?php
$title = 'Khu vực khách hàng';
$clientLayout = true;
require __DIR__ . '/../layouts/header.php';
?>
<section class="client-container client-section client-dashboard">
    <div class="client-dashboard-banner">
        <div>
            <p class="client-eyebrow">Khu vực khách hàng</p>
            <h1>Xin chào, <?= e($account['full_name']) ?></h1>
            <p>Xem đơn đặt tour và chuẩn bị cho chuyến đi tiếp theo.</p>
        </div>
        <a class="client-btn client-btn-gold" href="<?= e(base_url('/tours')) ?>">Khám phá tour <span aria-hidden="true">→</span></a>
    </div>

    <div class="client-card-grid client-dashboard-actions">
        <a class="client-card" href="<?= e(base_url('/tours')) ?>">
            <h2>Đặt tour</h2>
            <p>Khám phá lịch khởi hành và chọn hành trình phù hợp.</p>
            <strong>Xem tour <span aria-hidden="true">→</span></strong>
        </a>
        <a class="client-card" href="<?= e(base_url('/bookings')) ?>">
            <h2>Đơn của tôi</h2>
            <p>Kiểm tra trạng thái đơn và thông tin thanh toán.</p>
            <strong>Xem đơn <span aria-hidden="true">→</span></strong>
        </a>
        <a class="client-card" href="<?= e(base_url('/account')) ?>">
            <h2>Hồ sơ cá nhân</h2>
            <p>Cập nhật thông tin liên hệ của bạn.</p>
            <strong>Quản lý hồ sơ <span aria-hidden="true">→</span></strong>
        </a>
        <a class="client-card" href="<?= e(base_url('/support')) ?>">
            <h2>Hỗ trợ khách hàng</h2>
            <p>Gửi yêu cầu hoặc xem phản hồi từ FlyHigh.</p>
            <strong>Mở hỗ trợ <span aria-hidden="true">→</span></strong>
        </a>
    </div>

    <div class="client-section-heading">
        <h2>Đơn gần đây</h2>
        <?php if ($bookings): ?><a class="client-btn client-btn-outline" href="<?= e(base_url('/bookings')) ?>">Xem tất cả đơn</a><?php endif; ?>
    </div>
    <?php if (!$bookings): ?>
        <div class="client-empty client-empty-action">
            <div><h3>Bạn chưa có đơn đặt tour</h3><p>Sau khi đặt, lịch khởi hành và trạng thái đơn sẽ hiển thị tại đây.</p></div>
            <a class="client-btn client-btn-outline" href="<?= e(base_url('/tours')) ?>">Tìm tour</a>
        </div>
    <?php else: ?>
        <div class="client-card-grid">
            <?php foreach ($bookings as $booking): ?>
                <article class="client-card">
                    <h3><?= e($booking['tour_name']) ?></h3>
                    <p>Mã đơn <?= e($booking['booking_code']) ?></p>
                    <p><?= e(format_date($booking['departure_date'])) ?> · <?= e(status_label($booking['status'])) ?></p>
                    <a href="<?= e(base_url('/bookings/' . $booking['id'])) ?>">Xem chi tiết <span aria-hidden="true">→</span></a>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
