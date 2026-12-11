<?php
$title = 'Đơn của tôi';
$clientLayout = true;
require __DIR__ . '/../layouts/header.php';
?>
<section class="client-container client-section">
    <p class="client-eyebrow">Tài khoản của tôi</p>
    <div class="client-section-heading">
        <h1>Đơn đặt tour</h1>
        <a class="client-btn" href="<?= e(base_url('/tours')) ?>">Đặt tour mới</a>
    </div>
    <?php if (!$bookings): ?>
        <p class="client-empty">Bạn chưa có đơn đặt tour nào.</p>
    <?php else: ?>
        <div class="client-card-grid">
            <?php foreach ($bookings as $booking): ?>
                <?php $photo = client_image_url($booking['tour_image']); ?>
                <article class="client-card client-tour-card">
                    <?php if ($photo): ?><img src="<?= e($photo) ?>" alt="" loading="lazy" data-photo><?php endif; ?>
                    <div class="client-card-content">
                        <p class="client-eyebrow">Mã đơn <?= e($booking['booking_code']) ?></p>
                        <h2><?= e($booking['tour_name']) ?></h2>
                        <p>Khởi hành <?= e(format_date($booking['departure_date'])) ?></p>
                        <p><?= $booking['status'] === 'confirmed' ? 'Đặt tour thành công' : e(status_label($booking['status'])) ?> · <?= e(status_label($booking['payment_status'])) ?></p>
                        <p><strong><?= e(money($booking['total_amount'])) ?></strong></p>
                        <a href="<?= e(base_url('/bookings/' . $booking['id'])) ?>">Xem chi tiết <span aria-hidden="true">→</span></a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
