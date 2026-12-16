<?php $title = 'Quên mật khẩu'; $clientLayout = true; require __DIR__ . '/../layouts/header.php'; ?>
<section class="client-container client-section client-challenge" aria-labelledby="forgot-password-title">
    <h1 id="forgot-password-title">Quên mật khẩu?</h1>
    <?php if ($message = flash('info')): ?><p class="notice" role="status"><?= e($message) ?></p><?php endif; ?>
    <p>Nhập email tài khoản. Nếu địa chỉ đủ điều kiện, FlyHigh sẽ gửi mã xác minh.</p>
    <form class="client-form" method="post" action="<?= e(base_url('/forgot-password')) ?>">
        <?= csrf_field() ?>
        <label for="reset-email">Email</label>
        <input id="reset-email" name="email" type="email" maxlength="190" autocomplete="email" placeholder="Email" value="<?= e(form_old('email', '/forgot-password')) ?>" data-required aria-required="true">
        <?= form_field_error('email', '/forgot-password') ?>
        <button class="client-btn" type="submit">Gửi mã xác minh</button>
    </form>
    <p><a class="client-help-link" href="<?= e(base_url('/login')) ?>">Quay lại đăng nhập</a></p>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
