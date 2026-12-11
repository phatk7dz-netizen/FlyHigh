<div class="client-card-grid">
    <?php foreach ($tours as $tour): ?>
        <?php
        $link = base_url('/tour/' . $tour['id']);
        $fallback = client_destination_photo($tour['destination']);
        $photo = client_image_url($tour['image']) ?? client_image_url($tour['destination_image']) ?? $fallback;
        ?>
        <article class="client-card client-tour-card">
            <a class="client-tour-media" href="<?= e($link) ?>" tabindex="-1" aria-hidden="true">
                <?php if ($photo): ?><img src="<?= e($photo) ?>" alt="" loading="lazy" decoding="async" data-photo data-fallback="<?= e($fallback) ?>"><?php endif; ?>
                <span><?= (int) $tour['duration_days'] ?> ngày</span>
            </a>
            <div class="client-card-content">
                <p class="client-eyebrow"><?= e($tour['destination']) ?></p>
                <h3><a href="<?= e($link) ?>"><?= e($tour['name']) ?></a></h3>
                <?php if ($tour['next_departure']): ?><p>Khởi hành gần nhất: <?= e(format_date($tour['next_departure'])) ?></p><?php endif; ?>
                <div class="client-tour-bottom">
                    <?php if ($tour['from_price'] !== null): ?>
                        <span><small>Từ / người lớn</small><strong><?= e(money($tour['from_price'])) ?></strong></span>
                    <?php else: ?>
                        <small>Chưa có lịch mở bán</small>
                    <?php endif; ?>
                    <a class="client-btn client-btn-outline" href="<?= e($link) ?>" aria-label="<?= e('Xem tour ' . $tour['name']) ?>">Xem tour <span aria-hidden="true">→</span></a>
                </div>
            </div>
        </article>
    <?php endforeach; ?>
</div>
