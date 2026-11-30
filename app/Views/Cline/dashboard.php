<?php $title = 'Khu vực khách hàng'; require __DIR__ . '/../layouts/header.php'; ?>
<h1>Xin chào <?= e($account['full_name']) ?></h1>
<section class="grid">
    <article>
        <h2>Khám phá tour</h2>
        <a href="<?= e(base_url('/tours')) ?>">Xem tour</a>
    </article>
    <article>
        <h2>Đơn của tôi</h2>
        <a href="<?= e(base_url('/bookings')) ?>">Xem tất cả đơn</a>
    </article>
    <article>
        <h2>Hồ sơ</h2>
        <a href="<?= e(base_url('/account')) ?>">Quản lý tài khoản</a>
    </article>
</section>
<?php if ($bookings): ?>
    <h2>Đơn gần đây</h2>
    <section class="grid">
        <?php foreach ($bookings as $booking): ?>
            <article>
                <h3><?= e($booking['tour_name']) ?></h3>
                <p><?= e($booking['booking_code']) ?> · <?= e(format_date($booking['departure_date'])) ?></p>
                <p><?= e(status_label($booking['status'])) ?></p>
                <a href="<?= e(base_url('/bookings/' . $booking['id'])) ?>">Xem đơn</a>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
