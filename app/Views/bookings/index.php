<?php $title = 'Đơn của tôi'; require __DIR__ . '/../layouts/header.php'; ?>
<h1>Đơn của tôi</h1>
<?php if (!$bookings): ?>
    <p>Bạn chưa có đơn đặt tour.</p>
    <a class="button" href="<?= e(base_url('/tours')) ?>">Khám phá tour</a>
<?php endif; ?>
<section class="grid">
    <?php foreach ($bookings as $booking): ?>
        <article>
            <h2><?= e($booking['tour_name']) ?></h2>
            <p><?= e($booking['booking_code']) ?> · <?= e(format_date($booking['departure_date'])) ?></p>
            <p><?= e(status_label($booking['status'])) ?> · <?= e(status_label($booking['payment_status'])) ?></p>
            <p><?= e(money($booking['total_amount'])) ?></p>
            <a href="<?= e(base_url('/bookings/' . $booking['id'])) ?>">Xem đơn</a>
        </article>
    <?php endforeach; ?>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
