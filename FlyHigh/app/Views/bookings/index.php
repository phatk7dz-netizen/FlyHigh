<?php $pageTitle = 'Đơn đặt tour của tôi'; require __DIR__ . '/../layouts/header.php'; ?>
<section class="section container">
    <?php if ($message = flash('success')): ?><p class="form-success" role="status"><?= e($message) ?></p><?php endif; ?>
    <?php if ($message = flash('error')): ?><p class="form-alert" role="alert"><?= e($message) ?></p><?php endif; ?>
    <div class="section-heading"><div><p class="eyebrow">TÀI KHOẢN CỦA TÔI</p><h1>Đơn đặt tour</h1><p>Theo dõi hành trình, trạng thái đơn và thanh toán của bạn.</p></div><a class="btn primary" href="<?= e(base_url('/tours')) ?>">Đặt tour mới</a></div>
    <?php if (!$bookings): ?>
        <div class="empty"><h2>Chưa có đơn đặt tour</h2><p>Hãy chọn một hành trình để bắt đầu chuyến đi.</p><a class="btn primary" href="<?= e(base_url('/tours')) ?>">Khám phá tour</a></div>
    <?php else: ?>
        <div class="booking-list"><?php foreach ($bookings as $booking): ?>
            <article class="booking-list-card"><img class="booking-list-image" loading="lazy" src="<?= $imageUrl($booking['tour_image'] ?? null) ?>" alt="<?= e($booking['tour_name']) ?>"><div class="booking-list-main"><p class="eyebrow">MÃ ĐƠN <?= e($booking['booking_code']) ?></p><h2><?= e($booking['tour_name']) ?></h2><p>Khởi hành: <?= e(format_date($booking['departure_date'])) ?></p><div class="booking-statuses"><span class="status-pill"><?= e(status_label($booking['status'])) ?></span><span class="status-pill status-payment"><?= e(status_label($booking['payment_status'])) ?></span></div></div><div class="booking-list-meta"><strong><?= e(money($booking['total_amount'])) ?></strong><a class="btn outline" href="<?= e(base_url('/bookings/' . $booking['id'])) ?>">Xem chi tiết</a><?php if (in_array($booking['status'], ['pending','confirmed'], true) && in_array($booking['payment_status'], ['unpaid','partial'], true) && empty($booking['payment_in_review'])): ?><a class="btn primary" href="<?= e(base_url('/bookings/' . $booking['id'] . '/payment')) ?>">Thanh toán tiếp</a><?php endif; ?></div></article>
        <?php endforeach; ?></div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
