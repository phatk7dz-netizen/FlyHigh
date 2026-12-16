<?php
$title = 'Đơn đặt tour';
$adminLayout = true;
$activePage = 'bookings';
require __DIR__ . '/../layouts/header.php';
?>
<section class="staff-shell">
    <?php require __DIR__ . '/_sidebar.php'; ?>
    <div class="staff-content">
        <div class="staff-topbar">
            <div><p class="staff-eyebrow">Quản lý khách hàng</p><h1>Đơn đặt tour</h1><p>Theo dõi và tra cứu đơn đặt tour.</p></div>
        </div>
        <section class="staff-panel">
            <form method="get" action="<?= e(base_url('/admin/bookings')) ?>" class="staff-filter-form">
                <label class="staff-search-field">Tìm mã đơn hoặc khách
                    <input name="q" value="<?= e($q) ?>" placeholder="Mã đơn, tên hoặc email">
                </label>
                <label class="staff-status-field">Trạng thái
                    <select name="status">
                        <option value="">Tất cả</option>
                        <?php foreach (['pending' => 'Chờ xử lý', 'confirmed' => 'Đã xác nhận', 'cancelled' => 'Đã hủy', 'completed' => 'Hoàn tất', 'expired' => 'Đã hết hạn'] as $key => $label): ?>
                            <option value="<?= e($key) ?>" <?= $status === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit">Lọc đơn</button>
                <a class="staff-reset-link" href="<?= e(base_url('/admin/bookings')) ?>">Xóa lọc</a>
            </form>
            <div class="staff-table-wrap">
                <table class="staff-table">
                    <thead><tr><th>Mã đơn</th><th>Khách hàng</th><th>Liên hệ</th><th>Trạng thái</th><th>Thanh toán</th><th>Tổng tiền</th><th>Ngày đặt</th></tr></thead>
                    <tbody>
                        <?php foreach ($bookings as $booking): ?>
                            <tr>
                                <td><a class="staff-row-link" href="<?= e(base_url('/admin/bookings/' . (int) $booking['id'])) ?>"><strong><?= e($booking['booking_code']) ?></strong></a></td>
                                <td><?= e($booking['contact_name']) ?></td>
                                <td><?= e($booking['contact_email']) ?><br><?= e($booking['contact_phone']) ?></td>
                                <td><span class="staff-status status-<?= e($booking['status']) ?>"><?= e(status_label($booking['status'])) ?></span></td>
                                <td><span class="staff-status status-<?= e($booking['payment_status']) ?>"><?= e(status_label($booking['payment_status'])) ?></span></td>
                                <td><?= number_format((float) $booking['total_amount'], 0, ',', '.') ?> đ</td>
                                <td><?= e($booking['created_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$bookings): ?><tr><td colspan="7" class="staff-empty">Không tìm thấy đơn đặt phù hợp.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
            <p class="staff-results-caption">Hiển thị tối đa 200 đơn gần nhất.</p>
        </section>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
