<aside class="staff-sidebar admin-sidebar">
    <div class="staff-sidebar-heading">
        <a class="staff-brand" href="<?= e(base_url('/admin/dashboard')) ?>">FlyHigh <span>Quản trị</span></a>
        <button class="staff-sidebar-toggle" type="button" aria-controls="admin-navigation" aria-label="Thu gọn điều hướng" aria-expanded="true" data-staff-sidebar-toggle>‹</button>
    </div>
    <nav class="staff-nav" id="admin-navigation" aria-label="Điều hướng quản trị">
        <p class="staff-nav-group-title">Tổng quan</p>
        <a class="<?= ($activePage ?? '') === 'dashboard' ? 'active' : '' ?>"<?= ($activePage ?? '') === 'dashboard' ? ' aria-current="page"' : '' ?> href="<?= e(base_url('/admin/dashboard')) ?>"><span class="staff-nav-icon">⌂</span><span class="staff-nav-label">Bảng điều khiển</span></a>

        <p class="staff-nav-group-title">Nội dung tour</p>
        <a class="<?= ($activePage ?? '') === 'categories' ? 'active' : '' ?>" href="<?= e(base_url('/admin/categories')) ?>"><span class="staff-nav-icon">▤</span><span class="staff-nav-label">Danh mục</span></a>
        <a class="<?= ($activePage ?? '') === 'destinations' ? 'active' : '' ?>" href="<?= e(base_url('/admin/destinations')) ?>"><span class="staff-nav-icon">⌖</span><span class="staff-nav-label">Điểm đến</span></a>
        <a class="<?= ($activePage ?? '') === 'tours' ? 'active' : '' ?>" href="<?= e(base_url('/admin/tours')) ?>"><span class="staff-nav-icon">✈</span><span class="staff-nav-label">Quản lý tour</span></a>
        <a class="<?= ($activePage ?? '') === 'itineraries' ? 'active' : '' ?>" href="<?= e(base_url('/admin/itineraries')) ?>"><span class="staff-nav-icon">☷</span><span class="staff-nav-label">Lịch trình</span></a>
        <a class="<?= ($activePage ?? '') === 'images' ? 'active' : '' ?>" href="<?= e(base_url('/admin/images')) ?>"><span class="staff-nav-icon">▧</span><span class="staff-nav-label">Ảnh tour</span></a>
        <a class="<?= ($activePage ?? '') === 'departures' ? 'active' : '' ?>" href="<?= e(base_url('/admin/departures')) ?>"><span class="staff-nav-icon">◷</span><span class="staff-nav-label">Lịch khởi hành &amp; giá</span></a>

        <p class="staff-nav-group-title">Khách hàng &amp; đơn hàng</p>
        <a class="<?= ($activePage ?? '') === 'customers' ? 'active' : '' ?>" href="<?= e(base_url('/admin/customers')) ?>"><span class="staff-nav-icon">♙</span><span class="staff-nav-label">Khách hàng</span></a>
        <a class="<?= ($activePage ?? '') === 'bookings' ? 'active' : '' ?>" href="<?= e(base_url('/admin/bookings')) ?>"><span class="staff-nav-icon">▣</span><span class="staff-nav-label">Đơn đặt</span></a>

        <p class="staff-nav-group-title">Quản trị hệ thống</p>
        <a class="<?= ($activePage ?? '') === 'staff' ? 'active' : '' ?>" href="<?= e(base_url('/admin/manage/staff')) ?>"><span class="staff-nav-icon">♙</span><span class="staff-nav-label">Nhân viên</span></a>
        <a class="<?= ($activePage ?? '') === 'policies' ? 'active' : '' ?>" href="<?= e(base_url('/admin/manage/policies')) ?>"><span class="staff-nav-icon">§</span><span class="staff-nav-label">Chính sách hủy tour</span></a>
        <a class="<?= ($activePage ?? '') === 'refunds' ? 'active' : '' ?>" href="<?= e(base_url('/admin/manage/refunds')) ?>"><span class="staff-nav-icon">↩</span><span class="staff-nav-label">Phê duyệt hoàn tiền</span></a>
        <a class="<?= ($activePage ?? '') === 'posts' ? 'active' : '' ?>" href="<?= e(base_url('/admin/manage/posts')) ?>"><span class="staff-nav-icon">▤</span><span class="staff-nav-label">Bài viết</span></a>
        <a class="<?= ($activePage ?? '') === 'reviews' ? 'active' : '' ?>" href="<?= e(base_url('/admin/manage/reviews')) ?>"><span class="staff-nav-icon">☆</span><span class="staff-nav-label">Đánh giá</span></a>
        <a class="<?= ($activePage ?? '') === 'settings' ? 'active' : '' ?>" href="<?= e(base_url('/admin/manage/settings')) ?>"><span class="staff-nav-icon">⚙</span><span class="staff-nav-label">Cấu hình hệ thống</span></a>
    </nav>
    <div class="staff-sidebar-bottom">
        <div class="staff-user-chip">
            <span class="staff-avatar"><?= e(function_exists('mb_substr') ? mb_substr((string) ($_SESSION['user']['name'] ?? 'A'), 0, 1, 'UTF-8') : substr((string) ($_SESSION['user']['name'] ?? 'A'), 0, 1)) ?></span>
            <span class="staff-user-label"><strong><?= e($_SESSION['user']['name'] ?? 'Quản trị viên') ?></strong><small>Quản trị viên</small></span>
        </div>
        <form method="post" action="<?= e(base_url('/admin/logout')) ?>">
            <?= csrf_field() ?>
            <button class="staff-logout" type="submit"><span class="staff-nav-icon">↪</span><span class="staff-nav-label">Đăng xuất</span></button>
        </form>
    </div>
</aside>
