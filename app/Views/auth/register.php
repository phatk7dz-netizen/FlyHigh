<?php $title = 'Đăng ký'; require __DIR__ . '/../layouts/header.php'; ?>
<section class="auth-shell">
    <div class="auth-card auth-card-wide">
        <p class="auth-kicker">Bắt đầu hành trình</p>
        <h1>Tạo tài khoản</h1>
        <?php if ($message = flash('error')): ?><p class="alert alert-error"><?= e($message) ?></p><?php endif; ?>
        <?php if ($message = flash('success')): ?><p class="alert alert-success"><?= e($message) ?></p><?php endif; ?>
        <form class="auth-form" method="post" action="<?= e(base_url('/register')) ?>">
            <?= csrf_field() ?>
            <label for="register-name">Họ và tên</label>
            <input id="register-name" name="name" autocomplete="name" value="<?= old('name') ?>" placeholder="Nguyễn Văn A" required>
            <label for="register-email">Email</label>
            <input id="register-email" name="email" type="email" autocomplete="email" value="<?= old('email') ?>" placeholder="name@example.com" required>
            <label for="register-phone">Số điện thoại <span>(không bắt buộc)</span></label>
            <input id="register-phone" name="phone" type="tel" maxlength="30" autocomplete="tel" value="<?= old('phone') ?>" placeholder="0901234567">
            <label for="register-password">Mật khẩu</label>
            <input id="register-password" name="password" type="password" minlength="8" autocomplete="new-password" placeholder="Tối thiểu 8 ký tự" required>
            <label for="register-password-confirmation">Nhập lại mật khẩu</label>
            <input id="register-password-confirmation" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" placeholder="Nhập lại mật khẩu" required>
            <button type="submit">Gửi mã xác minh</button>
        </form>
        <p class="auth-switch">Đã có tài khoản? <a href="<?= e(base_url('/login')) ?>">Đăng nhập</a></p>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
