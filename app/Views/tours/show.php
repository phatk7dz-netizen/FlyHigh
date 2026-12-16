<?php
$title = $tour['name'];
$clientLayout = true;
require __DIR__ . '/../layouts/header.php';
$photos = array_values(array_unique(array_filter(array_map('client_image_url', $tour['photos']))));
$fallback = client_destination_photo($tour['destination']);
$cover = $photos[0] ?? client_image_url($tour['destination_image']) ?? $fallback;
$galleryPhotos = array_slice($photos ?: array_filter([$cover]), 0, TOUR_IMAGE_LIMIT);
$photoCredits = [];
foreach ($galleryPhotos as $photo) {
    if ($credit = tour_image_credit($photo)) {
        $photoCredits[$photo] = $credit;
    }
}
$firstDeparture = $tour['departures'][0] ?? null;
?>
<div class="client-container tour-detail-page">
    <a class="client-back" href="<?= e(base_url('/tours')) ?>">← Tất cả tour</a>
    <section class="tour-detail-gallery" aria-label="Ảnh tour">
        <?php foreach ($galleryPhotos as $index => $photo): ?>
            <a class="tour-detail-photo <?= $index === 0 ? 'tour-detail-photo-main' : '' ?>" href="<?= e($photo) ?>" data-tour-photo aria-label="Xem ảnh <?= $index + 1 ?> của tour">
                <img src="<?= e($photo) ?>" alt="<?= e($photoCredits[$photo]['caption'] ?? ($index === 0 ? $tour['name'] : $tour['destination'])) ?>" <?= $index > 0 ? 'loading="lazy"' : '' ?> data-photo data-fallback="<?= e($fallback) ?>">
                <?php if ($index === 0): ?><span class="tour-detail-caption"><small><?= e($tour['destination']) ?> · <?= (int) $tour['duration_days'] ?> ngày</small><strong><?= e($tour['name']) ?></strong></span><?php endif; ?>
            </a>
        <?php endforeach; ?>
        <?php if (count($galleryPhotos) > 1): ?><span class="tour-gallery-more"><?= count($galleryPhotos) ?> ảnh</span><?php endif; ?>
    </section>
    <?php if ($galleryPhotos): ?>
        <dialog class="client-image-dialog" data-tour-gallery aria-label="Ảnh tour">
            <form method="dialog"><button class="client-btn" type="submit">Đóng ảnh</button></form>
            <img alt="<?= e($tour['name']) ?>" data-tour-gallery-image>
        </dialog>
    <?php endif; ?>
    <?php if ($photoCredits): ?>
        <details class="tour-photo-credits">
            <summary>Nguồn ảnh</summary>
            <ul>
                <?php foreach ($photoCredits as $credit): ?>
                    <li>
                        <a href="<?= e($credit['source']) ?>"><?= e($credit['caption']) ?></a>
                        · <?= e($credit['author']) ?> · <a href="<?= e($credit['licenseUrl']) ?>"><?= e($credit['license']) ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <small>Ảnh được điều chỉnh kích thước để hiển thị trên web.</small>
        </details>
    <?php endif; ?>

    <nav class="tour-detail-tabs" aria-label="Mục thông tin tour">
        <a href="#tong-quan">Tổng quan</a><a href="#lich-trinh">Lịch trình chi tiết</a><a href="#dich-vu">Giá &amp; Dịch vụ</a><a href="#lich-khoi-hanh">Lịch khởi hành</a><a href="#danh-gia">Đánh giá (<?= count($reviews) ?>)</a><a href="#chinh-sach">Chính sách &amp; Lưu ý</a>
    </nav>

    <div class="tour-detail-layout">
        <main class="tour-detail-content">
            <section class="tour-detail-panel" id="tong-quan">
                <p class="client-eyebrow">Hành trình khám phá</p>
                <h1><?= e($tour['name']) ?></h1>
                <div class="tour-detail-description"><?= nl2br(e($tour['description'])) ?></div>
                <div class="tour-highlight"><strong>Điểm nổi bật trong chuyến đi</strong><ul>
                    <li><span aria-hidden="true">✦</span><?= e($tour['destination']) ?> – trải nghiệm hành trình <?= (int) $tour['duration_days'] ?> ngày đáng nhớ.</li>
                    <li><span aria-hidden="true">✓</span>Lịch trình được thiết kế để bạn khám phá các điểm đến nổi bật.</li>
                    <?php if ($tour['included_services']): ?><li><span aria-hidden="true">✓</span><?= e($tour['included_services']) ?></li><?php endif; ?>
                </ul></div>
                <div class="tour-facts"><div><span>◷</span><small>Thời gian</small><strong><?= (int) $tour['duration_days'] ?> ngày</strong></div><div><span>⌖</span><small>Điểm đến</small><strong><?= e($tour['destination']) ?></strong></div><div><span>▣</span><small>Khởi hành</small><strong><?= $firstDeparture ? e(format_date($firstDeparture['departure_date'])) : 'Đang cập nhật' ?></strong></div></div>
            </section>

            <?php if ($tour['itineraries']): ?><section class="tour-detail-panel" id="lich-trinh"><p class="client-eyebrow">Khám phá từng ngày</p><h2>Lịch trình chi tiết</h2><div class="tour-itinerary-list">
                <?php foreach ($tour['itineraries'] as $day): ?><details><summary><span>Ngày <?= (int) $day['day_number'] ?></span><?= e($day['title']) ?></summary><p><?= nl2br(e($day['description'])) ?></p></details><?php endforeach; ?>
            </div></section><?php endif; ?>

            <section class="tour-detail-panel" id="dich-vu"><p class="client-eyebrow">Thông tin giá tour</p><h2>Giá &amp; Dịch vụ</h2>
                <?php if ($firstDeparture): ?><p>Giá người lớn từ <strong class="tour-price-highlight"><?= e(money($firstDeparture['adult_price'])) ?></strong> · Trẻ em <?= e(money($firstDeparture['child_price'])) ?></p><?php else: ?><p>Giá tour sẽ được cập nhật khi có lịch khởi hành mới.</p><?php endif; ?>
                <?php if ($tour['included_services']): ?><h3>Dịch vụ bao gồm</h3><p><?= nl2br(e($tour['included_services'])) ?></p><?php endif; ?>
                <?php if ($tour['excluded_services']): ?><h3>Dịch vụ không bao gồm</h3><p><?= nl2br(e($tour['excluded_services'])) ?></p><?php endif; ?>
            </section>

            <section class="tour-detail-panel" id="lich-khoi-hanh"><p class="client-eyebrow">Chọn ngày phù hợp</p><h2>Lịch khởi hành</h2>
                <?php if (!$tour['departures']): ?><p class="client-empty">Hiện chưa có lịch khởi hành còn chỗ.</p><?php else: ?><div class="tour-departure-list">
                    <?php foreach ($tour['departures'] as $departure): ?><article class="tour-departure-row"><div><strong><?= e(format_date($departure['departure_date'])) ?></strong><?php if ($departure['return_date']): ?><small>Ngày về <?= e(format_date($departure['return_date'])) ?></small><?php endif; ?><small>Còn <?= (int) $departure['seats_left'] ?> chỗ</small></div><div><small>Người lớn</small><strong><?= e(money($departure['adult_price'])) ?></strong></div><a class="client-btn" href="<?= e(base_url('/departures/' . $departure['id'] . '/book')) ?>">Chọn lịch này</a></article><?php endforeach; ?>
                </div><?php endif; ?>
            </section>

            <section class="tour-detail-panel" id="chinh-sach"><p class="client-eyebrow">Trước khi đặt tour</p><h2>Chính sách &amp; Lưu ý</h2><?php if ($tour['notes']): ?><p><?= nl2br(e($tour['notes'])) ?></p><?php endif; ?><a href="<?= e(base_url('/policies')) ?>">Xem chính sách đặt tour</a></section>
            <section class="tour-detail-panel" id="danh-gia"><p class="client-eyebrow">Chia sẻ từ khách hàng</p><h2>Đánh giá tour</h2><?php require __DIR__ . '/../client/review-cards.php'; ?></section>
        </main>

        <aside class="tour-booking-card" aria-label="Thông tin đặt tour">
            <div class="tour-booking-card-head"><small>Giá ưu đãi từ</small><?php if ($firstDeparture): ?><strong><?= e(money($firstDeparture['adult_price'])) ?><small>/ khách</small></strong><?php else: ?><strong>Đang cập nhật</strong><?php endif; ?></div>
            <?php if ($firstDeparture): ?><div class="tour-booking-details"><div><span>Ngày khởi hành</span><strong><?= e(format_date($firstDeparture['departure_date'])) ?></strong></div><div><span>Chỗ còn</span><strong><?= (int) $firstDeparture['seats_left'] ?> chỗ</strong></div><div><span>Thời lượng</span><strong><?= (int) $tour['duration_days'] ?> ngày</strong></div></div><a class="client-btn tour-book-now" href="<?= e(base_url('/departures/' . $firstDeparture['id'] . '/book')) ?>">Đặt tour ngay <span aria-hidden="true">→</span></a><small class="tour-booking-note">Chọn lịch khởi hành phù hợp trước khi đặt.</small><?php else: ?><p>Chưa có lịch khởi hành khả dụng cho tour này.</p><a class="client-btn tour-book-now" href="<?= e(base_url('/support')) ?>">Liên hệ tư vấn</a><?php endif; ?>
        </aside>
    </div>
</div>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
