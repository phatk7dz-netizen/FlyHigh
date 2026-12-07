<?php require __DIR__ . '/layouts/header.php'; ?>
<section class="section container account-panel">
    <p class="eyebrow">TÀI KHOẢN CỦA TÔI</p>
    <h1>Thông tin cá nhân</h1>
    <?php if ($message = flash('success')): ?><p role="status"><?= e($message) ?></p><?php endif; ?>
    <?php if ($message = flash('error')): ?><p role="alert"><?= e($message) ?></p><?php endif; ?>
    <form method="post" action="<?= e(base_url('/account')) ?>">
        <?= csrf_field() ?>
        <label>Họ và tên<input name="full_name" maxlength="150" required value="<?= e($account['full_name']) ?>"></label>
        <label>Email đăng nhập<input type="email" value="<?= e($account['email']) ?>" readonly></label>
        <label>Số điện thoại<input name="phone" maxlength="30" inputmode="tel" value="<?= e($account['phone'] ?? '') ?>"></label>
        <label>Ngày sinh<input type="date" name="birth_date" value="<?= e($account['birth_date'] ?? '') ?>"></label>
        <label>Giới tính<select name="gender"><option value="">Chưa cập nhật</option><option value="male" <?= ($account['gender'] ?? '') === 'male' ? 'selected' : '' ?>>Nam</option><option value="female" <?= ($account['gender'] ?? '') === 'female' ? 'selected' : '' ?>>Nữ</option><option value="other" <?= ($account['gender'] ?? '') === 'other' ? 'selected' : '' ?>>Khác</option></select></label>
        <label>Địa chỉ<textarea name="address" maxlength="255" rows="3"><?= e($account['address'] ?? '') ?></textarea></label>
        <button class="btn primary">Lưu thay đổi</button>
    </form>
</section>
<?php require __DIR__ . '/layouts/footer.php'; ?>
