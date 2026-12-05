<?php $title = 'Xác minh đặt lại mật khẩu'; require __DIR__ . '/../layouts/header.php'; ?>
<section class="auth-card auth-reset-card" aria-labelledby="reset-otp-title">
    <h1 id="reset-otp-title">Nhập mã xác minh</h1>
    <?php if ($message = flash('error')): ?><p class="auth-message auth-message-error" role="alert"><?= e($message) ?></p><?php endif; ?>
    <?php if ($message = flash('info')): ?><p class="auth-message auth-message-info" role="status"><?= e($message) ?></p><?php endif; ?>
    <?php if ($email !== ''): ?><p class="auth-reset-description">Nếu email này thuộc tài khoản đủ điều kiện, mã gồm 6 chữ số có thể được gửi đến <strong><?= e($email) ?></strong> và có hiệu lực trong 5 phút. Nếu chưa nhận được mã, hãy gửi lại sau khi bộ đếm kết thúc.</p><?php else: ?><p class="auth-reset-description">Nếu địa chỉ đã nhập thuộc tài khoản đủ điều kiện, mã xác minh có thể được gửi. Nếu chưa nhận được mã, hãy yêu cầu gửi lại sau khi bộ đếm kết thúc.</p><?php endif; ?>
    <form class="auth-form" method="post" action="<?= e(base_url('/forgot-password/verify')) ?>">
        <?= csrf_field() ?>
        <label class="visually-hidden" for="password-reset-otp">Mã OTP gồm 6 chữ số</label>
        <input id="password-reset-otp" name="otp" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="Nhập mã 6 chữ số" data-otp-input required>
        <button type="submit" data-loading-label="Đang xác minh...">Xác minh mã</button>
    </form>
    <div class="auth-reset-resend">
        <p data-resend-label aria-live="polite"><?= $resendAfter > 0 ? 'Gửi lại mã sau ' . sprintf('%02d:%02d', intdiv((int) $resendAfter, 60), (int) $resendAfter % 60) : 'Bạn có thể yêu cầu gửi mã mới.' ?></p>
        <form method="post" action="<?= e(base_url('/forgot-password/resend-otp')) ?>" data-resend-form data-resend-seconds="<?= (int) $resendAfter ?>">
            <?= csrf_field() ?>
            <button type="submit" data-resend-button data-loading-label="Đang gửi mã..." <?= $resendAfter > 0 ? 'disabled' : '' ?>>Gửi lại mã</button>
        </form>
    </div>
    <p class="auth-switch"><a href="<?= e(base_url('/login')) ?>">Quay lại đăng nhập</a></p>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
