<?php $title = 'Báo cáo đánh giá #' . (int) $record['report_id']; $staffLayout = true; require __DIR__ . '/../layouts/header.php'; ?>
<section class="staff-shell"><?php require __DIR__ . '/_sidebar.php'; ?><div class="staff-content">
    <p class="staff-breadcrumb"><a href="<?= e(base_url('/staff/review-reports')) ?>">Báo cáo đánh giá</a><span>/</span>#<?= (int) $record['report_id'] ?></p>
    <?php if ($message = flash('success')): ?><p class="alert alert-success" role="status"><?= e($message) ?></p><?php endif; ?><?php if ($message = flash('error')): ?><p class="alert alert-error" role="alert"><?= e($message) ?></p><?php endif; ?>
    <div class="staff-topbar"><div><p class="staff-eyebrow">Chăm sóc khách hàng</p><h1>Báo cáo #<?= (int) $record['report_id'] ?></h1><p>Booking <?= e($record['booking_code']) ?> · <?= e($record['tour_name'] ?? '—') ?></p></div><span class="staff-status status-<?= e(staff_status_class($record['report_status'])) ?>"><?= e(staff_status_label($record['report_status'])) ?></span></div>
    <div class="staff-detail-grid">
        <section class="staff-panel staff-detail-panel"><div class="staff-panel-heading"><div><p class="staff-eyebrow">Nội dung cần xem</p><h2>Đánh giá</h2></div></div><dl class="staff-definition-list">
            <div><dt>Người đánh giá</dt><dd><?= e($record['reviewer_name'] ?: '—') ?></dd></div><div><dt>Người gửi báo cáo</dt><dd><?= e($record['reporter_name'] ?: '—') ?></dd></div>
            <div><dt>Điểm</dt><dd><?= number_format((int) $record['rating']) ?> / 5</dd></div><div><dt>Ngày đánh giá</dt><dd><?= e(staff_datetime($record['review_created_at'])) ?></dd></div>
            <div><dt>Trạng thái đánh giá</dt><dd><span class="staff-status status-<?= e(staff_status_class($record['review_status'])) ?>"><?= e(staff_status_label($record['review_status'])) ?></span></dd></div>
            <div class="staff-definition-wide"><dt>Nội dung đánh giá</dt><dd><?= nl2br(e($record['review_content'] ?: 'Không có nội dung')) ?></dd></div>
            <div class="staff-definition-wide"><dt>Lý do báo cáo</dt><dd><?= nl2br(e($record['report_reason'])) ?></dd></div>
            <?php if ($record['resolution_note']): ?><div class="staff-definition-wide"><dt>Kết quả xử lý</dt><dd><?= e(staff_status_label($record['resolution'])) ?> · <?= nl2br(e($record['resolution_note'])) ?></dd></div><?php endif; ?>
        </dl></section>
        <section class="staff-panel staff-detail-panel"><div class="staff-panel-heading"><div><p class="staff-eyebrow">Quyết định</p><h2>Xử lý báo cáo</h2></div></div>
            <?php if (strtolower((string) $record['report_status']) === 'pending'): ?><p class="staff-warning">Xác nhận vi phạm sẽ chuyển trạng thái đánh giá sang ẩn; nội dung vẫn được lưu, không xóa khỏi database.</p>
                <form class="staff-action-form" method="post" action="<?= e(base_url('/staff/review-reports/' . (int) $record['report_id'] . '/resolve')) ?>">
                    <?= csrf_field() ?><label>Kết quả<select name="resolution" data-required aria-required="true"><option value="">Chọn kết quả</option><option value="upheld">Báo cáo đúng — ẩn đánh giá</option><option value="dismissed">Báo cáo không đủ căn cứ — giữ đánh giá</option></select></label>
                    <label>Ghi chú xử lý<textarea name="note" rows="4" maxlength="5000" data-required aria-required="true"></textarea></label><button class="staff-primary-button" type="submit">Lưu kết quả</button>
                </form>
            <?php else: ?><p class="staff-muted">Báo cáo đã được xử lý lúc <?= e(staff_datetime($record['reviewed_at'])) ?>.</p><?php endif; ?>
        </section>
    </div>
</div></section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
