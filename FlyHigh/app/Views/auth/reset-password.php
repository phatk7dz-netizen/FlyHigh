<?php $pageTitle = 'Đặt mật khẩu mới'; require __DIR__ . '/../layouts/header.php'; ?>
<section class="auth-page">
    <div class="auth-shell auth-shell-verify">
        <div class="auth-visual"><span class="brand-mark">F</span><p class="auth-visual-kicker">BẢO MẬT TÀI KHOẢN</p><h2>Chọn mật khẩu mới.</h2><p>Mật khẩu mới có ít nhất 8 ký tự và tối đa 72 byte.</p><div class="auth-visual-line"></div><span>Liên kết xác minh chỉ dùng một lần</span></div>
        <div class="auth-card">
            <div class="auth-card-intro"><p class="auth-kicker">BƯỚC 2 / 2</p><h1>Đặt mật khẩu mới</h1><p>Nhập mật khẩu mới và xác nhận để hoàn tất.</p></div>
            <?php if (!empty($error)): ?><p role="alert"><?= $escape($error) ?></p><?php endif; ?>
            <form method="post" action="<?= $url('/reset-password') ?>">
                <input type="hidden" name="csrf" value="<?= $escape(AuthController::token()) ?>">
                <fieldset>
                    <label>Mật khẩu mới<div class="password-field"><input type="password" name="password" autocomplete="new-password" minlength="8" maxlength="72" required autofocus><button class="password-toggle" type="button">Hiện</button></div></label>
                    <label>Xác nhận mật khẩu mới<div class="password-field"><input type="password" name="password_confirmation" autocomplete="new-password" minlength="8" maxlength="72" required><button class="password-toggle" type="button">Hiện</button></div></label>
                    <button class="btn primary auth-submit" type="submit">Cập nhật mật khẩu <span aria-hidden="true">→</span></button>
                </fieldset>
            </form>
        </div>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
