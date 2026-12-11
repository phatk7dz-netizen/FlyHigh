<?php $title = 'Yêu cầu hủy #' . (int) $record['cancellation_id']; $staffLayout = true; $policy = $record['policy_decision']; require __DIR__ . '/../layouts/header.php'; ?>
<section class="staff-shell"><?php require __DIR__ . '/_sidebar.php'; ?><div class="staff-content">
    <p class="staff-breadcrumb"><a href="<?= e(base_url('/staff/cancellations')) ?>">Yêu cầu hủy</a><span>/</span>#<?= (int) $record['cancellation_id'] ?></p>
    <?php if ($message = flash('success')): ?><p class="alert alert-success" role="status"><?= e($message) ?></p><?php endif; ?><?php if ($message = flash('error')): ?><p class="alert alert-error" role="alert"><?= e($message) ?></p><?php endif; ?>
    <div class="staff-topbar"><div><p class="staff-eyebrow">Yêu cầu hủy</p><h1><?= e($record['booking_code']) ?></h1><p><?= e($record['customer_name'] ?? $record['requester_name'] ?? 'Khách hàng') ?> · gửi <?= e(staff_datetime($record['created_at'])) ?></p></div><span class="staff-status status-<?= e(staff_status_class($record['status'])) ?>"><?= e(staff_status_label($record['status'])) ?></span></div>
    <div class="staff-detail-grid">
        <section class="staff-panel staff-detail-panel"><div class="staff-panel-heading"><div><p class="staff-eyebrow">Đề nghị của khách</p><h2>Thông tin hủy</h2></div></div><dl class="staff-definition-list">
            <div><dt>Mã yêu cầu</dt><dd>#<?= (int) $record['cancellation_id'] ?></dd></div><div><dt>Booking</dt><dd><a href="<?= e(base_url('/staff/bookings/' . (int) $record['booking_id'])) ?>"><?= e($record['booking_code']) ?></a></dd></div>
            <div><dt>Khách hàng</dt><dd><?= e($record['requester_name'] ?: $record['customer_name'] ?: '—') ?></dd></div><div><dt>Tour</dt><dd><?= e($record['tour_name'] ?? '—') ?></dd></div>
            <div><dt>Khởi hành</dt><dd><?= e(staff_datetime($record['departure_date'], true)) ?></dd></div><div><dt>Ngày còn lại khi gửi</dt><dd><?= $policy['days_remaining'] === null ? '—' : number_format((int) $policy['days_remaining']) . ' ngày' ?></dd></div>
            <div><dt>Trạng thái booking</dt><dd><?= e(staff_booking_status_label($record['booking_status'])) ?></dd></div><div><dt>Thanh toán</dt><dd><?= e(staff_payment_status_label($record['payment_status'])) ?></dd></div>
            <div class="staff-definition-wide"><dt>Lý do khách gửi</dt><dd><?= nl2br(e($record['reason'] ?: 'Không ghi lý do')) ?></dd></div>
            <?php if ($record['status'] === 'rejected' && $record['reject_reason']): ?><div class="staff-definition-wide"><dt>Lý do từ chối</dt><dd><?= nl2br(e($record['reject_reason'])) ?></dd></div><?php endif; ?>
        </dl></section>
        <section class="staff-panel staff-detail-panel"><div class="staff-panel-heading"><div><p class="staff-eyebrow">Chính sách</p><h2>Đánh giá điều kiện</h2></div></div>
            <?php if ($policy['eligible']): ?><div class="staff-policy-result"><strong><?= $policy['mode'] === 'unpaid' ? 'Đơn chưa thanh toán' : 'Đủ điều kiện theo chính sách #' . (int) $policy['policy_id'] ?></strong><dl class="staff-definition-list">
                <div><dt>Căn cứ tiền đã nhận</dt><dd><?= e($policy['policy_basis']) ?></dd></div><div><dt>Đã nhận xác minh</dt><dd><?= e(staff_money($policy['paid_amount'])) ?></dd></div>
                <div><dt>Tỷ lệ hoàn</dt><dd><?= e(number_format((float) $policy['refund_percent'], 2, ',', '.')) ?>%</dd></div><div><dt>Dự kiến hoàn</dt><dd class="staff-total-amount"><?= e(staff_money($policy['proposed_amount'])) ?></dd></div>
            </dl></div>
            <?php elseif (in_array($record['status'], ['pending', 'pending_admin'], true)): ?>
                <div class="staff-blocked-result">
                    <strong><?= $policy['manual_allowed'] ? 'Chờ quản trị viên quyết định mức hoàn' : 'Chưa đủ căn cứ để duyệt' ?></strong>
                    <p><?= e($policy['reason']) ?></p>
                    <?php if ($policy['manual_allowed']): ?>
                        <p class="staff-muted">Đã nhận <?= e(money($policy['paid_amount'])) ?>. Quản trị viên có thể chọn tỷ lệ hoàn khi xem đề xuất.</p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if ($record['status'] === 'pending'): ?>
                <form class="staff-action-form" method="post" action="<?= e(base_url('/staff/cancellations/' . (int) $record['cancellation_id'] . '/submit')) ?>">
                    <?= csrf_field() ?>
                    <label>Ghi chú gửi quản trị viên<textarea name="note" rows="3" maxlength="3000"></textarea></label>
                    <p class="staff-muted">Đơn được hủy và trả chỗ sau khi quản trị viên duyệt.</p>
                    <button class="staff-primary-button" type="submit">Gửi đề xuất cho quản trị viên</button>
                </form>
            <?php elseif ($record['status'] === 'pending_admin'): ?>
                <p class="staff-muted">Đã gửi đề xuất lúc <?= e(staff_datetime($record['submitted_to_admin_at'])) ?>. Đang chờ quản trị viên duyệt.</p>
            <?php else: ?><p class="staff-muted">Yêu cầu này đã được <?= e($record['reviewer_name'] ?: 'FlyHigh') ?> xử lý lúc <?= e(staff_datetime($record['reviewed_at'])) ?>.</p><?php endif; ?>
        </section>
    </div>
</div></section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
