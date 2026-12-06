<?php
$title = 'Thanh toán đơn tour';
$booking = $booking;
$payment = $payment;
require __DIR__ . '/../layouts/header.php';
?>
<section class="pay-wrap" id="payment-status" data-status-url="<?= e(base_url('/payments/' . $booking['id'] . '/status')) ?>">
    <a class="pay-back" href="<?= e(base_url('/bookings/' . $booking['id'])) ?>">← Chi tiết đơn</a>
    <header class="pay-heading"><div><span>FLYHIGH · THANH TOÁN AN TOÀN</span><h1>Hoàn tất thanh toán</h1><p>Quét QR bằng ứng dụng ngân hàng. Hệ thống sẽ tự cập nhật khi SePay xác nhận giao dịch.</p></div><span class="pay-pill" data-payment-pill>Đang chờ thanh toán</span></header>
    <div class="pay-grid">
        <article class="pay-summary"><h2>Thông tin đơn tour</h2><p class="pay-tour"><?= e($booking['tour_name']) ?></p>
            <dl><div><dt>Mã đơn</dt><dd><?= e($booking['booking_code']) ?></dd></div><div><dt>Ngày khởi hành</dt><dd><?= e(format_date($booking['departure_date'])) ?></dd></div><div><dt>Tổng giá trị</dt><dd><?= e(money($booking['total_amount'])) ?></dd></div><div><dt>Đặt cọc 25%</dt><dd><?= e(money(ceil((float)$booking['total_amount'] * .25))) ?></dd></div><div class="pay-current"><dt><?= $payment['payment_type'] === 'deposit' ? 'Thanh toán đặt cọc' : 'Thanh toán số dư' ?></dt><dd><?= e(money($payment['amount'])) ?></dd></div><div><dt>Còn lại sau khoản này</dt><dd><?= e(money(max(0,(float)$booking['remaining_amount']-(float)$payment['amount']))) ?></dd></div></dl>
            <p class="pay-expiry">Mã chuyển khoản hết hạn: <?= e($payment['due_at']) ?></p>
        </article>
        <article class="pay-qr"><h2>Quét mã QR ngân hàng</h2><img src="<?= e($qrUrl) ?>" alt="QR VietQR động cho đơn <?= e($booking['booking_code']) ?>"><p class="pay-bank">MB Bank · <?= e($bankAccount) ?></p><div class="pay-copy-row"><span>Số tiền</span><strong><?= e(number_format((float)$payment['amount'],0,',','.')) ?> ₫</strong><button type="button" data-copy="<?= e((string)(int)$payment['amount']) ?>">Sao chép</button></div><div class="pay-copy-row"><span>Nội dung chuyển khoản</span><strong><?= e($payment['transfer_content']) ?></strong><button type="button" data-copy="<?= e($payment['transfer_content']) ?>">Sao chép</button></div><p class="pay-hint">Chuyển đúng số tiền và giữ nguyên nội dung để đối soát tự động.</p><p class="pay-result" data-payment-result role="status">Đang chờ SePay xác nhận giao dịch…</p></article>
    </div>
</section>
<script src="<?= e(asset_url('js/payments.js')) ?>" defer></script>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
