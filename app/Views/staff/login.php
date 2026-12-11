<?php
$title = 'Đăng nhập nhân viên';
require __DIR__ . '/../layouts/header.php';
?>
<section class="staff-login-shell" aria-labelledby="staff-login-title">
    <div class="staff-login-card">
        <h1 id="staff-login-title">Đăng nhập nhân viên</h1>
        <form class="staff-login-form" method="post" action="<?= e(base_url('/staff/login')) ?>">
            <?= csrf_field() ?>
            <label for="staff-email">Email</label>
            <input id="staff-email" name="email" type="email" autocomplete="username" value="<?= e($email ?? '') ?>" required>
            <label for="staff-password">Mật khẩu</label>
            <input id="staff-password" name="password" type="password" autocomplete="current-password" required>
            <button type="submit">Đăng nhập</button>
        </form>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
