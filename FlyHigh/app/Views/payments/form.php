<?php require __DIR__ . '/../layouts/header.php'; ?>
<section class="section container account-panel payment-page">
    <?php if ($message = flash('success')): ?><p class="form-success" role="status"><?= $escape($message) ?></p><?php endif; ?>
    <?php if ($message = flash('error')): ?><p class="form-alert" role="alert"><?= $escape($message) ?></p><?php endif; ?>
    <p class="eyebrow">HOÀN TẤT ĐẶT TOUR</p>
    <h1><?= $canDeposit && !$showQr ? 'Xác nhận thanh toán đặt cọc' : 'Thanh toán đơn tour' ?></h1>
    <p>Đơn <strong><?= $escape($booking['booking_code']) ?></strong> · <?= $escape($booking['tour_name']) ?></p>
    <div class="payment-summary">
        <p>Tổng đơn: <strong><?= $money($booking['total_amount']) ?></strong></p>
        <p>Đặt cọc 25%: <strong><?= $money($booking['deposit_amount']) ?></strong></p>
        <p>Còn lại 75%: <strong><?= $money($booking['remaining_amount']) ?></strong></p>
        <?php if ($booking['deposit_deadline']): ?><p>Hạn thanh toán cọc: <strong><?= $escape($booking['deposit_deadline']) ?></strong></p><?php endif; ?>
    </div>

    <?php if ($canDeposit && !$showQr): ?>
        <div class="payment-method-panel">
            <h2>Phương thức đặt cọc: QR ngân hàng</h2>
            <p>Khoản đặt cọc cần thanh toán: <strong><?= $money($booking['deposit_amount']) ?></strong>. Nhấn nút bên dưới để hiển thị mã QR và thông tin chuyển khoản.</p>
            <form method="get" action="<?= $url('/bookings/' . $booking['id'] . '/payment') ?>">
                <input type="hidden" name="show_qr" value="1">
                <button class="btn primary" type="submit">Xác nhận thanh toán đặt cọc</button>
            </form>
        </div>
    <?php elseif ($canDeposit && $showQr): ?>
        <div class="payment-method-panel">
            <h2>Quét QR để thanh toán đặt cọc</h2>
            <p>Số tiền: <strong><?= $money($booking['deposit_amount']) ?></strong><br>Nội dung chuyển khoản: <strong><?= $escape($booking['booking_code']) ?></strong></p>
            <?php if (getenv('FLYHIGH_BANK_BIN') && getenv('FLYHIGH_BANK_ACCOUNT')):
                $qrBase = 'https://img.vietqr.io/image/' . rawurlencode(getenv('FLYHIGH_BANK_BIN')) . '-' . rawurlencode(getenv('FLYHIGH_BANK_ACCOUNT')) . '-compact2.png';
                $qrUrl = $qrBase . '?' . http_build_query(['amount' => (int)round((float)$booking['deposit_amount']), 'addInfo' => $booking['booking_code'], 'accountName' => getenv('FLYHIGH_BANK_OWNER') ?: '']); ?>
                <img src="<?= $escape($qrUrl) ?>" alt="Mã QR thanh toán đặt cọc <?= $money($booking['deposit_amount']) ?>" class="payment-qr">
                <p>Ngân hàng: <?= $escape(getenv('FLYHIGH_BANK_NAME') ?: getenv('FLYHIGH_BANK_BIN')) ?><br>Số tài khoản: <?= $escape(getenv('FLYHIGH_BANK_ACCOUNT')) ?><br>Chủ tài khoản: <?= $escape(getenv('FLYHIGH_BANK_OWNER') ?: '') ?></p>
            <?php elseif (getenv('FLYHIGH_BANK_QR_URL')): ?>
                <img src="<?= $escape(getenv('FLYHIGH_BANK_QR_URL')) ?>" alt="Mã QR thanh toán" class="payment-qr">
                <p>Ngân hàng: <?= $escape(getenv('FLYHIGH_BANK_NAME') ?: '') ?> · Số tài khoản: <?= $escape(getenv('FLYHIGH_BANK_ACCOUNT') ?: '') ?><br>Chủ tài khoản: <?= $escape(getenv('FLYHIGH_BANK_OWNER') ?: '') ?></p>
                <p class="form-help">Nếu QR không điền sẵn số tiền, nhập đúng số tiền đặt cọc và mã đơn ở trên.</p>
            <?php else: ?>
                <p class="form-alert">Chưa cấu hình QR ngân hàng. Admin cần điền FLYHIGH_BANK_BIN và tài khoản nhận tiền trong FlyHigh/.env.</p>
            <?php endif; ?>
            <form method="post" action="<?= $url('/bookings/' . $booking['id'] . '/payment') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="payment_type" value="deposit">
                <input type="hidden" name="method" value="bank_transfer">
                <input type="hidden" name="transfer_content" value="<?= $escape($booking['booking_code']) ?>">
                <button class="btn primary" type="submit">Tôi đã chuyển khoản đặt cọc</button>
            </form>
        </div>
    <?php elseif ($canBalance): ?>
        <form method="post" action="<?= $url('/bookings/' . $booking['id'] . '/payment') ?>" data-payment-form>
            <?= csrf_field() ?>
            <input type="hidden" name="payment_type" value="balance">
            <p>Phương thức thanh toán phần còn lại:</p>
            <fieldset class="payment-methods">
                <legend>Chọn phương thức</legend>
                <label><input type="radio" name="method" value="bank_transfer" checked> Chuyển khoản ngân hàng / QR</label>
                <label><input type="radio" name="method" value="cash"> Tiền mặt tại văn phòng</label>
            </fieldset>
            <div data-payment-panel="bank_transfer" class="payment-method-panel">
                <?php if (getenv('FLYHIGH_BANK_BIN') && getenv('FLYHIGH_BANK_ACCOUNT')):
                    $qrBase = 'https://img.vietqr.io/image/' . rawurlencode(getenv('FLYHIGH_BANK_BIN')) . '-' . rawurlencode(getenv('FLYHIGH_BANK_ACCOUNT')) . '-compact2.png';
                    $qrUrl = $qrBase . '?' . http_build_query(['amount' => (int)round((float)$booking['remaining_amount']), 'addInfo' => $booking['booking_code'], 'accountName' => getenv('FLYHIGH_BANK_OWNER') ?: '']); ?>
                    <img src="<?= $escape($qrUrl) ?>" alt="Mã QR thanh toán phần còn lại" class="payment-qr">
                <?php elseif (getenv('FLYHIGH_BANK_QR_URL')): ?><img src="<?= $escape(getenv('FLYHIGH_BANK_QR_URL')) ?>" alt="Mã QR thanh toán" class="payment-qr">
                <?php else: ?><p class="form-alert">Chưa cấu hình QR ngân hàng.</p><?php endif; ?>
                <label>Nội dung chuyển khoản<input name="transfer_content" value="<?= $escape($booking['booking_code']) ?>" required></label>
            </div>
            <div data-payment-panel="cash" class="payment-method-panel" hidden>
                <p>Địa chỉ: <?= $escape(COMPANY_SETTINGS['office_address'] ?? 'Liên hệ FlyHigh để xác nhận') ?><br>Giờ làm việc: <?= $escape(COMPANY_SETTINGS['office_hours'] ?? '') ?><br>Điện thoại: <?= $escape(COMPANY_SETTINGS['company_phone'] ?? '') ?></p>
            </div>
            <label>Ghi chú<textarea name="note" rows="3" maxlength="1000"></textarea></label>
            <button class="btn primary" type="submit">Gửi yêu cầu thanh toán</button>
        </form>
    <?php else: ?>
        <p class="form-alert">Đơn hiện không có khoản thanh toán nào đang mở. Bạn có thể xem trạng thái đơn hoặc liên hệ FlyHigh.</p>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
