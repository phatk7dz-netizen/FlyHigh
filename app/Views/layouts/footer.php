</main>
<?php if (!empty($clientLayout)): ?>
    <?php
    require_once __DIR__ . '/../../Models/ClientContent.php';
    try {
        $clientContact = array_filter((new ClientContent(Database::connection()))->contactSettings());
    } catch (PDOException) {
        $clientContact = [];
    }
    ?>
    <footer class="client-footer">
        <div class="client-container client-footer-grid">
            <div class="client-footer-brand">
                <a class="client-brand" href="<?= e(base_url('/')) ?>">
                    <span class="client-brand-mark" aria-hidden="true">F</span>
                    <strong>Fly<span>High</span></strong>
                </a>
                <p>Tìm tour, xem lịch khởi hành và quản lý chuyến đi của bạn.</p>
            </div>
            <nav aria-label="Liên kết cuối trang">
                <strong>Khám phá FlyHigh</strong>
                <a href="<?= e(base_url('/tours')) ?>">Khám phá tour</a>
                <a href="<?= e(base_url('/destinations')) ?>">Điểm đến</a>
                <a href="<?= e(base_url('/articles')) ?>">Cẩm nang</a>
                <a href="<?= e(base_url('/policies')) ?>">Chính sách</a>
                <a href="<?= e(base_url('/support')) ?>">Hỗ trợ</a>
            </nav>
            <?php if ($clientContact): ?>
                <address>
                    <strong>Liên hệ FlyHigh</strong>
                    <?php foreach (['company_phone', 'company_email', 'company_address', 'office_hours'] as $clientContactKey): ?>
                        <?php if (isset($clientContact[$clientContactKey])): ?><p><?= e($clientContact[$clientContactKey]) ?></p><?php endif; ?>
                    <?php endforeach; ?>
                </address>
            <?php endif; ?>
        </div>
        <div class="client-container client-footer-bottom">
            <small>© <?= date('Y') ?> FlyHigh</small>
        </div>
    </footer>
<?php else: ?>
    <footer>© <?= date('Y') ?> FlyHigh</footer>
<?php endif; ?>
<script src="<?= e(asset_url('js/app.js') . '?v=' . filemtime(__DIR__ . '/../../../public/assets/js/app.js')) ?>"></script>
</body>
</html>
