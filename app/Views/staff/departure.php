<?php $title = 'Lịch khởi hành #' . (int) $record['departure_id']; $staffLayout = true; $ended = $record['return_date'] !== null && $record['return_date'] <= date('Y-m-d') && $record['departure_date'] <= date('Y-m-d'); require __DIR__ . '/../layouts/header.php'; ?>
<section class="staff-shell"><?php require __DIR__ . '/_sidebar.php'; ?><div class="staff-content">
    <p class="staff-breadcrumb"><a href="<?= e(base_url('/staff/departures')) ?>">Lịch khởi hành</a><span>/</span>#<?= (int) $record['departure_id'] ?></p>
    <?php if ($message = flash('success')): ?><p class="alert alert-success" role="status"><?= e($message) ?></p><?php endif; ?><?php if ($message = flash('error')): ?><p class="alert alert-error" role="alert"><?= e($message) ?></p><?php endif; ?>
    <div class="staff-topbar"><div><p class="staff-eyebrow">Tour</p><h1><?= e($record['tour_name']) ?></h1><p>Lịch khởi hành #<?= (int) $record['departure_id'] ?></p></div><span class="staff-status status-<?= e(staff_status_class($record['status'])) ?>"><?= e(staff_status_label($record['status'])) ?></span></div>
    <div class="staff-detail-grid">
        <section class="staff-panel staff-detail-panel"><div class="staff-panel-heading"><div><p class="staff-eyebrow">Lịch trình và sức chứa</p><h2>Thông tin khởi hành</h2></div></div><dl class="staff-definition-list">
            <div><dt>Mã lịch</dt><dd>#<?= (int) $record['departure_id'] ?></dd></div><div><dt>Tour</dt><dd><?= e($record['tour_name']) ?></dd></div>
            <div><dt>Ngày khởi hành</dt><dd><?= e(staff_datetime($record['departure_date'], true)) ?></dd></div><div><dt>Ngày trở về</dt><dd><?= e(staff_datetime($record['return_date'], true)) ?></dd></div>
            <div><dt>Sức chứa</dt><dd><?= number_format((int) $record['capacity']) ?></dd></div><div><dt>Chỗ đã ghi nhận</dt><dd><?= number_format((int) $record['booked_seats']) ?></dd></div>
            <div><dt>Chỗ còn lại</dt><dd><?= number_format((int) $record['seats_remaining']) ?></dd></div><div><dt>Hành khách trong booking còn hiệu lực</dt><dd><?= number_format((int) $record['active_passengers']) ?></dd></div>
            <div><dt>Giá người lớn</dt><dd><?= e(staff_money($record['adult_price'])) ?></dd></div><div><dt>Giá trẻ em</dt><dd><?= e(staff_money($record['child_price'])) ?></dd></div>
            <div><dt>Hạn nhận booking</dt><dd><?= e(staff_datetime($record['booking_deadline'])) ?></dd></div><div><dt>Thời lượng tour</dt><dd><?= number_format((int) $record['duration_days']) ?> ngày</dd></div>
        </dl></section>
        <section class="staff-panel staff-detail-panel"><div class="staff-panel-heading"><div><p class="staff-eyebrow">Vận hành</p><h2>Hoàn tất lịch tour</h2></div></div>
            <?php if (strtolower((string) $record['status']) === 'open' && $ended): ?><p class="staff-warning">Ngày trở về đã qua. Xác nhận hoàn tất sẽ chỉ cập nhật lịch khởi hành và ghi lịch sử; booking, thanh toán không bị thay đổi.</p>
                <form class="staff-action-form" method="post" action="<?= e(base_url('/staff/departures/' . (int) $record['departure_id'] . '/complete')) ?>">
                    <?= csrf_field() ?><label>Ghi chú<textarea name="note" rows="3" maxlength="3000" placeholder="Ghi chú hoàn tất (không bắt buộc)"></textarea></label><button class="staff-primary-button" type="submit">Đánh dấu tour hoàn thành</button>
                </form>
            <?php elseif (strtolower((string) $record['status']) !== 'open'): ?><p class="staff-muted">Lịch không còn mở; không thể hoàn tất lại.</p>
            <?php else: ?><p class="staff-muted">Chỉ có thể hoàn tất sau ngày trở về đã cấu hình. Lịch này chưa kết thúc.</p><?php endif; ?>
        </section>
        <section class="staff-panel staff-detail-panel staff-detail-wide"><div class="staff-panel-heading"><div><p class="staff-eyebrow">Kiểm toán</p><h2>Lịch sử trạng thái lịch khởi hành</h2></div></div>
            <?php if ($record['history'] === []): ?><p class="staff-muted">Chưa có thao tác trạng thái nào.</p><?php else: ?><ol class="staff-history-list">
                <?php foreach ($record['history'] as $entry): ?><li><span class="staff-history-dot"></span><div><strong><?= e(staff_status_label($entry['old_status'])) ?> → <?= e(staff_status_label($entry['new_status'])) ?></strong><small><?= e(staff_datetime($entry['created_at'])) ?> · <?= e($entry['changed_by_name'] ?: 'Nhân viên') ?></small><?php if ($entry['note']): ?><p><?= e($entry['note']) ?></p><?php endif; ?></div></li><?php endforeach; ?>
            </ol><?php endif; ?>
        </section>
    </div>
</div></section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
