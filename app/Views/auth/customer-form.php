<?php
$title = $isRegistration ? 'Đăng ký tài khoản' : 'Đăng nhập';
$entry = $isRegistration ? 'register' : 'login';
$clientLayout = true;
require __DIR__ . '/../layouts/header.php';
?>
<section class="client-container client-auth" aria-labelledby="client-auth-title">
    <div class="client-auth-visual">
        <img src="<?= e(asset_url('images/client/hoian.jpg')) ?>" alt="" decoding="async">
        <div>
            <span class="client-photo-label">Hội An, Quảng Nam</span>
            <h2><?= $isRegistration ? 'Hành trình mới đang chờ bạn.' : 'Sẵn sàng cho chuyến đi tiếp theo?' ?></h2>
        </div>
    </div>
    <div class="client-auth-content">
        <h1 id="client-auth-title"><?= e($title) ?></h1>
        <p class="client-form-intro"><?= $isRegistration ? 'Tạo tài khoản để đặt tour và theo dõi chuyến đi.' : 'Đăng nhập để xem đơn đặt tour và quản lý tài khoản.' ?></p>
        <?php if ($isRegistration && !empty($hasPendingRegistration)): ?>
            <p><a class="client-help-link" href="<?= e(base_url('/register/verify')) ?>">Tiếp tục nhập mã xác minh</a></p>
        <?php endif; ?>
        <form class="client-form" method="post" action="<?= e(base_url('/' . $entry)) ?>">
            <?= csrf_field() ?>
            <?php if ($isRegistration): ?>
                <label for="register-name">Họ và tên</label>
                <input id="register-name" name="name" autocomplete="name" minlength="2" maxlength="100" placeholder="Nhập họ và tên" value="<?= e(form_old('name', '/register')) ?>" data-required aria-required="true">
                <?= form_field_error('name', '/register') ?>
            <?php endif; ?>
            <label for="<?= e($entry) ?>-email">Email</label>
            <input id="<?= e($entry) ?>-email" type="email" name="email" autocomplete="email" maxlength="190" placeholder="ban@example.com" value="<?= e(form_old('email', '/' . $entry)) ?>" data-required aria-required="true">
            <?= form_field_error('email', '/' . $entry) ?>
            <?php if ($isRegistration): ?>
                <label for="register-phone">Số điện thoại <small>(không bắt buộc)</small></label>
                <input id="register-phone" type="tel" name="phone" autocomplete="tel" maxlength="10" inputmode="numeric" placeholder="Nhập số điện thoại" value="<?= e(form_old('phone', '/register')) ?>">
                <?= form_field_error('phone', '/register') ?>
            <?php endif; ?>
            <label for="<?= e($entry) ?>-password">Mật khẩu</label>
            <div class="client-password-field">
                <input id="<?= e($entry) ?>-password" type="password" name="password" autocomplete="<?= $isRegistration ? 'new-password' : 'current-password' ?>" <?= $isRegistration ? 'placeholder="Từ 8 đến 64 ký tự"' : 'placeholder="Nhập mật khẩu"' ?> data-required aria-required="true">
                <button type="button" class="client-password-toggle" data-password-toggle aria-controls="<?= e($entry) ?>-password" aria-pressed="false" hidden>Hiện</button>
            </div>
            <?= form_field_error('password', '/' . $entry) ?>
            <?php if ($isRegistration): ?>
                <label for="register-password-confirmation">Xác nhận mật khẩu</label>
                <input id="register-password-confirmation" type="password" name="password_confirmation" autocomplete="new-password" placeholder="Nhập lại mật khẩu" data-required aria-required="true">
                <?= form_field_error('password_confirmation', '/register') ?>
            <?php else: ?>
                <a class="client-help-link" href="<?= e(base_url('/forgot-password')) ?>">Quên mật khẩu?</a>
            <?php endif; ?>
            <button class="client-btn" type="submit"><?= $isRegistration ? 'Gửi mã xác minh' : 'Đăng nhập' ?> <span aria-hidden="true">→</span></button>
        </form>
        <div class="oauth-divider"><span>HOẶC</span></div>
        <?php $googleSource = $entry; require __DIR__ . '/google-button.php'; ?>
        <p class="client-auth-switch">
            <?= $isRegistration ? 'Đã có tài khoản?' : 'Chưa có tài khoản?' ?>
            <a href="<?= e(base_url($isRegistration ? '/login' : '/register')) ?>"><?= $isRegistration ? 'Đăng nhập' : 'Đăng ký ngay' ?></a>
        </p>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
