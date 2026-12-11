<?php
$title = $article['title'];
$clientLayout = true;
require __DIR__ . '/../layouts/header.php';
$photo = client_image_url($article['thumbnail']);
$tourPhotos = $tour ? array_values(array_unique(array_filter(array_map('client_image_url', $tour['photos'])))) : [];
$tourFallback = $tour ? client_destination_photo($tour['destination']) : null;
$tourCover = $tourPhotos[0] ?? ($tour ? client_image_url($tour['destination_image']) : null) ?? $tourFallback;
?>
<div class="client-container client-section article-detail-page">
    <a class="client-back" href="<?= e(base_url('/articles')) ?>">← Cẩm nang du lịch</a>
    <article class="article-story">
        <header class="article-story-heading">
            <p class="client-eyebrow">Cẩm nang du lịch · FlyHigh</p>
            <h1><?= e($article['title']) ?></h1>
            <?php if ($article['summary']): ?><p class="article-story-summary"><?= e($article['summary']) ?></p><?php endif; ?>
        </header>
        <?php if ($photo): ?><img class="article-story-cover" src="<?= e($photo) ?>" alt="" data-photo><?php endif; ?>
        <div class="article-story-content"><?= nl2br(e($article['content'])) ?></div>
    </article>

    <?php if ($tour): ?>
        <section class="article-tour-detail" aria-labelledby="article-tour-title">
            <header class="article-tour-heading">
                <p class="client-eyebrow">Hành trình được nhắc đến trong bài</p>
                <h2 id="article-tour-title">Thông tin đầy đủ về tour</h2>
                <p>Thông tin dưới đây lấy từ tour đang được mở bán trên FlyHigh.</p>
            </header>

            <div class="article-tour-hero">
                <?php if ($tourCover): ?><img src="<?= e($tourCover) ?>" alt="<?= e($tour['name']) ?>" data-photo data-fallback="<?= e($tourFallback) ?>"><?php endif; ?>
                <div><p class="client-eyebrow"><?= e($tour['destination']) ?> · <?= (int) $tour['duration_days'] ?> ngày</p><h3><?= e($tour['name']) ?></h3><p><?= nl2br(e($tour['description'])) ?></p><a class="client-btn" href="<?= e(base_url('/tour/' . $tour['id'])) ?>">Mở trang chi tiết tour <span aria-hidden="true">→</span></a></div>
            </div>

            <?php if (count($tourPhotos) > 1): ?><div class="article-tour-gallery" aria-label="Ảnh tour"><?php foreach (array_slice($tourPhotos, 1, 4) as $tourPhoto): ?><figure><img src="<?= e($tourPhoto) ?>" alt="Ảnh tour <?= e($tour['destination']) ?>" loading="lazy" data-photo data-fallback="<?= e($tourFallback) ?>"><figcaption><strong><?= e($tour['destination']) ?></strong><span><?= e($tour['name']) ?></span></figcaption></figure><?php endforeach; ?></div><?php endif; ?>

            <?php if ($tour['itineraries']): ?>
                <section class="article-tour-section" id="article-tour-itinerary"><div class="article-tour-section-heading"><span>01</span><div><p class="client-eyebrow">Lịch trình từng ngày</p><h3>Lịch trình tour</h3></div></div><div class="article-tour-itinerary">
                    <?php foreach ($tour['itineraries'] as $day): ?><details><summary><span>Ngày <?= (int) $day['day_number'] ?></span><?= e($day['title']) ?></summary><p><?= nl2br(e($day['description'])) ?></p></details><?php endforeach; ?>
                </div></section>
            <?php endif; ?>

            <?php if ($tour['included_services'] || $tour['excluded_services'] || $tour['notes']): ?>
                <section class="article-tour-section"><div class="article-tour-section-heading"><span>02</span><div><p class="client-eyebrow">Trước khi đặt</p><h3>Dịch vụ và lưu ý</h3></div></div><div class="article-tour-services">
                    <?php if ($tour['included_services']): ?><article><h4>Dịch vụ bao gồm</h4><p><?= nl2br(e($tour['included_services'])) ?></p></article><?php endif; ?>
                    <?php if ($tour['excluded_services']): ?><article><h4>Dịch vụ không bao gồm</h4><p><?= nl2br(e($tour['excluded_services'])) ?></p></article><?php endif; ?>
                    <?php if ($tour['notes']): ?><article><h4>Lưu ý</h4><p><?= nl2br(e($tour['notes'])) ?></p></article><?php endif; ?>
                </div></section>
            <?php endif; ?>

            <section class="article-tour-section"><div class="article-tour-section-heading"><span>03</span><div><p class="client-eyebrow">Giá và ngày đi</p><h3>Lịch khởi hành</h3></div></div>
                <?php if ($tour['departures']): ?><div class="article-tour-departures">
                    <?php foreach ($tour['departures'] as $departure): ?><article><div><small>Ngày khởi hành</small><strong><?= e(format_date($departure['departure_date'])) ?></strong><?php if ($departure['return_date']): ?><small>Ngày về <?= e(format_date($departure['return_date'])) ?></small><?php endif; ?></div><div><small>Giá người lớn</small><strong><?= e(money($departure['adult_price'])) ?></strong><small>Trẻ em <?= e(money($departure['child_price'])) ?></small></div><div><small>Chỗ còn</small><strong><?= (int) $departure['seats_left'] ?></strong></div><a class="client-btn" href="<?= e(base_url('/departures/' . $departure['id'] . '/book')) ?>">Đặt tour</a></article><?php endforeach; ?>
                </div><?php else: ?><p class="client-empty">Hiện chưa có lịch khởi hành còn chỗ. <a href="<?= e(base_url('/support')) ?>">Liên hệ FlyHigh</a> để được tư vấn.</p><?php endif; ?>
            </section>
        </section>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
