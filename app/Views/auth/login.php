<?php $title = 'Đăng nhập'; require __DIR__ . '/../layouts/header.php'; ?>
<section class="auth-page"><div class="auth-card">
    <div class="auth-brand"><span class="auth-brand-mark">F</span><span>FlyHigh</span></div>
    <p class="auth-eyebrow">Chào mừng bạn trở lại</p>
    <h1>Đăng nhập</h1>
    <p class="auth-intro">Đăng nhập để khám phá chuyến đi và quản lý hành trình của bạn.</p>
    <?php if ($message = flash('error')): ?><p class="auth-message auth-message-error" role="alert"><?= e($message) ?></p><?php endif; ?>
    <?php if ($message = flash('success')): ?><p class="auth-message auth-message-success" role="status"><?= e($message) ?></p><?php endif; ?>
    <form class="auth-form" method="post" action="<?= e(base_url('/login')) ?>">
        <?= csrf_field() ?>
        <label for="login-email">Email</label>
        <input id="login-email" name="email" type="email" autocomplete="email" placeholder="ban@email.com" required>
        <label for="login-password">Mật khẩu</label>
        <input id="login-password" name="password" type="password" autocomplete="current-password" placeholder="Nhập mật khẩu" required>
        <button type="submit">Đăng nhập</button>
    </form>
    <div class="oauth-divider"><span>HOẶC</span></div>
    <?php $googleSource = 'login'; require __DIR__ . '/google-button.php'; ?>
    <p class="auth-switch">Chưa có tài khoản? <a href="<?= e(base_url('/register')) ?>">Tạo tài khoản</a></p>
</div><aside class="auth-aside"><div class="auth-orbit auth-orbit-one"></div><div class="auth-orbit auth-orbit-two"></div><div class="auth-aside-copy"><span>FLYHIGH JOURNEYS</span><h2>Mỗi hành trình<br>đều đáng nhớ.</h2><p>Bắt đầu chuyến đi tiếp theo cùng FlyHigh.</p></div><div class="auth-aside-foot">Khám phá thêm. Đi xa hơn.</div></aside></section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
