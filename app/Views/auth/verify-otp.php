<?php $title = 'Xác minh email'; require __DIR__ . '/../layouts/header.php'; ?>
<section class="auth-shell">
    <div class="auth-card">
        <p class="auth-kicker">Kiểm tra email</p>
        <h1>Xác minh tài khoản</h1>
        <?php if ($message = flash('error')): ?><p class="alert alert-error"><?= e($message) ?></p><?php endif; ?>
        <?php if ($message = flash('success')): ?><p class="alert alert-success"><?= e($message) ?></p><?php endif; ?>
        <p class="otp-description">Nhập mã gồm 6 chữ số đã gửi tới <strong><?= e($email) ?></strong>. Mã có hiệu lực trong 5 phút.</p>
        <form class="auth-form" method="post" action="<?= e(base_url('/register/verify')) ?>">
            <?= csrf_field() ?>
            <label for="otp-code">Mã xác minh</label>
            <input id="otp-code" class="otp-input" name="otp" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="000000" required autofocus>
            <button type="submit">Xác nhận mã</button>
        </form>
        <form class="otp-resend" method="post" action="<?= e(base_url('/register/resend-otp')) ?>">
            <?= csrf_field() ?>
            <span>Chưa nhận được mã?</span>
            <button class="button-secondary" type="submit">Gửi lại mã</button>
        </form>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
