<?php $title = 'Đăng ký'; require __DIR__ . '/../layouts/header.php'; ?>
<section class="auth-page"><div class="auth-card">
    <div class="auth-brand"><span class="auth-brand-mark">F</span><span>FlyHigh</span></div>
    <p class="auth-eyebrow">Tạo tài khoản mới</p>
    <h1>Đăng ký</h1>
    <p class="auth-intro">Tham gia FlyHigh để lưu lại những hành trình bạn yêu thích.</p>
    <?php if ($message = flash('error')): ?><p class="auth-message auth-message-error" role="alert"><?= e($message) ?></p><?php endif; ?>
    <?php if ($message = flash('success')): ?><p class="auth-message auth-message-success" role="status"><?= e($message) ?></p><?php endif; ?>
    <form class="auth-form" method="post" action="<?= e(base_url('/register')) ?>">
        <?= csrf_field() ?>
        <label for="register-name">Họ tên</label>
        <input id="register-name" name="name" autocomplete="name" placeholder="Họ tên" required>
        <label for="register-email">Email</label>
        <input id="register-email" name="email" type="email" autocomplete="email" placeholder="Email" required>
        <label for="register-phone">Số điện thoại <span>(không bắt buộc)</span></label>
        <input id="register-phone" name="phone" type="tel" maxlength="30" autocomplete="tel" placeholder="Số điện thoại">
        <label for="register-password">Mật khẩu</label>
        <input id="register-password" name="password" type="password" minlength="8" autocomplete="new-password" placeholder="Tối thiểu 8 ký tự" required>
        <button type="submit">Gửi mã xác minh</button>
    </form>
    <div class="oauth-divider"><span>HOẶC</span></div>
    <?php $googleSource = 'register'; require __DIR__ . '/google-button.php'; ?>
    <p class="auth-switch">Đã có tài khoản? <a href="<?= e(base_url('/login')) ?>">Đăng nhập</a></p>
</div><aside class="auth-aside"><div class="auth-orbit auth-orbit-one"></div><div class="auth-orbit auth-orbit-two"></div><div class="auth-aside-copy"><span>YOUR NEXT ADVENTURE</span><h2>Thế giới rộng lớn.<br>Hãy lên đường.</h2><p>Tạo tài khoản để bắt đầu lên kế hoạch cho chuyến đi của bạn.</p></div><div class="auth-aside-foot">FlyHigh · Đi xa hơn mỗi ngày</div></aside></section>
<?php require __DIR__.'/../layouts/footer.php'; ?>
