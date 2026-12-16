<?php $pageTitle = 'Quên mật khẩu'; require __DIR__ . '/../layouts/header.php'; ?>
<section class="auth-page">
    <div class="auth-shell auth-shell-verify">
        <div class="auth-visual"><span class="brand-mark">F</span><p class="auth-visual-kicker">BẢO MẬT TÀI KHOẢN</p><h2>Khôi phục quyền truy cập.</h2><p>Chúng tôi sẽ hướng dẫn bạn xác minh email trước khi đổi mật khẩu.</p><div class="auth-visual-line"></div><span>Mã xác minh chỉ dùng một lần</span></div>
        <div class="auth-card">
            <div class="auth-card-intro"><p class="auth-kicker">HỖ TRỢ TÀI KHOẢN</p><h1>Quên mật khẩu?</h1><p>Nhập email đã dùng cho tài khoản FlyHigh.</p></div>
            <?php if (!empty($notice)): ?><p role="status"><?= $escape($notice) ?></p><?php endif; ?>
            <?php if (!empty($error)): ?><p role="alert"><?= $escape($error) ?></p><?php endif; ?>
            <form method="post" action="<?= $url('/forgot-password') ?>">
                <input type="hidden" name="csrf" value="<?= $escape(AuthController::token()) ?>">
                <fieldset>
                    <label>Email<input type="email" name="email" autocomplete="email" maxlength="190" value="<?= $escape($email ?? '') ?>" required autofocus></label>
                    <button class="btn primary auth-submit" type="submit">Gửi mã xác minh <span aria-hidden="true">→</span></button>
                </fieldset>
            </form>
            <p class="auth-switch"><a href="<?= $url('/login') ?>">Quay lại đăng nhập</a></p>
        </div>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
