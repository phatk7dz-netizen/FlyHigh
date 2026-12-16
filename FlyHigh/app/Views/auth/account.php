<?php
$isRegistration = $isRegistration ?? false;
$googleError = function_exists('flash') ? flash('error') : null;
require __DIR__ . '/../layouts/header.php';
?>
<section class="auth-page">
    <div class="auth-shell">
        <div class="auth-visual"><span class="brand-mark">F</span><p class="auth-visual-kicker">FLYHIGH · TRAVEL &amp; DISCOVER</p><h2><?= $isRegistration ? 'Bắt đầu hành trình mới.' : 'Chào mừng bạn trở lại.' ?></h2><p><?= $isRegistration ? 'Tạo tài khoản để lưu hành trình yêu thích và đặt tour nhanh hơn.' : 'Mỗi chuyến đi đều bắt đầu từ một lựa chọn nhỏ.' ?></p><div class="auth-visual-line"></div><span>Khám phá nhiều hơn · Đi xa hơn</span></div>
        <div class="auth-card">
        <div class="auth-card-intro"><p class="auth-kicker">FLYHIGH · DU LỊCH &amp; KHÁM PHÁ</p><h1><?= $escape($pageTitle) ?></h1><p><?= $isRegistration ? 'Tạo tài khoản để đặt tour và theo dõi hành trình.' : 'Đăng nhập để tiếp tục hành trình của bạn.' ?></p></div>
        <?php if (!empty($error)): ?><p role="alert"><?= $escape($error) ?></p><?php endif; ?>
        <?php if (!empty($notice)): ?><p role="status"><?= $escape($notice) ?></p><?php endif; ?>
        <?php if ($googleError): ?><p class="form-alert" role="alert"><?= $escape($googleError) ?></p><?php endif; ?>
        <form class="auth-google-form" method="post" action="<?= $url('/auth/google/start') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="source" value="<?= $isRegistration ? 'register' : 'login' ?>">
            <button class="auth-google-button" type="submit">
                <svg aria-hidden="true" viewBox="0 0 48 48"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.72 7.18l7.62 5.91c4.45-4.1 7.14-10.14 7.14-17.56z"/><path fill="#FBBC05" d="M10.53 28.59A14.4 14.4 0 0 1 9.75 24c0-1.59.27-3.13.76-4.59l-7.98-6.19A23.9 23.9 0 0 0 0 24c0 3.87.93 7.53 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.9-5.89l-7.62-5.91c-2.12 1.42-4.84 2.26-8.28 2.26-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>
                Tiếp tục với Google
            </button>
            <p class="auth-google-help">Bạn sẽ được chuyển đến Google để xác thực an toàn.</p>
        </form>
        <div class="auth-divider" aria-hidden="true"><span>hoặc tiếp tục bằng email</span></div>
        <form method="post" action="<?= $url($isRegistration ? '/register' : '/login') ?>">
            <input type="hidden" name="csrf" value="<?= $escape(AuthController::token()) ?>">
            <?php if (!$isRegistration): ?><input type="hidden" name="next" value="<?= $escape($next) ?>"><?php endif; ?>
            <fieldset>
                <?php if ($isRegistration): ?><label>Họ và tên<input type="text" name="name" autocomplete="name" maxlength="150" value="<?= $escape($name) ?>" required></label><?php endif; ?>
                <label>Email<input type="email" name="email" autocomplete="email" maxlength="190" value="<?= $escape($email) ?>" required></label>
                <label>Mật khẩu<div class="password-field"><input type="password" name="password" autocomplete="<?= $isRegistration ? 'new-password' : 'current-password' ?>" <?= $isRegistration ? 'minlength="8" maxlength="72"' : '' ?> required><button class="password-toggle" type="button">Hiện</button></div></label>
                <?php if ($isRegistration): ?><label>Xác nhận mật khẩu<input type="password" name="password_confirmation" autocomplete="new-password" minlength="8" maxlength="72" required></label><?php endif; ?>
                <button class="btn primary auth-submit" type="submit"><?= $escape($pageTitle) ?><span aria-hidden="true">→</span></button>
            </fieldset>
        </form>
        <?php if (!$isRegistration): ?><p class="auth-switch"><a href="<?= $url('/forgot-password') ?>">Quên mật khẩu?</a></p><?php endif; ?>
        <p class="auth-switch"><?= $isRegistration ? 'Đã có tài khoản?' : 'Chưa có tài khoản?' ?> <a href="<?= $url($isRegistration ? '/login' : '/register') ?>"><?= $isRegistration ? 'Đăng nhập' : 'Đăng ký ngay' ?></a></p>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
