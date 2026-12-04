<?php $title = 'Tài khoản'; require __DIR__ . '/../layouts/header.php'; ?>
<section class="auth-card account-card">
    <h1>Tài khoản</h1>
    <?php if ($message = flash('error')): ?><p class="auth-message auth-message-error" role="alert"><?= e($message) ?></p><?php endif; ?>
    <?php if ($message = flash('success')): ?><p class="auth-message auth-message-success" role="status"><?= e($message) ?></p><?php endif; ?>
    <p><strong>Email FlyHigh:</strong> <?= e($account['email']) ?></p>
    <?php if ($account['google_id'] !== null): ?>
        <p class="account-google-status">Tài khoản Google đã được liên kết.</p>
    <?php else: ?>
        <p class="account-google-status">Liên kết Google để đăng nhập nhanh. Bạn cần xác thực với Google để hoàn tất.</p>
        <form method="post" action="<?= e(base_url('/account/google/link')) ?>">
            <?= csrf_field() ?>
            <button class="oauth-google-button" type="submit">
                <svg class="google-icon" viewBox="0 0 48 48" aria-hidden="true"><path fill="#4285F4" d="M43.6 24.5c0-1.4-.1-2.8-.4-4.1H24v7.8h11a9.4 9.4 0 0 1-4.1 6.2v5.1h6.7c3.9-3.6 6-8.9 6-15Z"/><path fill="#34A853" d="M24 44c5.5 0 10.1-1.8 13.5-4.9l-6.7-5.1c-1.8 1.2-4 1.9-6.8 1.9-5.2 0-9.6-3.5-11.2-8.2H5.9v5.2A20 20 0 0 0 24 44Z"/><path fill="#FBBC05" d="M12.8 27.7a12 12 0 0 1 0-7.4v-5.2H5.9a20 20 0 0 0 0 17.8l6.9-5.2Z"/><path fill="#EA4335" d="M24 12.1c3 0 5.7 1 7.8 3.1l5.9-5.9A19.7 19.7 0 0 0 24 4 20 20 0 0 0 5.9 15.1l6.9 5.2c1.6-4.7 6-8.2 11.2-8.2Z"/></svg>
                <span>Tiếp tục với Google</span>
            </button>
        </form>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
