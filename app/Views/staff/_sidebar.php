<aside class="staff-sidebar">
    <div class="staff-sidebar-heading">
        <a class="staff-brand" href="<?= e(base_url('/staff/dashboard')) ?>">FlyHigh <span>STAFF</span></a>
        <button class="staff-sidebar-toggle" type="button" aria-controls="staff-navigation" aria-label="Thu gọn điều hướng" aria-expanded="true" data-staff-sidebar-toggle>‹</button>
    </div>
    <nav class="staff-nav" id="staff-navigation" aria-label="Điều hướng nhân viên">
        <p class="staff-nav-group-title">Tổng quan</p>
        <a class="<?= ($activePage ?? '') === 'dashboard' ? 'active' : '' ?>" href="<?= e(base_url('/staff/dashboard')) ?>"><span class="staff-nav-icon">⌂</span><span class="staff-nav-label">Bảng điều khiển</span></a>

        <p class="staff-nav-group-title">Quản lý đơn hàng</p>
        <a class="<?= ($activePage ?? '') === 'bookings' ? 'active' : '' ?>" href="<?= e(base_url('/staff/bookings')) ?>"><span class="staff-nav-icon">▤</span><span class="staff-nav-label">Danh sách đơn</span></a>
        <a class="<?= ($activePage ?? '') === 'overdue' ? 'active' : '' ?>" href="<?= e(base_url('/staff/bookings/overdue')) ?>"><span class="staff-nav-icon">◷</span><span class="staff-nav-label">Đơn quá hạn</span></a>

        <p class="staff-nav-group-title">Thanh toán</p>
        <a class="<?= ($activePage ?? '') === 'transactions' ? 'active' : '' ?>" href="<?= e(base_url('/staff/transactions')) ?>"><span class="staff-nav-icon">₫</span><span class="staff-nav-label">Giao dịch</span></a>
        <a class="<?= ($activePage ?? '') === 'no-money' ? 'active' : '' ?>" href="<?= e(base_url('/staff/transactions/no-money')) ?>"><span class="staff-nav-icon">⊘</span><span class="staff-nav-label">Chưa ghi nhận tiền</span></a>
        <a class="<?= ($activePage ?? '') === 'refunds' ? 'active' : '' ?>" href="<?= e(base_url('/staff/refunds')) ?>"><span class="staff-nav-icon">↩</span><span class="staff-nav-label">Hoàn tiền</span></a>

        <p class="staff-nav-group-title">Hủy đơn</p>
        <a class="<?= ($activePage ?? '') === 'cancellations' ? 'active' : '' ?>" href="<?= e(base_url('/staff/cancellations')) ?>"><span class="staff-nav-icon">×</span><span class="staff-nav-label">Yêu cầu hủy</span></a>

        <p class="staff-nav-group-title">Tour</p>
        <a class="<?= ($activePage ?? '') === 'departures' ? 'active' : '' ?>" href="<?= e(base_url('/staff/departures')) ?>"><span class="staff-nav-icon">✈</span><span class="staff-nav-label">Lịch khởi hành</span></a>

        <p class="staff-nav-group-title">Chăm sóc khách hàng</p>
        <a class="<?= ($activePage ?? '') === 'reports' ? 'active' : '' ?>" href="<?= e(base_url('/staff/review-reports')) ?>"><span class="staff-nav-icon">☆</span><span class="staff-nav-label">Báo cáo đánh giá</span></a>
        <a class="<?= ($activePage ?? '') === 'support' ? 'active' : '' ?>" href="<?= e(base_url('/staff/support-requests')) ?>"><span class="staff-nav-icon">✉</span><span class="staff-nav-label">Yêu cầu hỗ trợ</span></a>
    </nav>
    <div class="staff-sidebar-bottom">
        <div class="staff-user-chip">
            <span class="staff-avatar"><?= e(function_exists('mb_substr') ? mb_substr((string) ($_SESSION['user']['name'] ?? 'S'), 0, 1, 'UTF-8') : substr((string) ($_SESSION['user']['name'] ?? 'S'), 0, 1)) ?></span>
            <span class="staff-user-label"><strong><?= e($_SESSION['user']['name'] ?? 'Nhân viên') ?></strong><small>Nhân viên</small></span>
        </div>
        <form method="post" action="<?= e(base_url('/staff/logout')) ?>">
            <?= csrf_field() ?>
            <button class="staff-logout" type="submit"><span class="staff-nav-icon">↪</span><span class="staff-nav-label">Đăng xuất</span></button>
        </form>
    </div>
</aside>
