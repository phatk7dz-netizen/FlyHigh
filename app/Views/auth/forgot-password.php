<?php $title = 'Quên mật khẩu'; require __DIR__ . '/../layouts/header.php'; ?>
<section class="auth-card auth-reset-card" aria-labelledby="forgot-password-title">
    <h1 id="forgot-password-title">Quên mật khẩu?</h1>
    <?php if ($message = flash('error')): ?><p class="auth-message auth-message-error" role="alert"><?= e($message) ?></p><?php endif; ?>
    <?php if ($message = flash('info')): ?><p class="auth-message auth-message-info" role="status"><?= e($message) ?></p><?php endif; ?>
    <p class="auth-reset-description">Nhập email tài khoản. Nếu địa chỉ đủ điều kiện, FlyHigh sẽ xử lý yêu cầu xác minh. Nếu bạn không nhận được mã, có thể thử gửi lại sau thời gian chờ.</p>
    <form class="auth-form" method="post" action="<?= e(base_url('/forgot-password')) ?>">
        <?= csrf_field() ?>
        <label for="reset-email">Email</label>
        <input id="reset-email" name="email" type="email" maxlength="190" autocomplete="email" placeholder="Email" required>
        <button type="submit" data-loading-label="Đang gửi mã...">Gửi mã xác minh</button>
    </form>
    <p class="auth-switch"><a href="<?= e(base_url('/login')) ?>">Quay lại đăng nhập</a></p>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
