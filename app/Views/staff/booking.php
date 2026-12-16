<?php
$title = 'Chi tiết đơn ' . ($booking['booking_code'] ?? '');
$activePage = 'bookings';
$staffLayout = true;
$isPending = in_array($booking['status'], ['pending', 'pending_confirmation'], true);
$canRecordDeposit = $isPending && !$booking['deposit_overdue'] && $booking['payment_status'] !== 'paid'
    && (float) $booking['deposit_due'] > 0;
$canRecordOfficeBalance = $booking['office_payment'] && $booking['status'] === 'confirmed'
    && in_array($booking['payment_status'], ['partial', 'partially_paid'], true);
$confirmPath = base_url('/staff/bookings/' . (int) $booking['id'] . '/confirm');
$paymentGroups = [];
$mockDepositReceived = false;
foreach ($payments as $payment) {
    if ($payment['method'] === 'mock' && $payment['payment_type'] === 'deposit'
        && $payment['transaction_status'] === 'verified') $mockDepositReceived = true;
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
        <?php if ($mockDepositReceived && $booking['status'] === 'confirmed'): ?>
            <div class="alert alert-success" role="status" data-mock-deposit-success>
                <strong>Đặt tour thành công — đã nhận tiền đặt cọc <?= e(staff_money($booking['deposit_amount'])) ?>.</strong>
                <span>Giao dịch QR giả lập phục vụ kiểm thử; không phát sinh tiền thật.</span>
            </div>
        <?php endif; ?>
        <div class="staff-topbar staff-booking-heading">
            <div><p class="staff-eyebrow">Chi tiết đơn đặt tour</p><h1><?= e($booking['booking_code']) ?></h1><p>Ngày tạo <?= e(staff_datetime($booking['created_at'])) ?></p></div>
            <?php if ($isPending || $canRecordOfficeBalance): ?>
                <div class="staff-booking-actions">
                <?php if ($canRecordDeposit): ?>
                    <form class="staff-booking-confirm" method="post" action="<?= e($confirmPath) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="cash_deposit_amount" value="<?= e($booking['deposit_due']) ?>">
                        <label class="staff-cash-check">
                            <input type="checkbox" name="cash_deposit_received" value="1" data-required aria-required="true">
                            <span>Đã nhận tiền cọc bằng tiền mặt <strong><?= e(money($booking['deposit_due'])) ?></strong></span>
                        </label>
                        <button class="staff-primary-button" type="submit">Ghi nhận cọc và xác nhận đơn</button>
                    </form>
                <?php endif; ?>
                <form class="staff-booking-confirm" method="post" action="<?= e($confirmPath) ?>">
                    <?= csrf_field() ?>
                    <?php if ($booking['office_payment']): ?>
                        <label class="staff-cash-check">
                            <input type="checkbox" name="office_cash_received" value="1" data-required aria-required="true">
                            <span><?= $canRecordOfficeBalance ? 'Đã nhận đủ số dư bằng tiền mặt' : 'Đã nhận đủ tiền mặt tại văn phòng' ?>
                                <strong><?= e(money($booking['outstanding_amount'])) ?></strong></span>
                        </label>
                    <?php endif; ?>
                    <button class="staff-primary-button" type="submit">
                        <?= $canRecordOfficeBalance ? 'Ghi nhận số dư' : ($booking['office_payment'] ? 'Ghi nhận đủ tiền và xác nhận đơn' : 'Xác nhận sau đối soát QR') ?>
                    </button>
                </form>
                <?php if ($isPending): ?>
                <details class="staff-danger-details"><summary>Từ chối đơn</summary><form class="staff-action-form" method="post" action="<?= e(base_url('/staff/bookings/' . (int) $booking['id'] . '/reject')) ?>">
                    <?= csrf_field() ?><label>Lý do từ chối<textarea name="reason" rows="3" maxlength="5000" data-required aria-required="true"></textarea></label><button class="staff-danger-button" type="submit">Từ chối đơn</button>
                </form></details>
                <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="staff-detail-grid">
            <section class="staff-panel staff-detail-panel">
                <div class="staff-panel-heading"><div><p class="staff-eyebrow">Đặt tour</p><h2>Thông tin đơn hàng</h2></div></div>
                <dl class="staff-definition-list">
                    <div><dt>Mã đơn hàng</dt><dd><?= e($booking['booking_code']) ?></dd></div>
                    <div><dt>Trạng thái đơn</dt><dd><span class="staff-status status-<?= e(staff_status_class($booking['status'])) ?>"><?= e(staff_booking_status_label($booking['status'])) ?></span></dd></div>
                    <div><dt>Trạng thái thanh toán</dt><dd><span class="staff-status status-<?= e(staff_status_class($booking['payment_status'])) ?>"><?= e(staff_payment_status_label($booking['payment_status'])) ?></span></dd></div>
                    <?php if ($booking['office_payment']): ?><div><dt>Phương thức thanh toán</dt><dd><?= e(payment_method_label('cash')) ?></dd></div><?php endif; ?>
                    <div><dt>Tổng tiền</dt><dd class="staff-total-amount"><?= e(staff_money($booking['total_amount'])) ?></dd></div>
                    <div><dt>Người lớn</dt><dd><?= number_format((int) $booking['adult_count']) ?></dd></div>
                    <div><dt>Đơn giá người lớn lúc đặt</dt><dd><?= e(staff_money($booking['adult_price'])) ?></dd></div>
                    <div><dt>Trẻ em</dt><dd><?= number_format((int) $booking['child_count']) ?></dd></div>
                    <div><dt>Đơn giá trẻ em lúc đặt</dt><dd><?= e(staff_money($booking['child_price'])) ?></dd></div>
                    <div><dt>Tiền đặt cọc theo đơn</dt><dd><?= e(staff_money($booking['deposit_amount'])) ?></dd></div>
                    <div><dt>Còn phải thanh toán</dt><dd><?= e(money($booking['payment_status'] === 'paid' ? 0 : $booking['outstanding_amount'])) ?></dd></div>
                    <div><dt>Hạn đặt cọc</dt><dd><?= e(staff_datetime($booking['deposit_deadline'])) ?></dd></div>
                    <div><dt>Hạn thanh toán còn lại</dt><dd><?= e(staff_datetime($booking['balance_deadline'])) ?></dd></div>
                    <div><dt>Thời điểm đơn hết hạn</dt><dd><?= e(staff_datetime($booking['expired_at'])) ?></dd></div>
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
                <div class="staff-panel-heading"><div><p class="staff-eyebrow"><?= count($passengers) === 1 && (int) $booking['adult_count'] + (int) $booking['child_count'] > 1 ? 'Người đại diện' : 'Hành khách' ?></p><h2><?= count($passengers) === 1 && (int) $booking['adult_count'] + (int) $booking['child_count'] > 1 ? 'Người đại diện đặt tour' : 'Danh sách hành khách' ?></h2></div><span class="staff-count-pill"><?= number_format((int) $booking['adult_count'] + (int) $booking['child_count']) ?> người trong đoàn</span></div>
                <?php if ($passengers === []): ?>
                    <p class="staff-muted">Chưa có thông tin hành khách chi tiết cho đơn này.</p>
                <?php else: ?>
                    <div class="staff-table-wrap"><table class="staff-table"><thead><tr><th>Họ và tên</th><th>Ngày sinh</th><th>Giới tính</th></tr></thead><tbody>
                        <?php foreach ($passengers as $passenger): ?><tr><td><?= e($passenger['full_name']) ?></td><td><?= e(staff_datetime($passenger['birth_date'], true)) ?></td><td><?= e($passenger['gender'] ?: '—') ?></td></tr><?php endforeach; ?>
                    </tbody></table></div>
                <?php endif; ?>
            </section>

            <section class="staff-panel staff-detail-panel">
                <div class="staff-panel-heading"><div><p class="staff-eyebrow">Dịch vụ xe</p><h2>Thông tin xe đưa đón</h2></div></div>
                <?php if (empty($vehicles)): ?><p class="staff-muted">Đơn này không đăng ký xe đưa đón.</p><?php else: ?>
                    <div class="staff-table-wrap"><table class="staff-table"><thead><tr><th>Loại xe</th><th>Số chỗ</th><th>Điểm đón / trả</th><th>Thời gian đón</th><th>Phí</th><th>Trạng thái</th></tr></thead><tbody>
                        <?php foreach ($vehicles as $vehicle): ?><tr><td><?= e($vehicle['vehicle_type']) ?></td><td><?= (int)$vehicle['seat_count'] ?></td><td><?= e($vehicle['pickup_location'] ?? '—') ?> / <?= e($vehicle['dropoff_location'] ?? '—') ?></td><td><?= e(staff_datetime($vehicle['pickup_time'])) ?></td><td><?= e(staff_money($vehicle['transport_fee'])) ?></td><td><?= e(staff_status_label($vehicle['status'])) ?></td></tr><?php endforeach; ?>
                    </tbody></table></div>
                <?php endif; ?>
                <p class="staff-muted">Cần thay đổi thông tin xe? Liên hệ khách hàng theo số điện thoại hoặc email phía trên và cập nhật theo trao đổi.</p>
            </section>

            <section class="staff-panel staff-detail-panel staff-detail-wide">
                <div class="staff-panel-heading"><div><p class="staff-eyebrow">Thanh toán</p><h2>Khoản thanh toán và giao dịch</h2></div></div>
                <?php if ($paymentGroups === []): ?>
                    <p class="staff-muted">Chưa có khoản thanh toán nào được ghi nhận.</p>
                <?php else: ?>
                    <div class="staff-payment-list">
                        <?php foreach ($paymentGroups as $group): $payment = $group['payment']; ?>
                            <article class="staff-payment-card">
                                <div class="staff-payment-heading"><div><strong><?= e(payment_type_label($payment['payment_type'])) ?></strong><small><?= e(payment_method_label($payment['method'])) ?></small></div><div><strong><?= e(staff_money($payment['amount'])) ?></strong><span class="staff-status status-<?= e(staff_status_class($payment['payment_status'])) ?>"><?= e(status_label($payment['payment_status'])) ?></span></div></div>
                                <p class="staff-muted">Hạn thanh toán: <?= e(staff_datetime($payment['due_at'])) ?></p>
                                <?php if ($group['transactions'] === []): ?><p class="staff-muted">Chưa có giao dịch cho khoản thanh toán này.</p><?php else: ?>
                                    <div class="staff-transaction-list"><h3>Lịch sử giao dịch</h3>
                                        <?php foreach ($group['transactions'] as $transaction): ?>
                                            <div class="staff-transaction-row">
                                                <div><strong><?= e(staff_payment_status_label($transaction['transaction_status'])) ?></strong><small>Nộp lúc <?= e(staff_datetime($transaction['submitted_at'])) ?><?= $transaction['verified_by_name'] ? ' · Xử lý bởi ' . e($transaction['verified_by_name']) : '' ?></small></div>
                                                <div><?= $transaction['received_amount'] !== null ? e(staff_money($transaction['received_amount'])) : ($transaction['bank_reported_amount'] !== null ? e(staff_money($transaction['bank_reported_amount'])) : '—') ?><small><?= $transaction['method'] === 'mock' && $transaction['transaction_status'] === 'pending' && $transaction['bank_reported_amount'] !== null ? 'Khách đã gửi chứng từ giả lập · Chờ nhân viên duyệt' : e(staff_datetime($transaction['received_at'] ?: $transaction['transaction_at'])) ?></small></div>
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

        </div>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
