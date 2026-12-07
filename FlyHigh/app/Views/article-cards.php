<?php if (!$articles): ?>
    <p class="empty">Chưa có bài viết được xuất bản.</p>
<?php else: ?>
<div class="article-grid">
    <?php foreach ($articles as $key => $item): ?>
        <article>
            <a class="article-link" href="<?= $url('/articles/' . $key) ?>">
                <img loading="lazy" src="<?= $imageUrl($item['image']) ?>" alt="">
                <h2 class="article-card-title"><?= $escape($item['title']) ?></h2>
                    <?php if ($item['published_at']): ?><p class="eyebrow"><?= $formatDate($item['published_at']) ?></p><?php endif; ?>
            </a>
            <p><?= $escape($item['summary'] ?: mb_strimwidth(trim(strip_tags($item['content'])), 0, 180, '…', 'UTF-8')) ?></p>
        </article>
    <?php endforeach; ?>
</div>
<?php endif; ?>
