<?php
$title = 'Quản lý đơn đặt tour';
$activePage = 'bookings';
$staffLayout = true;
require __DIR__ . '/../layouts/header.php';
?>
<section class="staff-shell">
    <?php require __DIR__ . '/_sidebar.php'; ?>
    <div class="staff-content">
        <div class="staff-topbar"><div><p class="staff-eyebrow">Nghiệp vụ</p><h1>Quản lý đơn đặt tour</h1><p>Tìm kiếm, lọc và xem thông tin các đơn đặt tour.</p></div></div>
        <?php if ($message = flash('success')): ?><p class="alert alert-success" role="status"><?= e($message) ?></p><?php endif; ?>
        <?php if ($message = flash('error')): ?><p class="alert alert-error" role="alert"><?= e($message) ?></p><?php endif; ?>

        <section class="staff-panel">
            <form class="staff-filter-form" method="get" action="<?= e(base_url('/staff/bookings')) ?>">
                <label class="staff-search-field" for="booking-search">Tìm theo mã đơn hoặc tên khách hàng
                    <input id="booking-search" type="search" name="q" value="<?= e($search) ?>" placeholder="Ví dụ: FH-2026 hoặc Nguyễn Văn A">
                </label>
                <label class="staff-status-field" for="booking-status">Trạng thái đơn
                    <select id="booking-status" name="status"><option value="">Tất cả trạng thái</option>
                        <?php foreach ($statuses as $option): ?><option value="<?= e($option) ?>" <?= $status === $option ? 'selected' : '' ?>><?= e(staff_status_label($option)) ?></option><?php endforeach; ?>
                    </select>
                </label>
                                <label class="staff-status-field" for="payment-status">Trạng thái thanh toán
                    <select id="payment-status" name="payment_status"><option value="">Tất cả</option>
                        <?php foreach ($paymentStatuses as $option): ?><option value="<?= e($option) ?>" <?= $paymentStatus === $option ? 'selected' : '' ?>><?= e(staff_payment_status_label($option)) ?></option><?php endforeach; ?>
                    </select>
                </label><button type="submit">Lọc đơn</button>
                <?php if ($search !== '' || $status !== '' || $paymentStatus !== ''): ?><a class="staff-reset-link" href="<?= e(base_url('/staff/bookings')) ?>">Xóa lọc</a><?php endif; ?>
            </form>
            <div class="staff-results-caption">Tìm thấy <strong><?= number_format((int) $total) ?></strong> đơn đặt tour</div>

            <?php if ($bookings === []): ?>
                <div class="staff-empty"><strong>Không tìm thấy đơn đặt tour</strong><p>Thử thay đổi từ khóa hoặc trạng thái lọc.</p></div>
            <?php else: ?>
                <div class="staff-table-wrap"><table class="staff-table">
                    <thead><tr><th>Mã đơn</th><th>Khách hàng</th><th>Tour</th><th>Ngày đặt</th><th>Hành khách</th><th>Tổng tiền</th><th>Trạng thái đơn</th><th>Thanh toán</th><th></th></tr></thead>
                    <tbody><?php foreach ($bookings as $booking): ?>
                        <tr>
                            <td><strong><?= e($booking['booking_code']) ?></strong></td>
                            <td><span><?= e($booking['customer_name']) ?></span><small class="staff-cell-subtitle"><?= e($booking['contact_phone']) ?></small></td>
                            <td><?= e($booking['tour_name'] ?? 'Chưa có thông tin tour') ?></td>
                            <td><?= e(staff_datetime($booking['created_at'])) ?></td>
                            <td><?= number_format((int) $booking['adult_count'] + (int) $booking['child_count']) ?></td>
                            <td><?= e(staff_money($booking['total_amount'])) ?></td>
                            <td><span class="staff-status status-<?= e(staff_status_class($booking['status'])) ?>"><?= e(staff_booking_status_label($booking['status'])) ?></span></td>
                            <td><span class="staff-status status-<?= e(staff_status_class($booking['payment_status'])) ?>"><?= e(staff_status_label($booking['payment_status'])) ?></span></td>
                            <td><a class="staff-row-link" href="<?= e(base_url('/staff/bookings/' . (int) $booking['id'])) ?>">Chi tiết</a></td>
                        </tr>
                    <?php endforeach; ?></tbody>
                </table></div>
                <?php if ($pages > 1): ?>
                    <nav class="staff-pagination" aria-label="Phân trang đơn đặt tour">
                        <?php if ($page > 1): ?><a href="<?= e(base_url('/staff/bookings') . '?' . http_build_query(['q' => $search, 'status' => $status, 'payment_status' => $paymentStatus, 'page' => $page - 1])) ?>">← Trước</a><?php else: ?><span class="disabled">← Trước</span><?php endif; ?>
                        <span>Trang <?= number_format((int) $page) ?> / <?= number_format((int) $pages) ?></span>
                        <?php if ($page < $pages): ?><a href="<?= e(base_url('/staff/bookings') . '?' . http_build_query(['q' => $search, 'status' => $status, 'payment_status' => $paymentStatus, 'page' => $page + 1])) ?>">Sau →</a><?php else: ?><span class="disabled">Sau →</span><?php endif; ?>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
