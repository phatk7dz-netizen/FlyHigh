<?php
$title = 'Chi tiết tour';
require __DIR__ . '/../layouts/header.php';
$role = strtolower((string) ($currentUser['role'] ?? ''));
?>
<h1><?= e($tour['name'] ?? $tour['title'] ?? 'Tour') ?></h1>
<p><?= nl2br(e($tour['description'] ?? '')) ?></p>
<?php if (!empty($tour['price'])): ?><p><?= e($tour['price']) ?></p><?php endif; ?>
<?php if ($currentUser === null): ?>
    <a class="button" href="<?= e(base_url('/login')) ?>">Đăng nhập để đặt tour</a>
<?php elseif ($role === 'admin'): ?>
    <p>Bạn đã đăng nhập bằng tài khoản Admin. Tài khoản quản trị không đặt tour; hãy dùng tài khoản khách hàng để đặt tour.</p>
    <a class="button" href="<?= e(base_url('/admin/dashboard')) ?>">Về Dashboard Admin</a>
<?php elseif (in_array($role, ['staff', 'employee'], true)): ?>
    <p>Bạn đã đăng nhập bằng tài khoản nhân viên. Hãy dùng tài khoản khách hàng để đặt tour.</p>
    <a class="button" href="<?= e(base_url('/staff/dashboard')) ?>">Về trang nhân viên</a>
<?php else: ?>
    <p>Bạn đã đăng nhập. Liên hệ quản trị viên nếu cần hỗ trợ đặt tour.</p>
<?php endif; ?>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
