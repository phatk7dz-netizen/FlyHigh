<?php $title = 'Đăng nhập nhân viên'; $staffLayout = true; require __DIR__ . '/../layouts/header.php'; ?>
<section class="staff-login-shell">
    <div class="staff-login-card">
        <p class="staff-eyebrow">FlyHigh · Khu vực nội bộ</p>
        <h1>Đăng nhập nhân viên</h1>
        <p class="staff-login-intro">Dùng tài khoản nhân viên đã được cấp để quản lý đơn đặt tour.</p>
        <?php if ($message = flash('error')): ?><p class="alert alert-error" role="alert"><?= e($message) ?></p><?php endif; ?>
        <?php if ($message = flash('success')): ?><p class="alert alert-success" role="status"><?= e($message) ?></p><?php endif; ?>
        <form class="staff-login-form" method="post" action="<?= e(base_url('/staff/login')) ?>">
            <?= csrf_field() ?>
            <label for="staff-email">Email</label>
            <input id="staff-email" name="email" type="email" autocomplete="username" value="<?= e($email ?? '') ?>" placeholder="staff@example.com" required>
            <label for="staff-password">Mật khẩu</label>
            <input id="staff-password" name="password" type="password" autocomplete="current-password" placeholder="Nhập mật khẩu" required>
            <button type="submit">Đăng nhập</button>
        </form>
        <a class="staff-login-home" href="<?= e(base_url('/')) ?>">← Quay về trang chủ</a>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
