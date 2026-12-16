<?php $title = 'Xác minh email'; $clientLayout = true; require __DIR__ . '/../layouts/header.php'; ?>
<section class="client-container client-section client-challenge" aria-labelledby="otp-title">
    <h1 id="otp-title">Xác minh email</h1>
    <p>Kiểm tra hộp thư <strong><?= e($email) ?></strong> để lấy mã. Mỗi mã có hiệu lực trong 5 phút.</p>

    <p>Số lần nhập còn lại: <strong><?= (int) $attemptsRemaining ?>/5</strong></p>
    <?php if ($isExpired): ?>
        <p class="client-empty" role="status">Mã OTP đã hết hạn. Hãy gửi mã mới để tiếp tục.</p>
    <?php elseif ($isLocked): ?>
        <p class="notice error" role="alert">Bạn đã dùng hết 5 lần nhập. Vui lòng yêu cầu mã mới.</p>
    <?php else: ?>
        <form class="client-form" method="post" action="<?= e(base_url('/register/verify')) ?>">
            <?= csrf_field() ?>
            <label for="registration-otp">Mã OTP gồm 6 chữ số</label>
            <input class="client-otp-input" id="registration-otp" name="otp" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="000000" data-required aria-required="true">
            <?= form_field_error('otp', '/register/verify') ?>
            <button class="client-btn" type="submit">Xác nhận</button>
        </form>
    <?php endif; ?>

    <?php $otpFlow = '/register'; require __DIR__ . '/resend-otp.php'; ?>
    <p><a class="client-help-link" href="<?= e(base_url('/register')) ?>">Đổi email đăng ký</a></p>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
