</main>
<footer class="footer">
    <div class="container footer-grid">
        <div>
            <a class="brand" href="<?= $url() ?>"><span class="brand-mark" aria-hidden="true">F</span><span><strong>FlyHigh</strong><small>DU LỊCH &amp; KHÁM PHÁ</small></span></a>
            <p>Những hành trình được chọn lọc để bạn đi xa hơn và an tâm hơn.</p>
        </div>
        <div><h3>Khám phá</h3><a href="<?= $url('/tours') ?>">Tour du lịch</a><a href="<?= $url('/destinations') ?>">Điểm đến</a><a href="<?= $url('/articles') ?>">Cẩm nang</a></div>
        <div><h3>Hỗ trợ</h3><a href="<?= $url('/policies') ?>">Chính sách đặt tour</a><?php if (!empty($_SESSION['user'])): ?><a href="<?= $url('/support') ?>">Hỗ trợ khách hàng</a><?php endif; ?></div>
        <div><h3>Liên hệ FlyHigh</h3><?php foreach (['company_phone','company_email','office_hours'] as $key): ?><?php if (!empty(COMPANY_SETTINGS[$key])): ?><p><?= $escape(COMPANY_SETTINGS[$key]) ?></p><?php endif; ?><?php endforeach; ?></div>
    </div>
    <div class="container footer-bottom"><span>© <?= date('Y') ?> FlyHigh. All rights reserved.</span><span>Du lịch có trách nhiệm, trải nghiệm đáng nhớ.</span></div>
</footer>
<?php if (!empty($chatbotEnabled)): ?>
    <?php require __DIR__ . '/../partials/chatbot.php'; ?>
    <script defer src="<?= $asset('js/chatbot.js') ?>?v=20261216-2"></script>
<?php endif; ?>
</body>
</html>
