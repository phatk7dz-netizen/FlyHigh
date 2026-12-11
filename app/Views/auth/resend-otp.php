<div class="client-resend">
    <p data-resend-label><?= $resendAfter > 0 ? 'Gửi lại mã sau ' . sprintf('%02d:%02d', intdiv($resendAfter, 60), $resendAfter % 60) : 'Bạn có thể yêu cầu gửi mã mới.' ?></p>
    <form method="post" action="<?= e(base_url($otpFlow . '/resend-otp')) ?>" data-resend-form data-resend-seconds="<?= (int) $resendAfter ?>">
        <?= csrf_field() ?>
        <button class="client-btn" type="submit" data-resend-button <?= $resendAfter > 0 ? 'disabled' : '' ?>>Gửi lại mã</button>
    </form>
    <?php if ($resendAfter > 0): ?>
        <noscript><p><a href="<?= e(base_url($otpFlow . '/verify')) ?>">Tải lại trang</a> sau thời gian chờ để gửi lại mã.</p></noscript>
    <?php endif; ?>
</div>
