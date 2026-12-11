<?php
$title = 'Hỗ trợ khách hàng';
$clientLayout = true;
require __DIR__ . '/../layouts/header.php';
?>
<section class="client-container client-section">
    <h1>Gửi yêu cầu hỗ trợ</h1>
    <form class="client-form client-profile" method="post" action="<?= e(base_url('/support')) ?>">
        <?= csrf_field() ?>
        <label for="support-type">Loại yêu cầu</label>
        <select id="support-type" name="request_type" required>
            <?php foreach ($types as $value => $label): ?>
                <option value="<?= e($value) ?>"><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
        <label for="support-content">Nội dung</label>
        <textarea id="support-content" name="content" rows="6" maxlength="5000" required></textarea>
        <button class="client-btn" type="submit">Gửi yêu cầu</button>
    </form>
    <h2>Yêu cầu của tôi</h2>
    <?php if (!$requests): ?>
        <p class="client-empty">Bạn chưa gửi yêu cầu hỗ trợ nào.</p>
    <?php else: ?>
        <div class="client-card-grid">
            <?php foreach ($requests as $request): ?>
                <article class="client-card">
                    <h3><?= e($types[$request['request_type']] ?? 'Hỗ trợ') ?> #<?= (int) $request['id'] ?></h3>
                    <p class="client-status"><?= e(match ($request['status']) {
                        'processing' => 'Đang xử lý', 'resolved' => 'Đã giải quyết',
                        'new', 'pending' => 'Chờ xử lý', default => status_label($request['status']),
                    }) ?></p>
                    <p><?= nl2br(e($request['content'])) ?></p>
                    <?php if ($request['staff_note']): ?><p><strong>Phản hồi của nhân viên</strong><br><?= nl2br(e($request['staff_note'])) ?></p><?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
