<?php require __DIR__ . '/layouts/header.php'; ?>
<section class="section container account-panel">
    <p class="eyebrow">TÀI KHOẢN CỦA TÔI</p>
    <h1>Thông tin cá nhân</h1>
    <?php if ($message = flash('success')): ?><p role="status"><?= e($message) ?></p><?php endif; ?>
    <?php if ($message = flash('error')): ?><p role="alert"><?= e($message) ?></p><?php endif; ?>
    <section class="account-google-link" aria-labelledby="google-link-title">
        <h2 id="google-link-title">Tài khoản Google</h2>
        <?php if (empty($account['google_oauth_available'])): ?>
            <p>Chức năng liên kết Google chưa sẵn sàng cho cơ sở dữ liệu hiện tại.</p>
        <?php elseif (!empty($account['google_id'])): ?>
            <p role="status">Tài khoản Google đã được liên kết.</p>
        <?php else: ?>
            <p>Để liên kết an toàn, hãy xác nhận mật khẩu FlyHigh. Email Google đã xác minh phải trùng với email tài khoản này.</p>
            <form method="post" action="<?= e(base_url('/account/google/link')) ?>">
                <?= csrf_field() ?>
                <label>Mật khẩu FlyHigh hiện tại<input type="password" name="current_password" autocomplete="current-password" maxlength="4096" required></label>
                <button class="btn outline" type="submit">Xác thực và liên kết Google</button>
            </form>
        <?php endif; ?>
    </section>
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
