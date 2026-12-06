<?php $title = 'Chi tiết đơn đặt tour'; require __DIR__ . '/../layouts/header.php'; ?>
<a href="<?= e(base_url('/bookings')) ?>">Về Đơn của tôi</a>
<h1><?= e($booking['tour_name']) ?></h1>
<p>Mã đặt tour <strong><?= e($booking['booking_code']) ?></strong></p>
<section class="grid">
    <article>
        <h2>Thông tin đơn</h2>
        <dl>
            <dt>Ngày khởi hành</dt><dd><?= e(format_date($booking['departure_date'])) ?></dd>
            <dt>Trạng thái đơn</dt><dd><?= e(status_label($booking['status'])) ?></dd>
            <dt>Thanh toán</dt><dd><?= e(status_label($booking['payment_status'])) ?></dd>
            <dt>Tổng tiền</dt><dd><?= e(money($booking['total_amount'])) ?></dd>
            <dt>Còn phải trả</dt><dd><?= $booking['remaining_amount'] === null ? 'Chưa cập nhật' : e(money($booking['remaining_amount'])) ?></dd>
        </dl>
        <a class="button" href="<?= e(base_url('/payments/' . $booking['id'])) ?>">Thanh toán bằng mã QR</a>
    </article>
    <article>
        <h2>Thông tin liên hệ</h2>
        <p><?= e($booking['contact_name']) ?><br><?= e($booking['contact_phone']) ?><br><?= e($booking['contact_email']) ?></p>
        <h2>Hành khách</h2>
        <p><?= e($booking['adult_count']) ?> người lớn · <?= e($booking['child_count']) ?> trẻ em</p>
        <ul><?php foreach ($booking['passengers'] as $passenger): ?><li><?= e($passenger) ?></li><?php endforeach; ?></ul>
    </article>
</section>
<?php if ($booking['cancellations']): ?>
    <h2>Yêu cầu hủy</h2>
    <?php foreach ($booking['cancellations'] as $request): ?>
        <article>
            <strong><?= e(status_label($request['status'])) ?></strong>
            <p><?= nl2br(e($request['reason'])) ?></p>
            <?php if ($request['reject_reason']): ?><p><?= nl2br(e($request['reject_reason'])) ?></p><?php endif; ?>
        </article>
    <?php endforeach; ?>
<?php endif; ?>
<?php if ($booking['cancellable'] && !array_intersect(['pending', 'approved'], array_column($booking['cancellations'], 'status'))): ?>
    <form class="panel fields" method="post" action="<?= e(base_url('/bookings/' . $booking['id'] . '/cancel')) ?>">
        <?= csrf_field() ?>
        <h2>Gửi yêu cầu hủy</h2>
        <label>Lý do hủy <textarea name="reason" required maxlength="1000" rows="3"></textarea></label>
        <button>Gửi yêu cầu hủy</button>
    </form>
<?php endif; ?>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
