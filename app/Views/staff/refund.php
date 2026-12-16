<?php $title = 'Đề xuất hoàn #' . (int) $record['id']; $staffLayout = true; require __DIR__ . '/../layouts/header.php'; ?>
<section class="staff-shell"><?php require __DIR__ . '/_sidebar.php'; ?><div class="staff-content">
    <p class="staff-breadcrumb"><a href="<?= e(base_url('/staff/refunds')) ?>">Đề xuất hoàn tiền</a><span>/</span>#<?= (int) $record['id'] ?></p>
    <?php if ($message = flash('success')): ?><p class="alert alert-success" role="status"><?= e($message) ?></p><?php endif; ?><?php if ($message = flash('error')): ?><p class="alert alert-error" role="alert"><?= e($message) ?></p><?php endif; ?>
    <div class="staff-topbar"><div><p class="staff-eyebrow">Đối soát hoàn tiền</p><h1>Đề xuất #<?= (int) $record['id'] ?></h1><p><?= e($record['booking_code']) ?> · <?= e($record['customer_name']) ?> · <?= e($record['tour_name'] ?? '—') ?></p></div><span class="staff-status status-<?= e(staff_status_class($record['status'])) ?>"><?= e(staff_status_label($record['status'])) ?></span></div>
    <div class="staff-detail-grid">
        <section class="staff-panel staff-detail-panel"><div class="staff-panel-heading"><div><p class="staff-eyebrow">Theo chính sách</p><h2>Số tiền đề xuất</h2></div></div><dl class="staff-definition-list">
            <div><dt>Đã thanh toán xác minh</dt><dd><?= e(staff_money($record['paid_amount'])) ?></dd></div><div><dt>Tỷ lệ hoàn</dt><dd><?= e(number_format((float) $record['refund_percent'], 2, ',', '.')) ?>%</dd></div>
            <div><dt>Số tiền đề xuất</dt><dd class="staff-total-amount"><?= e(staff_money($record['proposed_amount'])) ?></dd></div><div><dt>Số tiền thực hoàn</dt><dd><?= $record['actual_amount'] === null ? 'Chưa ghi nhận' : e(staff_money($record['actual_amount'])) ?></dd></div>
            <div><dt>Chính sách</dt><dd><?= $record['applied_policy_id'] ? '#' . (int) $record['applied_policy_id'] : '—' ?></dd></div><div><dt>Ngày khởi hành</dt><dd><?= e(staff_datetime($record['departure_date'], true)) ?></dd></div>
            <div class="staff-definition-wide"><dt>Ghi chú đề xuất</dt><dd><?= nl2br(e($record['note'] ?: '—')) ?></dd></div>
            <?php if ($record['reject_reason']): ?><div class="staff-definition-wide"><dt>Kết quả lần chuyển trước</dt><dd><?= nl2br(e($record['reject_reason'])) ?></dd></div><?php endif; ?>
        </dl></section>
        <section class="staff-panel staff-detail-panel"><div class="staff-panel-heading"><div><p class="staff-eyebrow">Kết quả chuyển tiền</p><h2>Ghi nhận chứng từ</h2></div></div>
            <?php if (strtolower((string) $record['status']) === 'approved' && $record['refunded_at'] === null): ?>
                <p class="staff-warning">Chỉ ghi nhận thành công sau khi tiền hoàn thực sự được chuyển và có mã giao dịch/chứng từ. Số tiền phải khớp đề xuất.</p>
                <form class="staff-action-form" method="post" action="<?= e(base_url('/staff/refunds/' . (int) $record['id'] . '/record')) ?>">
                    <?= csrf_field() ?><label>Số tiền thực hoàn<input name="amount" type="number" min="0.01" max="9999999999.99" step="0.01" value="<?= e(number_format((float) $record['proposed_amount'], 2, '.', '')) ?>" data-required aria-required="true"></label>
                    <label>Mã giao dịch hoàn<input name="transaction_reference" maxlength="150" data-required aria-required="true"></label><label>Ghi chú / chứng từ<textarea name="note" rows="3" maxlength="5000" data-required aria-required="true"></textarea></label><button class="staff-primary-button" type="submit">Ghi nhận đã hoàn tiền</button>
                </form>
                <details class="staff-danger-details"><summary>Ghi nhận lần chuyển thất bại</summary><form class="staff-action-form" method="post" action="<?= e(base_url('/staff/refunds/' . (int) $record['id'] . '/fail')) ?>">
                    <?= csrf_field() ?><label>Mã giao dịch (nếu có)<input name="transaction_reference" maxlength="150"></label><label>Lý do thất bại<textarea name="reason" rows="3" maxlength="5000" data-required aria-required="true"></textarea></label><button class="staff-danger-button" type="submit">Ghi nhận thất bại</button>
                </form></details>
            <?php elseif ($record['status'] === 'pending'): ?><p class="staff-muted">Chờ quản trị viên phê duyệt đề xuất.</p>
            <?php else: ?><p class="staff-muted">Đề xuất này đã được xử lý.</p><?php endif; ?>
        </section>
        <section class="staff-panel staff-detail-panel staff-detail-wide"><div class="staff-panel-heading"><div><p class="staff-eyebrow">Kiểm toán</p><h2>Lịch sử giao dịch hoàn</h2></div></div>
            <?php if ($record['transactions'] === []): ?><p class="staff-muted">Chưa có lần chuyển hoàn nào được ghi nhận.</p><?php else: ?><div class="staff-table-wrap"><table class="staff-table"><thead><tr><th>Mã tham chiếu</th><th>Số tiền</th><th>Kết quả</th><th>Ghi chú</th><th>Nhân viên</th><th>Thời gian</th></tr></thead><tbody>
                <?php foreach ($record['transactions'] as $transaction): ?><tr><td><?= e($transaction['transaction_reference'] ?: '—') ?></td><td><?= e(staff_money($transaction['amount'])) ?></td><td><?= e(staff_status_label($transaction['status'])) ?></td><td><?= e($transaction['note'] ?: '—') ?></td><td><?= e($transaction['recorded_by_name'] ?: '—') ?></td><td><?= e(staff_datetime($transaction['created_at'])) ?></td></tr><?php endforeach; ?>
            </tbody></table></div><?php endif; ?>
        </section>
    </div>
</div></section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
