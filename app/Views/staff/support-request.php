<?php $title = 'Yêu cầu hỗ trợ #' . (int) $record['id']; $staffLayout = true; require __DIR__ . '/../layouts/header.php'; ?>
<section class="staff-shell"><?php require __DIR__ . '/_sidebar.php'; ?><div class="staff-content">
    <p class="staff-breadcrumb"><a href="<?= e(base_url('/staff/support-requests')) ?>">Yêu cầu hỗ trợ</a><span>/</span>#<?= (int) $record['id'] ?></p>
    <?php if ($message = flash('success')): ?><p class="alert alert-success" role="status"><?= e($message) ?></p><?php endif; ?><?php if ($message = flash('error')): ?><p class="alert alert-error" role="alert"><?= e($message) ?></p><?php endif; ?>
    <div class="staff-topbar"><div><p class="staff-eyebrow">Chăm sóc khách hàng</p><h1>Yêu cầu #<?= (int) $record['id'] ?></h1><p><?= e($record['customer_name']) ?> · gửi <?= e(staff_datetime($record['created_at'])) ?></p></div><span class="staff-status status-<?= e(staff_status_class($record['status'])) ?>"><?= e(staff_status_label($record['status'])) ?></span></div>
    <div class="staff-detail-grid">
        <section class="staff-panel staff-detail-panel"><div class="staff-panel-heading"><div><p class="staff-eyebrow">Liên hệ khách hàng</p><h2><?= e($record['request_type']) ?></h2></div></div><dl class="staff-definition-list">
            <div><dt>Họ tên</dt><dd><?= e($record['contact_name']) ?></dd></div><div><dt>Email</dt><dd><?= e($record['contact_email'] ?: '—') ?></dd></div>
            <div><dt>Điện thoại</dt><dd><?= e($record['contact_phone'] ?: '—') ?></dd></div><div><dt>Nhân viên tiếp nhận</dt><dd><?= e($record['handler_name'] ?: 'Chưa có') ?></dd></div>
            <div><dt>Thời gian tiếp nhận/cập nhật</dt><dd><?= e(staff_datetime($record['handled_at'] ?: $record['updated_at'])) ?></dd></div>
            <div class="staff-definition-wide"><dt>Nội dung khách gửi</dt><dd><?= nl2br(e($record['content'])) ?></dd></div>
            <?php if ($record['staff_response']): ?><div class="staff-definition-wide"><dt>Phản hồi hiện tại</dt><dd><?= nl2br(e($record['staff_response'])) ?></dd></div><?php endif; ?>
        </dl></section>
        <section class="staff-panel staff-detail-panel"><div class="staff-panel-heading"><div><p class="staff-eyebrow">Xử lý</p><h2>Cập nhật yêu cầu</h2></div></div>
            <?php if (in_array(strtolower((string) $record['status']), ['new', 'processing'], true)): ?><form class="staff-action-form" method="post" action="<?= e(base_url('/staff/support-requests/' . (int) $record['id'] . '/update')) ?>">
                <?= csrf_field() ?><label>Trạng thái<select name="status" data-required aria-required="true"><option value="processing" <?= strtolower((string) $record['status']) === 'processing' ? 'selected' : '' ?>>Đang xử lý / tiếp nhận</option><option value="resolved">Hoàn tất</option></select></label>
                <label>Nội dung phản hồi<textarea name="response" rows="5" maxlength="10000" placeholder="Bắt buộc khi hoàn tất"><?= e($record['staff_response'] ?? '') ?></textarea></label>
                <button class="staff-primary-button" type="submit">Lưu cập nhật</button>
            </form><?php else: ?><p class="staff-muted">Yêu cầu đã hoàn tất và không thể sửa lại.</p><?php endif; ?>
        </section>
        <section class="staff-panel staff-detail-panel staff-detail-wide"><div class="staff-panel-heading"><div><p class="staff-eyebrow">Kiểm toán</p><h2>Lịch sử xử lý</h2></div></div>
            <?php if ($record['history'] === []): ?><p class="staff-muted">Chưa có lịch sử tiếp nhận.</p><?php else: ?><ol class="staff-history-list">
                <?php foreach ($record['history'] as $entry): ?><li><span class="staff-history-dot"></span><div><strong><?= e($entry['old_status'] ? staff_status_label($entry['old_status']) . ' → ' : '') ?><?= e(staff_status_label($entry['new_status'])) ?></strong><small><?= e(staff_datetime($entry['created_at'])) ?> · <?= e($entry['changed_by_name'] ?: 'Nhân viên') ?></small><?php if ($entry['response']): ?><p><?= nl2br(e($entry['response'])) ?></p><?php endif; ?></div></li><?php endforeach; ?>
            </ol><?php endif; ?>
        </section>
    </div>
</div></section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
