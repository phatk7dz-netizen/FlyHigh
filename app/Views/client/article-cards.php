<?php if (!$articles): ?>
    <p class="client-empty">Chưa có bài viết được xuất bản.</p>
<?php else: ?>
    <div class="client-card-grid article-post-grid">
        <?php foreach ($articles as $item): ?>
            <?php $photo = client_image_url($item['display_thumbnail'] ?? $item['thumbnail']); ?>
            <article class="client-card client-tour-card article-post-card" data-article-card data-destination-id="<?= e($item['destination_id'] ?? '') ?>">
                <?php if ($photo): ?><a class="article-post-image-link" href="<?= e(base_url('/articles/' . $item['id'])) ?>" aria-label="<?= e('Đọc bài viết ' . $item['title']) ?>"><img src="<?= e($photo) ?>" alt="" loading="lazy" data-photo></a><?php endif; ?>
                <div class="client-card-content">
                    <?php if (!empty($item['destination'])): ?><p class="article-post-destination"><?= e($item['destination']) ?></p><?php endif; ?>
                    <h3><a href="<?= e(base_url('/articles/' . $item['id'])) ?>"><?= e($item['title']) ?></a></h3>
                    <?php if ($item['summary']): ?><p><?= e($item['summary']) ?></p><?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
