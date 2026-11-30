<?php $title = 'Xác minh email'; require __DIR__ . '/../layouts/header.php'; ?>
<h1>Xác minh email</h1>
<?php if ($message = flash('error')): ?><p><?= e($message) ?></p><?php endif; ?>
<?php if ($message = flash('success')): ?><p><?= e($message) ?></p><?php endif; ?>
<p>Nhập mã gồm 6 chữ số đã gửi tới <?= e($email) ?>. Mã có hiệu lực trong 5 phút.</p>
<form method="post" action="<?= e(base_url('/register/verify')) ?>">
    <?= csrf_field() ?>
    <input name="otp" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="Mã 6 chữ số" required>
    <button>Xác nhận mã</button>
</form>
<form method="post" action="<?= e(base_url('/register/resend-otp')) ?>">
    <?= csrf_field() ?>
    <button>Gửi lại mã</button>
</form>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
