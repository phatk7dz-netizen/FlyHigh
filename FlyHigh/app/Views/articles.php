<?php
$pageTitle = $article['title'] ?? 'Cẩm nang du lịch';
require __DIR__ . '/layouts/header.php';
?>
<?php if ($article): ?>
    <article class="section container prose">
        <a class="back-link" href="<?= $url('/articles') ?>">Cẩm nang du lịch</a>
        <?php if ($article['published_at']): ?><p class="eyebrow"><?= $formatDate($article['published_at']) ?></p><?php endif; ?>
        <h1><?= $escape($article['title']) ?></h1>
        <img class="article-cover" src="<?= $imageUrl($article['image']) ?>" alt="">
        <p><?= nl2br($escape($article['content'])) ?></p>
    </article>
<?php elseif ($id !== null): ?>
    <section class="section container"><h1>Không tìm thấy bài viết</h1></section>
<?php else: ?>
    <section class="section container">
        <div class="section-heading"><h1>Cẩm nang du lịch</h1></div>
        <?php require __DIR__ . '/article-cards.php'; ?>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/layouts/footer.php'; ?>
