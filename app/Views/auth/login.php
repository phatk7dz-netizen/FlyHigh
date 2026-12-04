<?php $title = 'Đăng nhập'; require __DIR__ . '/../layouts/header.php'; ?>
<section class="auth-card">
    <h1>Đăng nhập</h1>
    <?php if ($message = flash('error')): ?><p class="auth-message auth-message-error" role="alert"><?= e($message) ?></p><?php endif; ?>
    <?php if ($message = flash('success')): ?><p class="auth-message auth-message-success" role="status"><?= e($message) ?></p><?php endif; ?>
    <form class="auth-form" method="post" action="<?= e(base_url('/login')) ?>">
        <?= csrf_field() ?>
        <label for="login-email">Email</label>
        <input id="login-email" name="email" type="email" autocomplete="email" placeholder="Email" required>
        <label for="login-password">Mật khẩu</label>
        <input id="login-password" name="password" type="password" autocomplete="current-password" placeholder="Mật khẩu" required>
        <p class="auth-forgot-link"><a href="<?= e(base_url('/forgot-password')) ?>">Quên mật khẩu?</a></p>
        <button type="submit">Đăng nhập</button>
    </form>
    <div class="oauth-divider"><span>HOẶC</span></div>
    <?php $googleSource = 'login'; require __DIR__ . '/google-button.php'; ?>
    <p class="auth-switch">Chưa có tài khoản? <a href="<?= e(base_url('/register')) ?>">Tạo tài khoản</a></p>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
