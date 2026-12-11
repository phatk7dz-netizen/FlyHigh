<?php
$title = 'Thanh toán đơn tour';
$clientLayout = true;
require __DIR__ . '/../layouts/header.php';
$paymentIsDeposit = $payment['payment_type'] === 'deposit';
$afterPayment = max(0, (float) $booking['total_amount'] - (float) $receivedAmount - (float) $payment['amount']);
?>
<section class="client-container client-section" id="payment-status" data-status-url="<?= e(base_url('/payments/' . $booking['id'] . '/status')) ?>" data-payment-type="<?= e($payment['payment_type']) ?>" data-balance-url="<?= e(base_url('/payments/' . $booking['id'] . '?type=balance')) ?>" <?= !empty($mockMode) ? 'data-mock-mode="true" data-success-url="' . e(base_url('/bookings/' . $booking['id'])) . '"' : '' ?>>
    <a class="pay-back" href="<?= e(base_url('/bookings/' . $booking['id'])) ?>">← Chi tiết đơn</a>
    <header class="pay-heading">
        <div><h1>Hoàn tất thanh toán</h1><p><?= !empty($mockMode) ? 'Quét mã QR để mở trang mô phỏng giao dịch và chọn kết quả kiểm thử.' : 'Quét mã QR bằng ứng dụng ngân hàng. FlyHigh sẽ cập nhật trạng thái sau khi đối soát.' ?></p></div>
        <span class="pay-pill" data-payment-pill>Đang chờ thanh toán</span>
    </header>
    <?php if (!empty($mockMode)): ?>
        <div class="client-alert client-alert-info" role="note"><strong>Đây là giao dịch thử nghiệm, không phát sinh tiền thật.</strong> Không cần tài khoản ngân hàng và không có khoản tiền nào được chuyển.</div>
        <nav class="mock-payment-options" aria-label="Chọn khoản thanh toán">
            <a class="<?= $payment['payment_type']==='deposit'?'is-active':'' ?>" href="<?= e(base_url('/payments/'.$booking['id'].'?type=deposit')) ?>">Đặt cọc 25%</a>
            <a class="<?= $payment['payment_type']==='balance'?'is-active':'' ?>" href="<?= e(base_url('/payments/'.$booking['id'].'?type=balance')) ?>">Thanh toán 75% còn lại</a>
            <a class="<?= $payment['payment_type']==='full'?'is-active':'' ?>" href="<?= e(base_url('/payments/'.$booking['id'].'?type=full')) ?>">Thanh toán toàn bộ</a>
        </nav>
    <?php endif; ?>
    <div class="pay-grid">
        <article class="pay-summary">
            <h2>Thông tin đơn tour</h2><p><?= e($booking['tour_name']) ?></p>
            <dl>
                <div><dt>Mã đơn</dt><dd><?= e($booking['booking_code']) ?></dd></div>
                <div><dt>Ngày khởi hành</dt><dd><?= e(format_date($booking['departure_date'])) ?></dd></div>
                <div><dt>Tổng giá trị</dt><dd><?= e(money($booking['total_amount'])) ?></dd></div>
                <div><dt>Khoản đặt cọc</dt><dd><?= e(money($booking['deposit_amount'])) ?></dd></div>
                <div class="pay-current"><dt><?= e(payment_type_label($payment['payment_type'])) ?></dt><dd><?= e(money($payment['amount'])) ?></dd></div>
                <div><dt>Còn lại sau khoản này</dt><dd><?= e(money($afterPayment)) ?></dd></div>
                <?php if (!empty($mockMode)): ?><div><dt>Mã giao dịch</dt><dd><?= e($payment['transaction_code']) ?></dd></div><?php endif; ?>
            </dl>
            <p><?= !empty($mockMode) ? 'Giao dịch hết hạn lúc: ' : 'Mã chuyển khoản hết hạn: ' ?><?= e($payment['due_at']) ?></p>
        </article>
        <article class="pay-qr">
            <h2><?= !empty($mockMode) ? 'Mã QR thử nghiệm' : 'Quét mã QR ngân hàng' ?></h2>
            <?php if (!empty($mockMode)): ?>
                <div class="mock-qr" data-qr-value="<?= e($mockUrl) ?>" role="img" aria-label="Mã QR giao dịch thử nghiệm"></div>
                <p>Quét mã sẽ mở trang giả lập riêng cho giao dịch này.</p>
            <?php else: ?>
                <img src="<?= e($qrUrl) ?>" alt="QR VietQR cho đơn <?= e($booking['booking_code']) ?>">
                <p>Tài khoản nhận tiền · <?= e($bankAccount) ?></p>
            <?php endif; ?>
            <div class="pay-copy-row"><span>Số tiền</span><strong><?= e(number_format((float) $payment['amount'], 0, ',', '.')) ?> ₫</strong><button class="client-btn client-btn-outline" type="button" data-copy="<?= e((string) (int) $payment['amount']) ?>">Sao chép</button></div>
            <div class="pay-copy-row"><span><?= !empty($mockMode) ? 'Mã giao dịch' : 'Nội dung chuyển khoản' ?></span><strong><?= e($payment['transfer_content']) ?></strong><button class="client-btn client-btn-outline" type="button" data-copy="<?= e($payment['transfer_content']) ?>">Sao chép</button></div>
            <?php if (!empty($mockMode)): ?><a class="client-btn client-btn-outline" href="<?= e($mockUrl) ?>">Mở trang thanh toán giả lập</a><?php else: ?><p>Chuyển đúng số tiền và giữ nguyên nội dung để nhân viên đối soát.</p><?php endif; ?>
            <p class="pay-result" data-payment-result role="status">Đang chờ xác nhận giao dịch…</p>
            <?php if ($paymentIsDeposit): ?><a class="client-btn client-btn-outline" data-balance-link hidden href="<?= e(base_url('/payments/' . $booking['id'] . '?type=balance')) ?>">Thanh toán số dư</a><?php endif; ?>
        </article>
    </div>
</section>
<?php if (!empty($mockMode)): ?><script src="<?= e(asset_url('js/qrcode-generator.min.js')) ?>" defer></script><?php endif; ?>
<script src="<?= e(asset_url('js/payments.js')) ?>" defer></script>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
