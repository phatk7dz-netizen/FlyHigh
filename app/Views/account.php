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
        <input id="account-name" name="full_name" data-required aria-required="true" minlength="2" maxlength="100" autocomplete="name" value="<?= e(form_old('full_name', '/account', $account['full_name'])) ?>">
        <?= form_field_error('full_name', '/account') ?>
        <label for="account-email">Email đăng nhập</label>
        <input id="account-email" type="email" value="<?= e($account['email']) ?>" readonly>
        <label for="account-phone">Số điện thoại</label>
        <input id="account-phone" name="phone" type="tel" maxlength="10" inputmode="numeric" autocomplete="tel" value="<?= e(form_old('phone', '/account', $account['phone'] ?? '')) ?>">
        <?= form_field_error('phone', '/account') ?>
        <label for="account-birth-date">Ngày sinh</label>
        <input id="account-birth-date" type="date" name="birth_date" max="<?= e(date('Y-m-d')) ?>" value="<?= e(form_old('birth_date', '/account', $account['birth_date'] ?? '')) ?>">
        <?= form_field_error('birth_date', '/account') ?>
        <label for="account-gender">Giới tính</label>
        <select id="account-gender" name="gender">
            <?php foreach (['' => 'Chưa cập nhật', 'male' => 'Nam', 'female' => 'Nữ', 'other' => 'Khác'] as $value => $label): ?>
                <option value="<?= e($value) ?>" <?= form_old('gender', '/account', $account['gender'] ?? '') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
        <?= form_field_error('gender', '/account') ?>
        <label for="account-address">Địa chỉ</label>
        <textarea id="account-address" name="address" rows="3" minlength="5" maxlength="255" autocomplete="street-address"><?= e(form_old('address', '/account', $account['address'] ?? '')) ?></textarea>
        <?= form_field_error('address', '/account') ?>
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
