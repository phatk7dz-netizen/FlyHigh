<?php $title = 'Yêu cầu hủy #' . (int) $record['cancellation_id']; $staffLayout = true; $policy = $record['policy_decision']; require __DIR__ . '/../layouts/header.php'; ?>
<section class="staff-shell"><?php require __DIR__ . '/_sidebar.php'; ?><div class="staff-content">
    <p class="staff-breadcrumb"><a href="<?= e(base_url('/staff/cancellations')) ?>">Yêu cầu hủy</a><span>/</span>#<?= (int) $record['cancellation_id'] ?></p>
    <?php if ($message = flash('success')): ?><p class="alert alert-success" role="status"><?= e($message) ?></p><?php endif; ?><?php if ($message = flash('error')): ?><p class="alert alert-error" role="alert"><?= e($message) ?></p><?php endif; ?>
    <div class="staff-topbar"><div><p class="staff-eyebrow">Yêu cầu hủy</p><h1><?= e($record['booking_code']) ?></h1><p><?= e($record['customer_name'] ?? $record['requester_name'] ?? 'Khách hàng') ?> · gửi <?= e(staff_datetime($record['created_at'])) ?></p></div><span class="staff-status status-<?= e(staff_status_class($record['status'])) ?>"><?= e(staff_status_label($record['status'])) ?></span></div>
    <div class="staff-detail-grid">
        <section class="staff-panel staff-detail-panel"><div class="staff-panel-heading"><div><p class="staff-eyebrow">Đề nghị của khách</p><h2>Thông tin hủy</h2></div></div><dl class="staff-definition-list">
            <div><dt>Mã yêu cầu</dt><dd>#<?= (int) $record['cancellation_id'] ?></dd></div><div><dt>Booking</dt><dd><a href="<?= e(base_url('/staff/bookings/' . (int) $record['booking_id'])) ?>"><?= e($record['booking_code']) ?></a></dd></div>
            <div><dt>Khách hàng</dt><dd><?= e($record['requester_name'] ?: $record['customer_name'] ?: '—') ?></dd></div><div><dt>Tour</dt><dd><?= e($record['tour_name'] ?? '—') ?></dd></div>
            <div><dt>Khởi hành</dt><dd><?= e(staff_datetime($record['departure_date'], true)) ?></dd></div><div><dt>Ngày còn lại</dt><dd><?= $policy['days_remaining'] === null ? '—' : ($policy['days_remaining'] < 0 ? 'Đã khởi hành ' . abs((int) $policy['days_remaining']) . ' ngày' : number_format((int) $policy['days_remaining']) . ' ngày') ?></dd></div>
            <div><dt>Trạng thái booking</dt><dd><?= e(staff_booking_status_label($record['booking_status'])) ?></dd></div><div><dt>Thanh toán</dt><dd><?= e(staff_payment_status_label($record['payment_status'])) ?></dd></div>
            <div class="staff-definition-wide"><dt>Lý do khách gửi</dt><dd><?= nl2br(e($record['reason'] ?: 'Không ghi lý do')) ?></dd></div>
            <?php if ($record['reject_reason']): ?><div class="staff-definition-wide"><dt>Lý do từ chối</dt><dd><?= nl2br(e($record['reject_reason'])) ?></dd></div><?php endif; ?>
        </dl></section>
        <section class="staff-panel staff-detail-panel"><div class="staff-panel-heading"><div><p class="staff-eyebrow">Chính sách</p><h2>Đánh giá điều kiện</h2></div></div>
            <?php if ($policy['eligible']): ?><div class="staff-policy-result"><strong>Đủ điều kiện theo chính sách #<?= (int) $policy['policy_id'] ?></strong><dl class="staff-definition-list">
                <div><dt>Căn cứ tiền đã nhận</dt><dd><?= e($policy['policy_basis']) ?></dd></div><div><dt>Đã nhận xác minh</dt><dd><?= e(staff_money($policy['paid_amount'])) ?></dd></div>
                <div><dt>Tỷ lệ hoàn</dt><dd><?= e(number_format((float) $policy['refund_percent'], 2, ',', '.')) ?>%</dd></div><div><dt>Dự kiến hoàn</dt><dd class="staff-total-amount"><?= e(staff_money($policy['proposed_amount'])) ?></dd></div>
            </dl><p class="staff-muted">Duyệt sẽ hủy booking và tạo đề xuất hoàn tiền đang chờ nếu số tiền hoàn lớn hơn 0. Không có thao tác chuyển tiền tự động.</p></div>
            <?php else: ?><div class="staff-blocked-result"><strong>Chưa đủ căn cứ để duyệt</strong><p><?= e($policy['reason']) ?></p><p class="staff-muted">Cần cấu hình điều kiện và chính sách phù hợp trong database trước khi duyệt.</p></div><?php endif; ?>
            <?php if (strtolower((string) $record['status']) === 'pending'): ?>
                <?php if ($policy['eligible']): ?><form class="staff-action-form" method="post" action="<?= e(base_url('/staff/cancellations/' . (int) $record['cancellation_id'] . '/approve')) ?>">
                    <?= csrf_field() ?><label>Ghi chú xử lý<textarea name="note" rows="3" maxlength="3000" placeholder="Ghi chú cho lịch sử booking / đề xuất hoàn"></textarea></label><button class="staff-primary-button" type="submit">Duyệt hủy theo chính sách</button>
                </form><?php endif; ?>
                <details class="staff-danger-details"><summary>Từ chối yêu cầu hủy</summary><form class="staff-action-form" method="post" action="<?= e(base_url('/staff/cancellations/' . (int) $record['cancellation_id'] . '/reject')) ?>">
                    <?= csrf_field() ?><label>Lý do từ chối<textarea name="reason" rows="3" maxlength="5000" required></textarea></label><button class="staff-danger-button" type="submit">Từ chối yêu cầu</button>
                </form></details>
            <?php else: ?><p class="staff-muted">Yêu cầu này đã được <?= e($record['reviewer_name'] ?: 'nhân viên') ?> xử lý lúc <?= e(staff_datetime($record['reviewed_at'])) ?>.</p><?php endif; ?>
        </section>
    </div>
</div></section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
