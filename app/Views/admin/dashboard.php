<?php
$title = 'Bảng điều khiển';
require __DIR__ . '/../layouts/header.php';
?>
<section class="admin-shell admin-dashboard">
    <aside class="admin-sidebar">
        <div>
            <p class="admin-brand">FlyHigh</p>
            <p class="admin-role">Quản trị viên</p>
        </div>
        <nav class="admin-nav" aria-label="Điều hướng quản trị">
            <a class="active" href="<?= e(base_url('/admin/dashboard')) ?>">Tổng quan</a>
            <a href="<?= e(base_url('/admin/categories')) ?>">Danh mục</a>
            <a href="<?= e(base_url('/admin/destinations')) ?>">Điểm đến</a>
            <a href="<?= e(base_url('/admin/tours')) ?>">Quản lý tour</a>
            <a href="<?= e(base_url('/admin/itineraries')) ?>">Lịch trình</a>
            <a href="<?= e(base_url('/admin/images')) ?>">Ảnh tour</a>
            <a href="<?= e(base_url('/admin/departures')) ?>">Lịch khởi hành &amp; giá tour</a>
            <a href="<?= e(base_url('/admin/customers')) ?>">Khách hàng</a>
            <a href="<?= e(base_url('/tours')) ?>">Xem tour</a>
            <a href="<?= e(base_url('/admin/bookings')) ?>">Đơn đặt</a>
        </nav>
    </aside>

    <div class="admin-main admin-content">
        <header class="admin-topbar">
            <div>
                <p class="admin-eyebrow">Bảng điều khiển</p>
                <h1>Xin chào, <?= e($_SESSION['user']['name'] ?? 'Quản trị viên') ?></h1>
            </div>
        </header>

        <section class="admin-stats" aria-label="Thống kê tổng quan">
            <article>
                <p>Người dùng</p>
                <strong><?= number_format((int) $stats['users']) ?></strong>
                <span>Tài khoản đã đăng ký</span>
            </article>
            <article>
                <p>Tour</p>
                <strong><?= number_format((int) $stats['tours']) ?></strong>
                <span>Tour trong hệ thống</span>
            </article>
            <article>
                <p>Đơn đặt</p>
                <strong><?= number_format((int) $stats['bookings']) ?></strong>
                <span>Tổng đơn đặt tour</span>
            </article>
            <article>
                <p>Doanh thu</p>
                <strong><?= number_format((float) $stats['revenue'], 0, ',', '.') ?> đ</strong>
                <span>Đơn đã thanh toán</span>
            </article>
        </section>

        <section class="admin-grid">
            <article class="admin-panel">
                <div class="admin-panel-heading">
                    <h2>Đơn đặt gần đây</h2>
                    <a href="<?= e(base_url('/admin/bookings')) ?>">Xem tất cả</a>
                </div>
                <?php if ($recentBookings === []): ?>
                    <p class="admin-empty">Chưa có đơn đặt nào.</p>
                <?php else: ?>
                    <div class="admin-table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Mã đơn</th>
                                    <th>Khách hàng</th>
                                    <th>Trạng thái</th>
                                    <th>Tổng tiền</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentBookings as $booking): ?>
                                    <tr>
                                        <td><?= e($booking['booking_code']) ?></td>
                                        <td><?= e($booking['full_name'] ?? 'Không rõ') ?></td>
                                        <td><span class="status status-<?= e(strtolower((string) $booking['status'])) ?>"><?= e($booking['status']) ?></span></td>
                                        <td><?= number_format((float) $booking['total_amount'], 0, ',', '.') ?> đ</td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </article>

            <article class="admin-panel">
                <div class="admin-panel-heading">
                    <h2>Người dùng mới</h2>
                </div>
                <?php if ($recentUsers === []): ?>
                    <p class="admin-empty">Chưa có người dùng mới.</p>
                <?php else: ?>
                    <ul class="admin-user-list">
                        <?php foreach ($recentUsers as $user): ?>
                            <li>
                                <span class="admin-avatar"><?= e(mb_substr((string) $user['full_name'], 0, 1, 'UTF-8')) ?></span>
                                <div>
                                    <strong><?= e($user['full_name']) ?></strong>
                                    <p><?= e($user['email']) ?></p>
                                </div>
                                <span class="admin-user-role"><?= e($user['role']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </article>
        </section>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
