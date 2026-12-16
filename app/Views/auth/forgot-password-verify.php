<?php $title = 'Xác minh đặt lại mật khẩu'; $clientLayout = true; require __DIR__ . '/../layouts/header.php'; ?>
<section class="client-container client-section client-challenge" aria-labelledby="reset-otp-title">
    <h1 id="reset-otp-title">Nhập mã xác minh</h1>
    <?php if ($message = flash('info')): ?><p class="notice" role="status"><?= e($message) ?></p><?php endif; ?>
    <?php if ($email !== ''): ?><p>Kiểm tra hộp thư <strong><?= e($email) ?></strong>. Mã có hiệu lực trong 5 phút.</p><?php endif; ?>
    <form class="client-form" method="post" action="<?= e(base_url('/forgot-password/verify')) ?>">
        <?= csrf_field() ?>
        <label for="password-reset-otp">Mã OTP gồm 6 chữ số</label>
        <input class="client-otp-input" id="password-reset-otp" name="otp" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="000000" data-required aria-required="true">
        <?= form_field_error('otp', '/forgot-password/verify') ?>
        <button class="client-btn" type="submit">Xác minh mã</button>
    </form>
    <?php $otpFlow = '/forgot-password'; require __DIR__ . '/resend-otp.php'; ?>
    <p><a class="client-help-link" href="<?= e(base_url('/login')) ?>">Quay lại đăng nhập</a></p>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
