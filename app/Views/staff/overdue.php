<?php $title = 'Đơn quá hạn'; $activePage = 'overdue'; $staffLayout = true; require __DIR__ . '/../layouts/header.php'; ?>
<section class="staff-shell">
    <?php require __DIR__ . '/_sidebar.php'; ?>
    <div class="staff-content">
        <div class="staff-topbar"><div><p class="staff-eyebrow">Quản lý đơn hàng</p><h1>Đơn quá hạn</h1><p>Chỉ liệt kê đơn vượt mốc hạn đã lưu trong database. Không tự động hủy đơn.</p></div></div>
        <?php if ($message = flash('success')): ?><p class="alert alert-success" role="status"><?= e($message) ?></p><?php endif; ?>
        <?php if ($message = flash('error')): ?><p class="alert alert-error" role="alert"><?= e($message) ?></p><?php endif; ?>
        <section class="staff-panel">
            <form class="staff-filter-form" method="get" action="<?= e(base_url('/staff/bookings/overdue')) ?>">
                <label class="staff-search-field" for="overdue-search">Tìm mã đơn hoặc khách hàng<input id="overdue-search" type="search" name="q" value="<?= e($search) ?>" placeholder="Mã booking hoặc tên khách"></label>
                <button type="submit">Tìm kiếm</button>
            </form>
            <div class="staff-results-caption">Có <strong><?= number_format((int) $total) ?></strong> đơn vượt hạn</div>
            <?php if ($bookings === []): ?><div class="staff-empty"><strong>Không có đơn quá hạn</strong><p>Các đơn có deadline thanh toán hoặc hết hạn booking sẽ xuất hiện ở đây.</p></div>
            <?php else: ?><div class="staff-table-wrap"><table class="staff-table"><thead><tr><th>Mã đơn</th><th>Khách hàng</th><th>Tour</th><th>Loại quá hạn</th><th>Thời hạn</th><th>Trạng thái đơn</th><th>Thanh toán</th><th></th></tr></thead><tbody>
                <?php foreach ($bookings as $booking):
                    $overdueText = 'Quá hạn thanh toán còn lại';
                    if ($booking['overdue_type'] === 'booking_expired') {
                        $overdueText = 'Booking hết hạn';
                    } elseif ($booking['overdue_type'] === 'deposit_payment') {
                        $overdueText = (int) ($booking['waiting_deposit_review'] ?? 0) === 1
                            ? 'Chờ đối soát cọc'
                            : 'Quá hạn đặt cọc';
                    }
                ?><tr>
                    <td><strong><?= e($booking['booking_code']) ?></strong></td><td><?= e($booking['customer_name']) ?></td><td><?= e($booking['tour_name'] ?? '—') ?></td>
                    <td><?= e($overdueText) ?></td>
                    <td><?= e(staff_datetime($booking['overdue_at'])) ?></td><td><span class="staff-status status-<?= e(staff_status_class($booking['status'])) ?>"><?= e(staff_booking_status_label($booking['status'])) ?></span></td>
                    <td><span class="staff-status status-<?= e(staff_status_class($booking['payment_status'])) ?>"><?= e(staff_payment_status_label($booking['payment_status'])) ?></span></td>
                    <td><a class="staff-row-link" href="<?= e(base_url('/staff/bookings/' . (int) $booking['id'])) ?>">Xem / xử lý</a></td>
                </tr><?php endforeach; ?>
            </tbody></table></div>
            <?php if ($pages > 1): ?><nav class="staff-pagination" aria-label="Phân trang đơn quá hạn">
                <?php if ($page > 1): ?><a href="<?= e(base_url('/staff/bookings/overdue') . '?' . http_build_query(['q' => $search, 'page' => $page - 1])) ?>">← Trước</a><?php else: ?><span class="disabled">← Trước</span><?php endif; ?>
                <span>Trang <?= number_format((int) $page) ?> / <?= number_format((int) $pages) ?></span>
                <?php if ($page < $pages): ?><a href="<?= e(base_url('/staff/bookings/overdue') . '?' . http_build_query(['q' => $search, 'page' => $page + 1])) ?>">Sau →</a><?php else: ?><span class="disabled">Sau →</span><?php endif; ?>
            </nav><?php endif; ?><?php endif; ?>
        </section>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
