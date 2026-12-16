<?php
$title = 'Thanh toán thử nghiệm';
$clientLayout = true;
require __DIR__ . '/../layouts/header.php';
$status = strtolower((string) $payment['transaction_status']);
$awaitingReview = $status === 'pending' && (float) ($payment['received_amount'] ?? 0) > 0;
$terminal = $awaitingReview || in_array($status, ['verified','success','failed','expired','rejected'], true);
$statusLabels = [
    'verified' => 'Đã xác nhận',
    'success' => 'Đã xác nhận',
    'failed' => 'Thất bại',
    'expired' => 'Đã hết hạn',
];
$statusText = $awaitingReview ? 'Chờ nhân viên xác nhận' : ($statusLabels[$status] ?? 'Đang chờ kết quả');
?>
<section class="client-container client-section mock-payment-page">
    <a class="client-back" href="<?= e(base_url('/bookings/' . (int)$payment['booking_id'])) ?>">← Quay về đơn hàng</a>
    <article class="client-card mock-payment-card">
        <p class="client-eyebrow">FlyHigh · Cổng mô phỏng</p>
        <h1>Thanh toán giả lập</h1>
        <div class="client-alert client-alert-info" role="note"><strong>Đây là giao dịch thử nghiệm, không phát sinh tiền thật.</strong> Không có ngân hàng hoặc khoản tiền thật nào tham gia.</div>
        <dl class="mock-payment-details">
            <div><dt>Mã đơn hàng</dt><dd><?= e($payment['booking_code']) ?></dd></div>
            <div><dt>Mã giao dịch</dt><dd><?= e($payment['transaction_code']) ?></dd></div>
            <div><dt>Khoản thanh toán</dt><dd><?= e(payment_type_label($payment['payment_type'])) ?></dd></div>
            <div><dt>Số tiền</dt><dd><?= e(money($payment['amount'])) ?></dd></div>
            <div><dt>Thời gian hết hạn</dt><dd><?= e($payment['due_at']) ?></dd></div>
            <div><dt>Trạng thái</dt><dd data-mock-status><?= e($statusText) ?></dd></div>
        </dl>
        <?php if ($message = flash('error')): ?><p class="alert alert-error" role="alert"><?= e($message) ?></p><?php endif; ?>
        <?php if ($message = flash('success')): ?><p class="alert alert-success" role="status"><?= e($message) ?></p><?php endif; ?>
        <?php if (!$terminal): ?>
            <p>Chọn một kết quả để kiểm thử cách website cập nhật giao dịch.</p>
            <div class="mock-result-actions">
                <?php foreach (['success'=>'Giả lập thành công','failed'=>'Giả lập thất bại','expired'=>'Giả lập hết hạn'] as $result=>$label): ?>
                    <form method="post" action="<?= e(base_url('/payments/mock/'.(int)$payment['payment_id'].'/'.rawurlencode($reference).'/result')) ?>">
                        <?= csrf_field() ?><input type="hidden" name="result" value="<?= e($result) ?>"><button class="client-btn <?= $result==='success'?'':'client-btn-outline' ?>" type="submit"><?= e($label) ?></button>
                    </form>
                <?php endforeach; ?>
            </div>
        <?php elseif ($awaitingReview): ?>
            <div class="client-alert client-alert-info" role="status">Chứng từ giả lập đã được gửi. Đơn tour vẫn đang chờ xác nhận; nhân viên cần kiểm tra và chấp nhận khoản thanh toán trước khi đơn đặt tour thành công.</div>
            <p>Số tiền khách báo đã thanh toán: <strong><?= e(money($payment['received_amount'])) ?></strong></p>
            <a class="client-btn" href="<?= e(base_url('/bookings/'.(int)$payment['booking_id'])) ?>">Theo dõi đơn đặt tour</a>
        <?php elseif (in_array($status,['verified','success'],true)): ?>
            <p class="alert alert-success" role="status">Nhân viên đã xác nhận giao dịch. Đang chuyển về chi tiết đơn hàng…</p>
            <a class="client-btn" href="<?= e(base_url('/bookings/'.(int)$payment['booking_id'])) ?>">Xem chi tiết đơn hàng</a>
        <?php else: ?>
            <p class="alert alert-error" role="status">Giao dịch <?= $status==='expired'?'đã hết hạn':'thất bại' ?>. Trạng thái đơn hàng và số tiền đã thanh toán không thay đổi.</p>
            <a class="client-btn" href="<?= e(base_url('/payments/'.(int)$payment['booking_id'])) ?>">Tạo giao dịch thử nghiệm mới</a>
        <?php endif; ?>
    </article>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
