<?php $pageTitle = 'Xác thực email'; require __DIR__ . '/../layouts/header.php'; ?>
<section class="auth-page">
    <div class="auth-shell auth-shell-verify">
        <div class="auth-visual"><span class="brand-mark">F</span><p class="auth-visual-kicker">BẢO MẬT TÀI KHOẢN</p><h2>Xác nhận để bắt đầu hành trình.</h2><p>Chỉ còn một bước nữa để hoàn tất tài khoản FlyHigh của bạn.</p><div class="auth-visual-line"></div><span>Mã xác thực có hiệu lực trong <?= (int) ($otpLifetimeMinutes ?? 5) ?> phút</span></div>
        <div class="auth-card">
        <div class="auth-card-intro"><p class="auth-kicker">BƯỚC CUỐI CÙNG</p><h1>Xác thực email</h1><p>Nhập mã xác minh đã gửi đến <strong><?= $escape($email) ?></strong>.</p></div>
        <?php if ($notice): ?><p role="status"><?= $escape($notice) ?></p><?php endif; ?>
        <?php if ($error): ?><p role="alert"><?= $escape($error) ?></p><?php endif; ?>
        <div class="otp-attempts" role="status"><strong><?= 5 - (int)($otpAttempts ?? 0) ?></strong> lần nhập còn lại <span>· tối đa 5 lần cho mỗi mã</span></div>
        <?php if (!empty($expiresAt)): ?><p class="otp-countdown" data-otp-countdown data-expires-at="<?= e($expiresAt) ?>"></p><?php endif; ?>
        <form method="post" action="<?= $url('/verify-email') ?>">
            <input type="hidden" name="csrf" value="<?= $escape(AuthController::token()) ?>">
            <label>Mã xác thực<input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus <?= ((int)($otpAttempts ?? 0) >= 5) ? 'disabled' : '' ?>></label>
            <button class="btn primary auth-submit" type="submit" <?= ((int)($otpAttempts ?? 0) >= 5) ? 'disabled' : '' ?>>Xác nhận email <span aria-hidden="true">→</span></button>
            <button class="btn outline" name="action" value="resend" formnovalidate type="submit">Gửi lại mã</button>
        </form>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
