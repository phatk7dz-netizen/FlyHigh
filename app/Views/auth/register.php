<?php $title='Đăng ký'; require __DIR__.'/../layouts/header.php'; ?>
<h1>Đăng ký</h1>
<?php if ($message = flash('error')): ?><p><?= e($message) ?></p><?php endif; ?>
<form method="post" action="<?= e(base_url('/register')) ?>">
    <?= csrf_field() ?>
    <input name="name" placeholder="Họ tên" required>
    <input name="email" type="email" placeholder="Email" required>
    <input name="phone" type="tel" maxlength="30" placeholder="Số điện thoại (không bắt buộc)">
    <input name="password" type="password" minlength="8" placeholder="Mật khẩu (tối thiểu 8 ký tự)" required>
    <button>Gửi mã xác minh</button>
</form>
<?php require __DIR__.'/../layouts/footer.php'; ?>
