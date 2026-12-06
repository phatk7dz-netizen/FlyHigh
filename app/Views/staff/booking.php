<?php
$title = 'Chi tiết đơn ' . ($booking['booking_code'] ?? '');
$activePage = 'bookings';
$staffLayout = true;
$paymentGroups = [];
foreach ($payments as $payment) {
    $paymentId = (int) $payment['payment_id'];
    if (!isset($paymentGroups[$paymentId])) {
        $paymentGroups[$paymentId] = ['payment' => $payment, 'transactions' => []];
    }
    if (!empty($payment['transaction_id'])) $paymentGroups[$paymentId]['transactions'][] = $payment;
}
require __DIR__ . '/../layouts/header.php';
?>
<section class="staff-shell">
    <?php require __DIR__ . '/_sidebar.php'; ?>
    <div class="staff-content">
        <p class="staff-breadcrumb"><a href="<?= e(base_url('/staff/bookings')) ?>">Quản lý đơn</a><span>/</span><?= e($booking['booking_code']) ?></p>
        <?php if ($message = flash('success')): ?><p class="alert alert-success" role="status"><?= e($message) ?></p><?php endif; ?>
        <?php if ($message = flash('error')): ?><p class="alert alert-error" role="alert"><?= e($message) ?></p><?php endif; ?>
        <div class="staff-topbar staff-booking-heading">
            <div><p class="staff-eyebrow">Chi tiết đơn đặt tour</p><h1><?= e($booking['booking_code']) ?></h1><p>Ngày tạo <?= e(staff_datetime($booking['created_at'])) ?></p></div>
            <?php if (in_array(strtolower((string) $booking['status']), ['pending', 'pending_confirmation'], true)): ?>
                <div class="staff-booking-actions"><form method="post" action="<?= e(base_url('/staff/bookings/' . (int) $booking['id'] . '/confirm')) ?>">
                    <?= csrf_field() ?><button class="staff-primary-button" type="submit">Xác nhận đơn</button>
                </form>
                <details class="staff-danger-details"><summary>Từ chối đơn</summary><form class="staff-action-form" method="post" action="<?= e(base_url('/staff/bookings/' . (int) $booking['id'] . '/reject')) ?>">
                    <?= csrf_field() ?><label>Lý do từ chối<textarea name="reason" rows="3" maxlength="5000" required></textarea></label><button class="staff-danger-button" type="submit">Từ chối đơn</button>
                </form></details></div>
            <?php endif; ?>
        </div>

        <div class="staff-detail-grid">
            <section class="staff-panel staff-detail-panel">
                <div class="staff-panel-heading"><div><p class="staff-eyebrow">Đặt tour</p><h2>Thông tin đơn hàng</h2></div></div>
                <dl class="staff-definition-list">
                    <div><dt>Mã đơn hàng</dt><dd><?= e($booking['booking_code']) ?></dd></div>
                    <div><dt>Trạng thái đơn</dt><dd><span class="staff-status status-<?= e(staff_status_class($booking['status'])) ?>"><?= e(staff_booking_status_label($booking['status'])) ?></span></dd></div>
                    <div><dt>Trạng thái thanh toán</dt><dd><span class="staff-status status-<?= e(staff_status_class($booking['payment_status'])) ?>"><?= e(staff_payment_status_label($booking['payment_status'])) ?></span></dd></div>
                    <div><dt>Tổng tiền</dt><dd class="staff-total-amount"><?= e(staff_money($booking['total_amount'])) ?></dd></div>
                    <div><dt>Người lớn</dt><dd><?= number_format((int) $booking['adult_count']) ?></dd></div>
                    <div><dt>Trẻ em</dt><dd><?= number_format((int) $booking['child_count']) ?></dd></div>
                    <div><dt>Tiền đặt cọc</dt><dd><?= e(staff_money($booking['deposit_amount'])) ?></dd></div>
                    <div><dt>Còn phải thanh toán</dt><dd><?= e(staff_money($booking['remaining_amount'])) ?></dd></div>
                    <div><dt>Hạn đặt cọc</dt><dd><?= e(staff_datetime($booking['deposit_deadline'])) ?></dd></div>
                    <div><dt>Hạn thanh toán còn lại</dt><dd><?= e(staff_datetime($booking['balance_deadline'])) ?></dd></div>
                    <div><dt>Thời điểm booking hết hạn</dt><dd><?= e(staff_datetime($booking['expired_at'])) ?></dd></div>
                </dl>
            </section>

            <section class="staff-panel staff-detail-panel">
                <div class="staff-panel-heading"><div><p class="staff-eyebrow">Liên hệ</p><h2>Thông tin khách hàng</h2></div></div>
                <dl class="staff-definition-list">
                    <div><dt>Họ và tên</dt><dd><?= e($booking['customer_name']) ?></dd></div>
                    <div><dt>Số điện thoại</dt><dd><?= e($booking['contact_phone'] ?: $booking['account_phone'] ?: '—') ?></dd></div>
                    <div><dt>Email liên hệ</dt><dd><?= e($booking['contact_email'] ?: $booking['account_email'] ?: '—') ?></dd></div>
                    <div><dt>Ngày đặt</dt><dd><?= e(staff_datetime($booking['created_at'])) ?></dd></div>
                </dl>
            </section>

            <section class="staff-panel staff-detail-panel">
                <div class="staff-panel-heading"><div><p class="staff-eyebrow">Lịch trình</p><h2>Thông tin tour</h2></div></div>
                <dl class="staff-definition-list">
                    <div><dt>Tên tour</dt><dd><?= e($booking['tour_name'] ?? 'Chưa có thông tin tour') ?></dd></div>
                    <div><dt>Ngày khởi hành</dt><dd><?= e(staff_datetime($booking['departure_date'], true)) ?></dd></div>
                    <div><dt>Ngày trở về</dt><dd><?= e(staff_datetime($booking['return_date'], true)) ?></dd></div>
                    <div><dt>Thời lượng</dt><dd><?= $booking['duration_days'] !== null ? number_format((int) $booking['duration_days']) . ' ngày' : '—' ?></dd></div>
                </dl>
            </section>

            <section class="staff-panel staff-detail-panel">
                <div class="staff-panel-heading"><div><p class="staff-eyebrow">Hành khách</p><h2>Danh sách hành khách</h2></div><span class="staff-count-pill"><?= number_format((int) $booking['adult_count'] + (int) $booking['child_count']) ?> người</span></div>
                <?php if ($passengers === []): ?>
                    <p class="staff-muted">Chưa có thông tin hành khách chi tiết cho đơn này.</p>
                <?php else: ?>
                    <div class="staff-table-wrap"><table class="staff-table"><thead><tr><th>Họ và tên</th><th>Ngày sinh</th><th>Giới tính</th></tr></thead><tbody>
                        <?php foreach ($passengers as $passenger): ?><tr><td><?= e($passenger['full_name']) ?></td><td><?= e(staff_datetime($passenger['birth_date'], true)) ?></td><td><?= e($passenger['gender'] ?: '—') ?></td></tr><?php endforeach; ?>
                    </tbody></table></div>
                <?php endif; ?>
            </section>

            <section class="staff-panel staff-detail-panel staff-detail-wide">
                <div class="staff-panel-heading"><div><p class="staff-eyebrow">Thanh toán</p><h2>Khoản thanh toán và giao dịch</h2></div></div>
                <?php if ($paymentGroups === []): ?>
                    <p class="staff-muted">Chưa có khoản thanh toán nào được ghi nhận.</p>
                <?php else: ?>
                    <div class="staff-payment-list">
                        <?php foreach ($paymentGroups as $group): $payment = $group['payment']; ?>
                            <article class="staff-payment-card">
                                <div class="staff-payment-heading"><div><strong><?= e(ucfirst(str_replace('_', ' ', (string) $payment['payment_type']))) ?></strong><small><?= e($payment['method'] ?: 'Chưa chọn phương thức') ?></small></div><div><strong><?= e(staff_money($payment['amount'])) ?></strong><span class="staff-status status-<?= e(staff_status_class($payment['payment_status'])) ?>"><?= e(staff_payment_status_label($payment['payment_status'])) ?></span></div></div>
                                <p class="staff-muted">Hạn thanh toán: <?= e(staff_datetime($payment['due_at'])) ?></p>
                                <?php if ($group['transactions'] === []): ?><p class="staff-muted">Chưa có giao dịch cho khoản thanh toán này.</p><?php else: ?>
                                    <div class="staff-transaction-list"><h3>Lịch sử giao dịch</h3>
                                        <?php foreach ($group['transactions'] as $transaction): ?>
                                            <div class="staff-transaction-row">
                                                <div><strong><?= e(staff_payment_status_label($transaction['transaction_status'])) ?></strong><small>Nộp lúc <?= e(staff_datetime($transaction['submitted_at'])) ?><?= $transaction['verified_by_name'] ? ' · Xử lý bởi ' . e($transaction['verified_by_name']) : '' ?></small></div>
                                                <div><?= $transaction['received_amount'] !== null ? e(staff_money($transaction['received_amount'])) : '—' ?><small><?= e(staff_datetime($transaction['received_at'] ?: $transaction['transaction_at'])) ?></small></div>
                                                <?php if ($transaction['transfer_content']): ?><p>Nội dung: <?= e($transaction['transfer_content']) ?></p><?php endif; ?>
                                                <?php if ($transaction['transaction_note']): ?><p>Ghi chú: <?= e($transaction['transaction_note']) ?></p><?php endif; ?>
                                                <?php if ($transaction['verify_note']): ?><p>Phản hồi: <?= e($transaction['verify_note']) ?></p><?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <section class="staff-panel staff-detail-panel staff-detail-wide">
                <div class="staff-panel-heading"><div><p class="staff-eyebrow">Theo dõi</p><h2>Lịch sử trạng thái đơn</h2></div></div>
                <?php if ($history === []): ?><p class="staff-muted">Chưa có lịch sử thay đổi trạng thái.</p><?php else: ?>
                    <ol class="staff-history-list">
                        <?php foreach ($history as $entry): ?><li><span class="staff-history-dot"></span><div><strong><?= e($entry['old_status'] ? staff_booking_status_label($entry['old_status']) . ' → ' : '') ?><?= e(staff_booking_status_label($entry['new_status'])) ?></strong><small><?= e(staff_datetime($entry['created_at'])) ?><?= $entry['changed_by_name'] ? ' · ' . e($entry['changed_by_name']) : '' ?></small><?php if ($entry['note']): ?><p><?= e($entry['note']) ?></p><?php endif; ?></div></li><?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </section>
        </div>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
