<?php $title = 'Tài khoản của tôi'; require __DIR__ . '/layouts/header.php'; ?>
<h1>Tài khoản của tôi</h1>
<form method="post" action="<?= e(base_url('/account')) ?>" class="panel fields">
    <?= csrf_field() ?>
    <label>Họ và tên <input name="full_name" required maxlength="150" autocomplete="name" value="<?= e($account['full_name']) ?>"></label>
    <label>Email đăng nhập <input type="email" value="<?= e($account['email']) ?>" readonly></label>
    <label>Số điện thoại <input name="phone" type="tel" maxlength="30" autocomplete="tel" value="<?= e($account['phone']) ?>"></label>
    <label>Địa chỉ <input name="address" maxlength="255" autocomplete="street-address" value="<?= e($account['address']) ?>"></label>
    <button>Lưu hồ sơ</button>
</form>
<?php require __DIR__ . '/layouts/footer.php'; ?>
