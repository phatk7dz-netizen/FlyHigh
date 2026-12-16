<?php $pageTitle = 'Xác minh đặt lại mật khẩu'; require __DIR__ . '/../layouts/header.php'; ?>
<section class="auth-page">
    <div class="auth-shell auth-shell-verify">
        <div class="auth-visual"><span class="brand-mark">F</span><p class="auth-visual-kicker">BẢO MẬT TÀI KHOẢN</p><h2>Xác minh yêu cầu.</h2><p>Nhập mã dùng một lần để tiếp tục đặt lại mật khẩu.</p><div class="auth-visual-line"></div><span>Mã có hiệu lực trong 10 phút · tối đa 5 lần nhập</span></div>
        <div class="auth-card">
            <div class="auth-card-intro"><p class="auth-kicker">BƯỚC 1 / 2</p><h1>Nhập mã xác minh</h1><p>Nếu email thuộc tài khoản đủ điều kiện, mã sẽ được gửi đến hộp thư của tài khoản.</p></div>
            <?php if (!empty($notice)): ?><p role="status"><?= $escape($notice) ?></p><?php endif; ?>
            <?php if (!empty($error)): ?><p role="alert"><?= $escape($error) ?></p><?php endif; ?>
            <p class="form-help">Mã có hiệu lực trong 10 phút và chỉ dùng một lần.</p>
            <form method="post" action="<?= $url('/forgot-password/verify') ?>">
                <input type="hidden" name="csrf" value="<?= $escape(AuthController::token()) ?>">
                <label>Mã xác minh<input name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus <?= ((int) ($attempts ?? 0) >= 5) ? 'disabled' : '' ?>></label>
                <button class="btn primary auth-submit" type="submit" <?= ((int) ($attempts ?? 0) >= 5) ? 'disabled' : '' ?>>Xác minh mã <span aria-hidden="true">→</span></button>
            </form>
            <form method="post" action="<?= $url('/forgot-password/verify') ?>">
                <input type="hidden" name="csrf" value="<?= $escape(AuthController::token()) ?>">
                <?php
                    $resendSeconds = max(0, (int) ($flow['resend_available_at'] ?? 0) - time());
                    $sendLimitReached = (int) ($flow['sends'] ?? 0) >= 5;
                ?>
                <button class="btn outline auth-submit" name="action" value="resend" type="submit"
                    data-resend-cooldown data-resend-seconds="<?= $resendSeconds ?>" data-resend-label="Gửi lại mã"
                    data-send-limit-reached="<?= $sendLimitReached ? 'true' : 'false' ?>"
                    <?= ($resendSeconds > 0 || $sendLimitReached) ? 'disabled' : '' ?>><?= $resendSeconds > 0 ? 'Gửi lại mã sau ' . $resendSeconds . ' giây' : 'Gửi lại mã' ?></button>
            </form>
            <p class="auth-switch"><a href="<?= $url('/forgot-password') ?>">Bắt đầu lại</a></p>
        </div>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
