<?php
$title = 'Tài khoản của tôi';
$clientLayout = true;
require __DIR__ . '/layouts/header.php';
?>
<section class="client-container client-section">
    <p class="client-eyebrow">Tài khoản của tôi</p>
    <h1>Thông tin cá nhân</h1>
    <form method="post" action="<?= e(base_url('/account')) ?>" class="client-form client-profile">
        <?= csrf_field() ?>
        <label for="account-name">Họ và tên</label>
        <input id="account-name" name="full_name" required maxlength="150" autocomplete="name" value="<?= e($account['full_name']) ?>">
        <label for="account-email">Email đăng nhập</label>
        <input id="account-email" type="email" value="<?= e($account['email']) ?>" readonly>
        <label for="account-phone">Số điện thoại</label>
        <input id="account-phone" name="phone" type="tel" maxlength="30" autocomplete="tel" value="<?= e($account['phone']) ?>">
        <label for="account-birth-date">Ngày sinh</label>
        <input id="account-birth-date" type="date" name="birth_date" max="<?= e(date('Y-m-d')) ?>" value="<?= e($account['birth_date']) ?>">
        <label for="account-gender">Giới tính</label>
        <select id="account-gender" name="gender">
            <?php foreach (['' => 'Chưa cập nhật', 'male' => 'Nam', 'female' => 'Nữ', 'other' => 'Khác'] as $value => $label): ?>
                <option value="<?= e($value) ?>" <?= ($account['gender'] ?? '') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
        <label for="account-address">Địa chỉ</label>
        <textarea id="account-address" name="address" rows="3" maxlength="255" autocomplete="street-address"><?= e($account['address']) ?></textarea>
        <button class="client-btn" type="submit">Lưu hồ sơ</button>
    </form>
    <h2>Đăng nhập bằng Google</h2>
    <?php if (!empty($account['google_id'])): ?>
        <p>Tài khoản FlyHigh đã liên kết với Google.</p>
    <?php else: ?>
        <form method="post" action="<?= e(base_url('/account/google/link')) ?>">
            <?= csrf_field() ?>
            <button class="client-btn" type="submit">Liên kết Google</button>
        </form>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/layouts/footer.php'; ?>
