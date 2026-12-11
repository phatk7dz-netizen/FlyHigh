<?php
$title = 'Cẩm nang du lịch';
$clientLayout = true;
require __DIR__ . '/../layouts/header.php';
$articleCounts = [];
$destinationPhotos = [];
foreach ($articles as $item) {
    if (!$item['destination_id']) continue;
    $key = (string) $item['destination_id'];
    $articleCounts[$key] = ($articleCounts[$key] ?? 0) + 1;
    $destinationPhotos[$key] ??= client_image_url($item['display_thumbnail']) ?? client_destination_photo($item['destination']);
}
?>
<div class="client-container client-section article-library">
    <header class="article-library-hero">
        <p class="client-eyebrow">FlyHigh · Cẩm nang du lịch</p>
        <h1>Cẩm nang du lịch từ A đến Z</h1>
        <p>Gợi ý hành trình, kinh nghiệm chuẩn bị và những lưu ý hữu ích cho chuyến đi sắp tới.</p>
    </header>

    <?php if ($destinations): ?>
        <section class="article-library-section" aria-labelledby="article-destinations-title">
            <div class="article-library-section-heading"><div><p class="client-eyebrow">Chọn điểm đến</p><h2 id="article-destinations-title">Khám phá theo điểm đến</h2></div><a href="<?= e(base_url('/tours')) ?>">Xem tất cả tour <span aria-hidden="true">→</span></a></div>
            <div class="article-destination-strip">
                <?php foreach ($destinations as $destination): ?>
                    <?php $destinationId = (string) $destination['id']; $destinationPhoto = client_image_url($destination['image']) ?? ($destinationPhotos[$destinationId] ?? client_destination_photo($destination['name'])); ?>
                    <a class="article-destination-card" href="<?= e(base_url('/tours?' . http_build_query(['destination' => $destination['id']]))) ?>">
                        <?php if ($destinationPhoto): ?><img src="<?= e($destinationPhoto) ?>" alt="" loading="lazy" data-photo><?php endif; ?>
                        <span><strong><?= e($destination['name']) ?></strong><small><?= (int) ($destination['tour_count'] ?? 0) ?> tour · <?= (int) ($articleCounts[$destinationId] ?? 0) ?> bài viết</small></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <section class="article-library-section article-inspiration" aria-labelledby="article-inspiration-title">
        <div class="article-library-section-heading"><div><p class="client-eyebrow">Kinh nghiệm và cảm hứng</p><h2 id="article-inspiration-title">Bài viết du lịch</h2></div><span class="article-total-count"><?= count($articles) ?> bài viết</span></div>
        <div class="article-filter-chips" data-article-filters aria-label="Lọc bài viết theo điểm đến">
            <button type="button" class="is-active" data-article-filter="all" aria-pressed="true">Tất cả</button>
            <?php foreach ($destinations as $destination): ?><?php if (!empty($articleCounts[(string) $destination['id']])): ?><button type="button" data-article-filter="<?= (int) $destination['id'] ?>" aria-pressed="false"><?= e($destination['name']) ?></button><?php endif; ?><?php endforeach; ?>
        </div>
        <?php require __DIR__ . '/article-cards.php'; ?>
    </section>

    <?php if ($featuredTours): ?>
        <section class="article-library-section article-featured-tours" aria-labelledby="article-featured-title">
            <div class="article-library-section-heading"><div><p class="client-eyebrow">Đọc xong, chọn hành trình</p><h2 id="article-featured-title">Tour khởi hành sắp tới</h2></div><a href="<?= e(base_url('/tours')) ?>">Tìm thêm tour <span aria-hidden="true">→</span></a></div>
            <?php $tours = $featuredTours; ?>
            <?php require __DIR__ . '/../tours/client-cards.php'; ?>
        </section>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
