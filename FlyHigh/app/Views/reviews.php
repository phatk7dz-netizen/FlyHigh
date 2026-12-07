<?php if (!$reviews): ?>
    <p class="empty">Chưa có đánh giá khách hàng.</p>
<?php else: ?>
    <p class="result-count">
        <?= number_format(array_sum(array_column($reviews, 'rating')) / count($reviews), 1, ',', '.') ?>/5
        · <?= count($reviews) ?> <?= isset($tour) ? 'đánh giá' : 'đánh giá gần đây' ?>
    </p>
    <div class="review-grid">
        <?php foreach ($reviews as $review): ?>
            <article class="review">
                <div class="stars" aria-label="<?= (int) $review['rating'] ?> trên 5 sao">
                    <span aria-hidden="true"><?= str_repeat('★', (int) $review['rating']) ?></span>
                </div>
                <p><?= nl2br($escape($review['content'])) ?></p>
                <div class="review-author"><div><strong><?= $escape($review['full_name']) ?></strong>
                    <?php if ($review['created_at']): ?><small><?= $formatDate($review['created_at']) ?></small><?php endif; ?>
                </div></div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>