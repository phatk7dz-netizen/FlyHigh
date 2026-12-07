<?php $pageTitle = 'Đặt tour thành công'; require __DIR__ . '/../layouts/header.php'; ?>
<section class="section container booking-success-page">
    <div class="booking-success-card">
        <div class="success-icon" aria-hidden="true">✓</div>
        <p class="eyebrow">ĐẶT TOUR THÀNH CÔNG</p>
        <h1>Đơn của bạn đang được tiếp nhận</h1>
        <p class="success-lead">Cảm ơn bạn đã lựa chọn FlyHigh. Chúng tôi đã ghi nhận yêu cầu đặt tour và nhân viên sẽ kiểm tra, xác nhận lại với bạn.</p>
        <div class="success-booking-code"><span>Mã đơn đặt tour</span><strong><?= e($booking['booking_code']) ?></strong></div>
        <div class="success-status"><span class="status-dot"></span><strong>Đang chờ xử lý</strong><span>·</span><span>Chưa thanh toán</span></div>
        <dl class="success-summary"><div><dt>Hành trình</dt><dd><?= e($booking['tour_name']) ?></dd></div><div><dt>Ngày khởi hành</dt><dd><?= e(format_date($booking['departure_date'])) ?></dd></div><div><dt>Tổng giá trị</dt><dd><?= e(money($booking['total_amount'])) ?></dd></div><div><dt>Đặt cọc 25%</dt><dd><?= e(money($booking['deposit_amount'])) ?></dd></div></dl>
        <div class="success-actions"><a class="btn primary" href="<?= e(base_url('/bookings/' . $booking['id'])) ?>">Xem chi tiết đơn</a><a class="btn outline" href="<?= e(base_url('/bookings/' . $booking['id'] . '/payment')) ?>">Gửi thông tin thanh toán</a><a class="text-link" href="<?= e(base_url('/tours')) ?>">Khám phá thêm tour</a></div>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
