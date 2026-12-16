<?php $title = 'Đặt mật khẩu mới'; $clientLayout = true; require __DIR__ . '/../layouts/header.php'; ?>
<section class="client-container client-section client-challenge" aria-labelledby="new-password-title">
    <h1 id="new-password-title">Đặt mật khẩu mới</h1>
    <p>Tạo mật khẩu mới có ít nhất 8 ký tự cho tài khoản FlyHigh của bạn.</p>
    <form class="client-form" method="post" action="<?= e(base_url('/forgot-password/reset')) ?>">
        <?= csrf_field() ?>
        <label for="new-password">Mật khẩu mới</label>
        <input id="new-password" name="password" type="password" autocomplete="new-password" data-required aria-required="true">
        <?= form_field_error('password', '/forgot-password/reset') ?>
        <label for="confirm-new-password">Xác nhận mật khẩu mới</label>
        <input id="confirm-new-password" name="password_confirmation" type="password" autocomplete="new-password" data-required aria-required="true">
        <?= form_field_error('password_confirmation', '/forgot-password/reset') ?>
        <button class="client-btn" type="submit">Đặt lại mật khẩu</button>
    </form>
    <p><a class="client-help-link" href="<?= e(base_url('/login')) ?>">Quay lại đăng nhập</a></p>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
