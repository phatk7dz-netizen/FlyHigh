<?php $title = 'Không tìm thấy đơn'; $activePage = 'bookings'; $staffLayout = true; require __DIR__ . '/../layouts/header.php'; ?>
<section class="staff-shell"><?php require __DIR__ . '/_sidebar.php'; ?><div class="staff-content"><div class="staff-error-card"><p class="staff-eyebrow">404</p><h1>Không tìm thấy đơn đặt tour</h1><p>Đơn có thể đã bị xóa hoặc đường dẫn không chính xác.</p><a class="staff-primary-link" href="<?= e(base_url('/staff/bookings')) ?>">Quay lại danh sách đơn</a></div></div></section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
