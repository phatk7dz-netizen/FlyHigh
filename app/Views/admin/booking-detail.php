<?php
$title = 'Đơn ' . $booking['booking_code'];
$adminLayout = true;
$activePage = 'bookings';
require __DIR__ . '/../layouts/header.php';
?>
<section class="staff-shell">
    <?php require __DIR__ . '/_sidebar.php'; ?>
    <div class="staff-content">
        <p class="staff-breadcrumb"><a href="<?= e(base_url('/admin/bookings')) ?>">← Quay lại danh sách đơn</a></p>
        <?php if ($message = flash('success')): ?><p class="alert alert-success" role="status"><?= e($message) ?></p><?php endif; ?>
        <?php if ($message = flash('error')): ?><p class="alert alert-error" role="alert"><?= e($message) ?></p><?php endif; ?>
        <div class="staff-topbar"><div><p class="staff-eyebrow">Quản lý đơn đặt tour</p><h1><?= e($booking['booking_code']) ?></h1></div>
            <?php if (in_array($booking['status'], ['pending','pending_confirmation'], true)): ?>
                <div class="staff-booking-actions">
                    <?php if ($booking['office_payment']): ?>
                        <p class="staff-muted">Chờ nhân viên ghi nhận đã nhận tiền mặt tại văn phòng.</p>
                    <?php else: ?>
                        <form method="post" action="<?= e(base_url('/admin/bookings/' . (int)$booking['id'] . '/confirm')) ?>"><?= csrf_field() ?><button class="staff-primary-button" type="submit">Xác nhận đơn</button></form>
                    <?php endif; ?>
                    <details><summary>Từ chối đơn</summary><form class="staff-action-form" method="post" action="<?= e(base_url('/admin/bookings/' . (int)$booking['id'] . '/reject')) ?>"><?= csrf_field() ?><label>Lý do từ chối<textarea name="reason" maxlength="5000" data-required aria-required="true"></textarea></label><button class="staff-danger-button" type="submit">Từ chối và giải phóng chỗ</button></form></details>
                </div>
            <?php endif; ?>
        </div>
        <div class="staff-detail-grid">
            <?php if ($cancellation): $decision = $cancellation['policy_decision']; ?>
                <section class="staff-panel staff-detail-panel staff-detail-wide" aria-labelledby="admin-cancellation-title">
                    <h2 id="admin-cancellation-title">Yêu cầu hủy #<?= (int) $cancellation['cancellation_id'] ?></h2>
                    <p><strong>Lý do khách gửi:</strong> <?= e($cancellation['reason'] ?: 'Không ghi lý do') ?></p>
                    <?php if ($decision['eligible']): ?>
                        <p>Số tiền dự kiến hoàn là <strong><?= e(money($decision['proposed_amount'])) ?></strong>.</p>
                    <?php else: ?><p><?= e($decision['reason']) ?></p><?php endif; ?>
                    <?php if ($cancellation['status'] === 'pending_admin'): ?>
                        <a class="staff-row-link" href="<?= e(base_url('/admin/manage/refunds?' . http_build_query(['q' => $booking['booking_code']]) . '#cancellation-' . (int) $cancellation['cancellation_id'])) ?>">Mở đề xuất chờ duyệt</a>
                    <?php else: ?><p class="staff-muted">Đang chờ nhân viên gửi đề xuất.</p><?php endif; ?>
                </section>
            <?php endif; ?>
            <section class="staff-panel staff-detail-panel"><h2>Đơn và thanh toán</h2><dl class="staff-definition-list">
                <div><dt>Khách hàng</dt><dd><?= e($booking['customer_name']) ?></dd></div>
                <div><dt>Điện thoại / email</dt><dd><?= e($booking['contact_phone']) ?> · <?= e($booking['contact_email']) ?></dd></div>
                <div><dt>Tour / lịch khởi hành</dt><dd><?= e($booking['tour_name'] ?? '—') ?> · <?= e($booking['departure_date'] ?? '—') ?></dd></div>
                <div><dt>Trạng thái đơn</dt><dd><?= e(status_label($booking['status'])) ?></dd></div><div><dt>Trạng thái thanh toán</dt><dd><?= e(status_label($booking['payment_status'])) ?></dd></div>
                <?php if ($booking['office_payment']): ?><div><dt>Phương thức thanh toán</dt><dd><?= e(payment_method_label('cash')) ?></dd></div><?php endif; ?>
                <div><dt>Hành khách</dt><dd><?= (int)$booking['adult_count'] ?> người lớn (<?= number_format((float)$booking['adult_price'],0,',','.') ?> ₫/người), <?= (int)$booking['child_count'] ?> trẻ em (<?= number_format((float)$booking['child_price'],0,',','.') ?> ₫/người)</dd></div>
                <div><dt>Tổng tiền</dt><dd><?= number_format((float)$booking['total_amount'],0,',','.') ?> ₫</dd></div>
                <?php if (!$booking['office_payment']): ?>
                    <div><dt>Đặt cọc / còn lại</dt><dd><?= number_format((float)$booking['deposit_amount'],0,',','.') ?> ₫ / <?= number_format((float)$booking['remaining_amount'],0,',','.') ?> ₫</dd></div>
                    <div><dt>Hạn đặt cọc</dt><dd><?= e($booking['deposit_deadline'] ?? '—') ?></dd></div><div><dt>Hạn thanh toán số dư</dt><dd><?= e($booking['balance_deadline'] ?? '—') ?></dd></div>
                <?php else: ?>
                    <div><dt>Hạn thanh toán tại văn phòng</dt><dd><?= e($booking['deposit_deadline'] ?? '—') ?></dd></div>
                <?php endif; ?>
            </dl></section>
            <section class="staff-panel staff-detail-panel"><h2>Danh sách hành khách</h2>
                <?php $genderLabels = ['male' => 'Nam', 'female' => 'Nữ', 'other' => 'Khác']; ?>
                <?php if (!$passengers): ?><p>Đơn này không có dữ liệu hành khách chi tiết.</p><?php else: ?><ul><?php foreach($passengers as $passenger): ?><li><?= e($passenger['full_name']) ?> · <?= e($passenger['birth_date'] ?? 'Chưa có ngày sinh') ?> · <?= e($genderLabels[$passenger['gender']] ?? 'Chưa cập nhật giới tính') ?></li><?php endforeach; ?></ul><?php endif; ?>
            </section>
            <section class="staff-panel staff-detail-panel"><h2>Dịch vụ xe đưa đón</h2>
                <?php if (!$vehicles): ?><p>Đơn này không đăng ký xe đưa đón.</p><?php else: ?><ul><?php foreach($vehicles as $vehicle): ?><li><?= e($vehicle['vehicle_type']) ?> (<?= (int)$vehicle['seat_count'] ?> chỗ) · <?= e($vehicle['pickup_location'] ?? '—') ?> → <?= e($vehicle['dropoff_location'] ?? '—') ?> · <?= e($vehicle['pickup_time'] ?? '—') ?> · <?= number_format((float)$vehicle['transport_fee'],0,',','.') ?> ₫ · <?= e(status_label($vehicle['status'])) ?></li><?php endforeach; ?></ul><?php endif; ?>
            </section>
            <section class="staff-panel staff-detail-panel staff-detail-wide"><h2>Lịch sử thanh toán</h2>
                <?php if (!$payments): ?><p>Chưa có khoản thanh toán.</p><?php else: ?><div class="staff-table-wrap"><table class="staff-table"><thead><tr><th>Đợt</th><th>Số tiền</th><th>Phương thức</th><th>Trạng thái</th><th>Giao dịch gửi</th><th>Tiền thực nhận</th><th>Ghi chú</th></tr></thead><tbody>
                    <?php foreach($payments as $payment): ?><tr><td><?= e(payment_type_label($payment['payment_type'])) ?></td><td><?= e(money($payment['amount'])) ?></td><td><?= e(payment_method_label($payment['method'])) ?></td><td><?= e(status_label($payment['transaction_status'] ?? $payment['payment_status'])) ?></td><td><?= e($payment['transfer_content'] ?? '—') ?></td><td><?= $payment['received_amount'] === null ? '—' : e(money($payment['received_amount'])) ?></td><td><?= e($payment['verify_note'] ?? $payment['transaction_note'] ?? '') ?></td></tr><?php endforeach; ?>
                </tbody></table></div><?php endif; ?>
            </section>
            <section class="staff-panel staff-detail-panel staff-detail-wide"><h2>Lịch sử trạng thái đơn</h2>
                <?php if (!$history): ?><p>Chưa có lịch sử trạng thái.</p><?php else: ?><ul><?php foreach($history as $entry): ?><li><?= e($entry['old_status'] ? status_label($entry['old_status']) : 'Mới') ?> → <?= e(status_label($entry['new_status'])) ?> · <?= e($entry['created_at']) ?> · <?= e($entry['changed_by_name'] ?? 'Hệ thống') ?><?= $entry['note'] ? ' — '.e($entry['note']) : '' ?></li><?php endforeach; ?></ul><?php endif; ?>
            </section>
        </div>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
