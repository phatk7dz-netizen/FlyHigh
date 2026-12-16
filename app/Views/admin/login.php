<?php
$title = 'Đăng nhập quản trị';
$adminLayout = true;
require __DIR__ . '/../layouts/header.php';
?>
<section class="staff-login-shell" aria-labelledby="admin-login-title">
    <div class="staff-login-card">
        <h1 id="admin-login-title">Đăng nhập quản trị</h1>
        <form class="staff-login-form" method="post" action="<?= e(base_url('/admin/login')) ?>">
            <?= csrf_field() ?>
            <label for="admin-email">Email</label>
            <input id="admin-email" name="email" type="email" maxlength="190" autocomplete="username" value="<?= e(form_old('email', '/admin/login')) ?>" data-required aria-required="true">
            <?= form_field_error('email', '/admin/login') ?>
            <label for="admin-password">Mật khẩu</label>
            <input id="admin-password" name="password" type="password" autocomplete="current-password" data-required aria-required="true">
            <?= form_field_error('password', '/admin/login') ?>
            <button type="submit">Đăng nhập</button>
        </form>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
