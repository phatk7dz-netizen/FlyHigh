<?php $title = 'Đặt mật khẩu mới'; require __DIR__ . '/../layouts/header.php'; ?>
<section class="auth-card auth-reset-card" aria-labelledby="new-password-title">
    <h1 id="new-password-title">Đặt mật khẩu mới</h1>
    <?php if ($message = flash('error')): ?><p class="auth-message auth-message-error" role="alert"><?= e($message) ?></p><?php endif; ?>
    <p class="auth-reset-description">Tạo mật khẩu mới có ít nhất 8 ký tự cho tài khoản FlyHigh của bạn.</p>
    <form class="auth-form" method="post" action="<?= e(base_url('/forgot-password/reset')) ?>">
        <?= csrf_field() ?>
        <label for="new-password">Mật khẩu mới</label>
        <input id="new-password" name="password" type="password" autocomplete="new-password" minlength="8" required>
        <label for="confirm-new-password">Xác nhận mật khẩu mới</label>
        <input id="confirm-new-password" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required>
        <button type="submit" data-loading-label="Đang cập nhật...">Đặt lại mật khẩu</button>
    </form>
    <p class="auth-switch"><a href="<?= e(base_url('/login')) ?>">Quay lại đăng nhập</a></p>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
