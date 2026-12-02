<?php $title = 'Đăng nhập'; require __DIR__ . '/../layouts/header.php'; ?>
<section class="auth-shell">
    <div class="auth-card">
        <p class="auth-kicker">Chào mừng trở lại</p>
        <h1>Đăng nhập</h1>
        <?php if ($message = flash('error')): ?><p class="alert alert-error"><?= e($message) ?></p><?php endif; ?>
        <?php if ($message = flash('success')): ?><p class="alert alert-success"><?= e($message) ?></p><?php endif; ?>
        <form class="auth-form" method="post" action="<?= e(base_url('/login')) ?>">
            <?= csrf_field() ?>
            <label for="login-email">Email</label>
            <input id="login-email" name="email" type="email" autocomplete="email" placeholder="name@example.com" required>
            <label for="login-password">Mật khẩu</label>
            <input id="login-password" name="password" type="password" autocomplete="current-password" placeholder="Nhập mật khẩu" required>
            <button type="submit">Đăng nhập</button>
        </form>
        <p class="auth-switch">Chưa có tài khoản? <a href="<?= e(base_url('/register')) ?>">Tạo tài khoản</a></p>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
