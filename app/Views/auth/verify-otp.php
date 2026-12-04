<?php $title = 'Xác minh email'; require __DIR__ . '/../layouts/header.php'; ?>
<section class="otp-card" aria-labelledby="otp-title">
    <h1 id="otp-title">Xác minh email</h1>
    <?php if ($message = flash('error')): ?><p class="otp-message otp-message-error" role="alert"><?= e($message) ?></p><?php endif; ?>
    <?php if ($message = flash('success')): ?><p class="otp-message otp-message-success" role="status"><?= e($message) ?></p><?php endif; ?>
    <p class="otp-description">Mã OTP đã được gửi đến <strong><?= e($email) ?></strong>. Mã có hiệu lực trong 5 phút.</p>

    <p class="otp-attempts" aria-live="polite">Số lần nhập còn lại: <strong><?= (int) $attemptsRemaining ?>/5</strong></p>
    <?php if ($isExpired): ?>
        <p class="otp-state-message" role="status">Mã OTP đã hết hạn. Hãy gửi mã mới để tiếp tục.</p>
    <?php elseif ($isLocked): ?>
        <p class="otp-state-message" role="alert">Bạn đã nhập sai OTP quá 5 lần. Vui lòng yêu cầu mã mới.</p>
    <?php else: ?>
        <form class="otp-form" method="post" action="<?= e(base_url('/register/verify')) ?>">
            <?= csrf_field() ?>
            <label class="visually-hidden" for="registration-otp">Mã OTP gồm 6 chữ số</label>
            <input id="registration-otp" name="otp" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="Nhập mã 6 chữ số" data-otp-input required>
            <button type="submit">Xác nhận</button>
        </form>
    <?php endif; ?>

    <div class="otp-resend">
        <p data-resend-label aria-live="polite"><?= $resendAfter > 0 ? 'Gửi lại mã sau ' . sprintf('%02d:%02d', intdiv((int) $resendAfter, 60), (int) $resendAfter % 60) : 'Bạn có thể gửi mã mới.' ?></p>
        <form method="post" action="<?= e(base_url('/register/resend-otp')) ?>" data-resend-form data-resend-seconds="<?= (int) $resendAfter ?>">
            <?= csrf_field() ?>
            <button type="submit" data-resend-button <?= $resendAfter > 0 ? 'disabled' : '' ?>>Gửi lại mã</button>
        </form>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
