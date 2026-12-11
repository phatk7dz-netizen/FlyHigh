<?php if (!$reviews): ?>
    <p class="client-empty">Chưa có đánh giá khách hàng.</p>
<?php else: ?>
    <div class="client-card-grid">
        <?php foreach ($reviews as $review): ?>
            <article class="client-card">
                <p class="client-stars" aria-label="<?= (int) $review['rating'] ?> trên 5 sao">
                    <span aria-hidden="true"><?= str_repeat('★', (int) $review['rating']) ?></span>
                </p>
                <p><?= nl2br(e($review['content'])) ?></p>
                <strong><?= e($review['full_name']) ?></strong>
                <p><?= e($review['tour_name']) ?><?= $review['created_at'] ? ' · ' . e(format_date(substr($review['created_at'], 0, 10))) : '' ?></p>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
