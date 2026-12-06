<?php
$title = 'Dashboard nhân viên';
$activePage = 'dashboard';
$staffLayout = true;
require __DIR__ . '/../layouts/header.php';
?>
<section class="staff-shell">
    <?php require __DIR__ . '/_sidebar.php'; ?>
    <div class="staff-content">
        <div class="staff-topbar">
            <div><p class="staff-eyebrow">Tổng quan</p><h1>Xin chào, <?= e($_SESSION['user']['name'] ?? 'Nhân viên') ?></h1><p>Theo dõi tình hình đặt tour mới nhất.</p></div>
            <a class="staff-primary-link" href="<?= e(base_url('/staff/bookings')) ?>">Xem danh sách đơn</a>
        </div>

        <?php if ($message = flash('success')): ?><p class="alert alert-success" role="status"><?= e($message) ?></p><?php endif; ?>
        <?php if ($message = flash('error')): ?><p class="alert alert-error" role="alert"><?= e($message) ?></p><?php endif; ?>
        <?php foreach (($dataWarnings ?? []) as $warning): ?><p class="alert alert-error" role="alert"><?= e($warning) ?></p><?php endforeach; ?>

        <section class="staff-stats" aria-label="Thống kê đơn đặt tour">
            <article class="staff-stat-card"><span class="staff-stat-icon">#</span><p>Tổng số đơn</p><strong><?= number_format((int) $stats['total']) ?></strong><small>Tất cả đơn trong hệ thống</small></article>
            <article class="staff-stat-card"><span class="staff-stat-icon pending">…</span><p>Chờ xác nhận</p><strong><?= number_format((int) $stats['pending']) ?></strong><small>Đơn cần nhân viên xử lý</small></article>
            <article class="staff-stat-card"><span class="staff-stat-icon confirmed">✓</span><p>Đã xác nhận</p><strong><?= number_format((int) $stats['confirmed']) ?></strong><small>Đơn đã được xác nhận</small></article>
            <article class="staff-stat-card"><span class="staff-stat-icon paid">₫</span><p>Đã thanh toán</p><strong><?= number_format((int) $stats['paid']) ?></strong><small>Đơn có trạng thái thanh toán đã trả</small></article>
            <article class="staff-stat-card"><span class="staff-stat-icon cancelled">×</span><p>Đã hủy</p><strong><?= number_format((int) $stats['cancelled']) ?></strong><small>Đơn đã hủy</small></article>
        </section>

        <section class="staff-panel staff-queue-panel">
            <div class="staff-panel-heading"><div><p class="staff-eyebrow">Việc cần theo dõi</p><h2>Hàng đợi nghiệp vụ</h2></div></div>
            <div class="staff-queue-grid">
                <a href="<?= e(base_url('/staff/bookings/overdue')) ?>"><span>Đơn quá hạn</span><strong><?= number_format((int) ($queues['overdue_orders'] ?? 0)) ?></strong></a>
                <a href="<?= e(base_url('/staff/transactions')) ?>"><span>Giao dịch chờ đối soát</span><strong><?= number_format((int) ($queues['pending_transactions'] ?? 0)) ?></strong></a>
                <a href="<?= e(base_url('/staff/transactions/no-money')) ?>"><span>Chưa ghi nhận tiền</span><strong><?= number_format((int) ($queues['no_money_transactions'] ?? 0)) ?></strong></a>
                <a href="<?= e(base_url('/staff/cancellations')) ?>"><span>Yêu cầu hủy chờ duyệt</span><strong><?= number_format((int) ($queues['pending_cancellations'] ?? 0)) ?></strong></a>
                <a href="<?= e(base_url('/staff/refunds')) ?>"><span>Đề xuất hoàn cần xử lý</span><strong><?= number_format((int) ($queues['pending_refunds'] ?? 0)) ?></strong></a>
                <a href="<?= e(base_url('/staff/departures')) ?>"><span>Lịch sắp khởi hành</span><strong><?= number_format((int) ($queues['upcoming_departures'] ?? 0)) ?></strong></a>
                <a href="<?= e(base_url('/staff/review-reports')) ?>"><span>Báo cáo đánh giá chờ xử lý</span><strong><?= number_format((int) ($queues['pending_reports'] ?? 0)) ?></strong></a>
                <a href="<?= e(base_url('/staff/support-requests')) ?>"><span>Yêu cầu hỗ trợ đang mở</span><strong><?= number_format((int) ($queues['open_support'] ?? 0)) ?></strong></a>
            </div>
        </section>

        <section class="staff-panel">
            <div class="staff-panel-heading"><div><p class="staff-eyebrow">Cập nhật gần đây</p><h2>Đơn đặt tour mới nhất</h2></div><a href="<?= e(base_url('/staff/bookings')) ?>">Tất cả đơn →</a></div>
            <?php if ($recentBookings === []): ?>
                <div class="staff-empty"><strong>Chưa có đơn đặt tour</strong><p>Các đơn mới sẽ xuất hiện tại đây khi được tạo.</p></div>
            <?php else: ?>
                <div class="staff-table-wrap"><table class="staff-table">
                    <thead><tr><th>Mã đơn</th><th>Khách hàng</th><th>Tour</th><th>Ngày đặt</th><th>Trạng thái</th><th>Tổng tiền</th><th></th></tr></thead>
                    <tbody><?php foreach ($recentBookings as $booking): ?>
                        <tr>
                            <td><strong><?= e($booking['booking_code']) ?></strong></td>
                            <td><?= e($booking['customer_name']) ?></td>
                            <td><?= e($booking['tour_name'] ?? 'Chưa có thông tin tour') ?></td>
                            <td><?= e(staff_datetime($booking['created_at'])) ?></td>
                            <td><span class="staff-status status-<?= e(staff_status_class($booking['status'])) ?>"><?= e(staff_booking_status_label($booking['status'])) ?></span></td>
                            <td><?= e(staff_money($booking['total_amount'])) ?></td>
                            <td><a class="staff-row-link" href="<?= e(base_url('/staff/bookings/' . (int) $booking['id'])) ?>">Chi tiết</a></td>
                        </tr>
                    <?php endforeach; ?></tbody>
                </table></div>
            <?php endif; ?>
        </section>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
