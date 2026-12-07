<?php
$isRegistration = $isRegistration ?? false;
require __DIR__ . '/../layouts/header.php';
?>
<section class="auth-page">
    <div class="auth-shell">
        <div class="auth-visual"><span class="brand-mark">F</span><p class="auth-visual-kicker">FLYHIGH · TRAVEL &amp; DISCOVER</p><h2><?= $isRegistration ? 'Bắt đầu hành trình mới.' : 'Chào mừng bạn trở lại.' ?></h2><p><?= $isRegistration ? 'Tạo tài khoản để lưu hành trình yêu thích và đặt tour nhanh hơn.' : 'Mỗi chuyến đi đều bắt đầu từ một lựa chọn nhỏ.' ?></p><div class="auth-visual-line"></div><span>Khám phá nhiều hơn · Đi xa hơn</span></div>
        <div class="auth-card">
        <div class="auth-card-intro"><p class="auth-kicker">FLYHIGH · DU LỊCH &amp; KHÁM PHÁ</p><h1><?= $escape($pageTitle) ?></h1><p><?= $isRegistration ? 'Tạo tài khoản để đặt tour và theo dõi hành trình.' : 'Đăng nhập để tiếp tục hành trình của bạn.' ?></p></div>
        <?php if (!empty($error)): ?><p role="alert"><?= $escape($error) ?></p><?php endif; ?>
        <?php if (!empty($notice)): ?><p role="status"><?= $escape($notice) ?></p><?php endif; ?>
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
        <p class="auth-switch"><?= $isRegistration ? 'Đã có tài khoản?' : 'Chưa có tài khoản?' ?> <a href="<?= $url($isRegistration ? '/login' : '/register') ?>"><?= $isRegistration ? 'Đăng nhập' : 'Đăng ký ngay' ?></a></p>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
