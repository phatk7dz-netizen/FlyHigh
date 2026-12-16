<?php
$title = 'Bảng điều khiển';
$adminLayout = true;
$activePage = 'dashboard';
require __DIR__ . '/../layouts/header.php';
$quickLinks = [
    '/admin/manage/staff' => 'Nhân viên',
    '/admin/manage/policies' => 'Chính sách hủy tour',
    '/admin/manage/refunds' => 'Phê duyệt hoàn tiền',
    '/admin/manage/posts' => 'Bài viết',
    '/admin/manage/reviews' => 'Đánh giá',
    '/admin/manage/settings' => 'Cấu hình hệ thống',
];
?>
<section class="staff-shell admin-dashboard">
    <?php require __DIR__ . '/_sidebar.php'; ?>
    <div class="staff-content dashboard-content">
        <div class="staff-topbar">
            <div><h1>Bảng điều khiển</h1><p>Xin chào, <?= e($_SESSION['user']['name'] ?? 'Quản trị viên') ?></p></div>
            <a class="staff-primary-link" href="<?= e(base_url('/admin/bookings')) ?>">Xem danh sách đơn</a>
        </div>

        <section class="admin-stats" aria-label="Thống kê tổng quan">
            <article class="staff-stat-card">
                <span class="staff-stat-icon" aria-hidden="true">♙</span>
                <p>Khách hàng</p>
                <strong><?= number_format((int) $stats['users'], 0, ',', '.') ?></strong>
            </article>
            <article class="staff-stat-card">
                <span class="staff-stat-icon confirmed" aria-hidden="true">✈</span>
                <p>Tour đang bán</p>
                <strong><?= number_format((int) $stats['tours'], 0, ',', '.') ?></strong>
            </article>
            <article class="staff-stat-card">
                <span class="staff-stat-icon" aria-hidden="true">#</span>
                <p>Đơn đặt tháng này</p>
                <strong><?= number_format((int) $stats['bookings'], 0, ',', '.') ?></strong>
            </article>
            <article class="staff-stat-card">
                <span class="staff-stat-icon pending" aria-hidden="true">…</span>
                <p>Đơn chờ xử lý</p>
                <strong><?= number_format((int) $stats['pending'], 0, ',', '.') ?></strong>
            </article>
            <article class="staff-stat-card dashboard-revenue">
                <span class="staff-stat-icon paid" aria-hidden="true">₫</span>
                <p>Doanh thu tháng này</p>
                <strong><?= e(money($stats['revenue'])) ?></strong>
                <small>Đã trừ tiền hoàn</small>
            </article>
        </section>

        <section class="admin-grid">
            <article class="staff-panel">
                <div class="staff-panel-heading">
                    <h2 id="dashboard-recent-bookings">Đơn đặt gần đây</h2>
                    <a href="<?= e(base_url('/admin/bookings')) ?>" aria-label="Xem tất cả đơn đặt">Xem tất cả</a>
                </div>
                <?php if ($recentBookings === []): ?>
                    <p class="dashboard-empty">Chưa có đơn đặt nào.</p>
                <?php else: ?>
                    <div class="staff-table-wrap admin-table-wrap" role="region" aria-labelledby="dashboard-recent-bookings" tabindex="0">
                        <table class="staff-table dashboard-booking-table" role="table" aria-labelledby="dashboard-recent-bookings">
                            <thead role="rowgroup">
                                <tr role="row">
                                    <th scope="col" role="columnheader">Mã đơn</th>
                                    <th scope="col" role="columnheader">Khách hàng</th>
                                    <th scope="col" role="columnheader">Trạng thái</th>
                                    <th scope="col" role="columnheader">Tổng tiền</th>
                                </tr>
                            </thead>
                            <tbody role="rowgroup">
                                <?php foreach ($recentBookings as $booking): ?>
                                    <tr role="row">
                                        <td role="cell"><a class="staff-row-link" href="<?= e(base_url('/admin/bookings/' . (int) $booking['id'])) ?>"><?= e($booking['booking_code']) ?></a></td>
                                        <td role="cell"><?= e($booking['full_name'] ?? 'Không rõ') ?></td>
                                        <td role="cell"><span class="staff-status status-<?= e(strtolower((string) $booking['status'])) ?>"><?= e(status_label($booking['status'])) ?></span></td>
                                        <td role="cell"><?= e(money($booking['total_amount'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </article>

            <article class="staff-panel">
                <div class="staff-panel-heading">
                    <h2>Người dùng mới</h2>
                </div>
                <?php if ($recentUsers === []): ?>
                    <p class="dashboard-empty">Chưa có người dùng mới.</p>
                <?php else: ?>
                    <ul class="admin-user-list">
                        <?php foreach ($recentUsers as $user): ?>
                            <li>
                                <span class="admin-avatar" aria-hidden="true"><?= e(mb_substr((string) $user['full_name'], 0, 1, 'UTF-8')) ?></span>
                                <div>
                                    <strong><?= e($user['full_name']) ?></strong>
                                    <p><?= e($user['email']) ?></p>
                                </div>
                                <span class="admin-user-role"><?= e(role_label($user['role'])) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </article>
        </section>

        <section class="staff-panel staff-queue-panel" aria-labelledby="dashboard-shortcuts-title">
            <div class="staff-panel-heading"><h2 id="dashboard-shortcuts-title">Truy cập nhanh</h2></div>
            <div class="staff-queue-grid">
                <?php foreach ($quickLinks as $path => $label): ?>
                    <a href="<?= e(base_url($path)) ?>"><span><?= e($label) ?></span><span aria-hidden="true">›</span></a>
                <?php endforeach; ?>
            </div>
        </section>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
