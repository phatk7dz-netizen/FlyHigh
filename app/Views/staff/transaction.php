<?php $title = 'Giao dịch #' . (int) $record['transaction_id']; $staffLayout = true; require __DIR__ . '/../layouts/header.php'; ?>
<section class="staff-shell"><?php require __DIR__ . '/_sidebar.php'; ?><div class="staff-content">
    <p class="staff-breadcrumb"><a href="<?= e(base_url('/staff/transactions')) ?>">Giao dịch</a><span>/</span>#<?= (int) $record['transaction_id'] ?></p>
    <?php if ($message = flash('success')): ?><p class="alert alert-success" role="status"><?= e($message) ?></p><?php endif; ?><?php if ($message = flash('error')): ?><p class="alert alert-error" role="alert"><?= e($message) ?></p><?php endif; ?>
    <div class="staff-topbar"><div><p class="staff-eyebrow">Đối soát thanh toán</p><h1>Giao dịch #<?= (int) $record['transaction_id'] ?></h1><p>Booking <a href="<?= e(base_url('/staff/bookings/' . (int) $record['booking_id'])) ?>"><?= e($record['booking_code']) ?></a> · <?= e($record['customer_name']) ?></p></div><span class="staff-status status-<?= e(staff_status_class($record['transaction_status'])) ?>"><?= e(staff_status_label($record['transaction_status'])) ?></span></div>
    <div class="staff-detail-grid">
        <section class="staff-panel staff-detail-panel"><div class="staff-panel-heading"><div><p class="staff-eyebrow">Thông tin giao dịch</p><h2>Khoản thanh toán</h2></div></div><dl class="staff-definition-list">
            <div><dt>Mã giao dịch nội bộ</dt><dd>#<?= (int) $record['transaction_id'] ?></dd></div><div><dt>Mã tham chiếu</dt><dd><?= e($record['transaction_reference'] ?: 'Chưa có') ?></dd></div>
            <div><dt>Mã booking</dt><dd><?= e($record['booking_code']) ?></dd></div><div><dt>Tour</dt><dd><?= e($record['tour_name'] ?? '—') ?></dd></div>
            <div><dt>Loại khoản</dt><dd><?= e($record['payment_type']) ?></dd></div><div><dt>Phương thức</dt><dd><?= e($record['method'] ?: 'Chưa ghi nhận') ?></dd></div>
            <div><dt>Số tiền khoản</dt><dd><?= e(staff_money($record['expected_amount'])) ?></dd></div><div><dt>Đã nhận và xác minh</dt><dd><?= $record['received_amount'] === null ? 'Chưa ghi nhận' : e(staff_money($record['received_amount'])) ?></dd></div>
            <div><dt>Booking payment status</dt><dd><?= e(staff_payment_status_label($record['booking_payment_status'])) ?></dd></div><div><dt>Ngày gửi</dt><dd><?= e(staff_datetime($record['submitted_at'])) ?></dd></div>
            <div><dt>Ngày đối soát</dt><dd><?= e(staff_datetime($record['received_at'] ?: $record['updated_at'])) ?></dd></div><div><dt>Đã xử lý bởi</dt><dd><?= e($record['verified_by_name'] ?: '—') ?></dd></div>
            <div class="staff-definition-wide"><dt>Nội dung chuyển khoản</dt><dd><?= nl2br(e($record['transfer_content'] ?: '—')) ?></dd></div>
            <div class="staff-definition-wide"><dt>Chứng từ</dt><dd><?= e($record['proof_image'] ?: 'Chưa gửi chứng từ') ?></dd></div>
            <?php if ($record['bank_reported_amount'] !== null): ?><div class="staff-definition-wide"><dt><?= $record['method'] === 'mock' ? 'Khách báo đã thanh toán (giả lập, chờ duyệt)' : 'Bank webhook reported (awaiting staff review)' ?></dt><dd><?= e(staff_money($record['bank_reported_amount'])) ?></dd></div><?php endif; ?>
            <?php if ($record['verify_note']): ?><div class="staff-definition-wide"><dt>Ghi chú đối soát</dt><dd><?= nl2br(e($record['verify_note'])) ?></dd></div><?php endif; ?>
        </dl></section>
        <section class="staff-panel staff-detail-panel"><div class="staff-panel-heading"><div><p class="staff-eyebrow">Đối chiếu</p><h2>Xác nhận thanh toán</h2></div></div>
            <?php if (strtolower((string) $record['transaction_status']) === 'pending' && !in_array(strtolower((string) $record['booking_status']), ['cancelled', 'canceled', 'rejected', 'completed'], true)): ?>
                <p class="staff-warning"><?= $record['method'] === 'mock' ? 'Đây là chứng từ thanh toán giả lập để kiểm thử, không có tiền thật. Chỉ chấp nhận để hoàn tất kịch bản kiểm thử.' : 'Chỉ xác nhận sau khi đối chiếu khoản tiền thực vào tài khoản và mã tham chiếu với chứng từ. Không xác nhận theo nội dung khách tự nhập.' ?></p>
                <form class="staff-action-form" method="post" action="<?= e(base_url('/staff/transactions/' . (int) $record['transaction_id'] . '/confirm')) ?>">
                    <?= csrf_field() ?><label>Số tiền thực nhận<input name="received_amount" type="number" min="0.01" max="9999999999.99" step="0.01" value="<?= $record['bank_reported_amount'] !== null ? e(number_format((float)$record['bank_reported_amount'], 2, '.', '')) : '' ?>" data-required aria-required="true"></label>
                    <label>Mã giao dịch ngân hàng / chứng từ<input name="transaction_reference" maxlength="150" value="<?= e($record['transaction_reference'] ?: ($record['method'] === 'mock' ? $record['transfer_content'] : '')) ?>" data-required aria-required="true"></label>
                    <label>Căn cứ đối soát<textarea name="note" rows="3" maxlength="5000" placeholder="Ghi rõ thông tin chứng từ/nguồn đã đối chiếu" data-required aria-required="true"></textarea></label>
                    <button class="staff-primary-button" type="submit"><?= $record['method'] === 'mock' ? 'Chấp nhận giao dịch giả lập' : 'Xác nhận số tiền đã nhận' ?></button>
                </form>
            <?php else: ?><p class="staff-muted">Giao dịch không còn ở trạng thái chờ hoặc booking đã đóng. Không thể xác nhận thêm.</p><?php endif; ?>
            <?php if (strtolower((string) $record['transaction_status']) === 'pending'): ?>
                <details class="staff-danger-details"><summary>Ghi nhận không có tiền</summary><p>Chỉ dùng sau khi đã kiểm tra tài khoản nhận tiền. Thao tác này đặt số tiền giao dịch về 0 và không đánh dấu thanh toán.</p>
                    <form class="staff-action-form" method="post" action="<?= e(base_url('/staff/transactions/' . (int) $record['transaction_id'] . '/no-funds')) ?>">
                        <?= csrf_field() ?><label>Lý do / kết quả đối soát<textarea name="reason" rows="3" maxlength="5000" data-required aria-required="true"></textarea></label><button class="staff-danger-button" type="submit">Ghi nhận không nhận được tiền</button>
                    </form>
                </details>
            <?php endif; ?>
        </section>
    </div>
</div></section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
