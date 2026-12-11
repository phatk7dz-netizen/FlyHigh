<?php if (!$destinations): ?>
    <p class="client-empty">Chưa có điểm đến được công bố.</p>
<?php else: ?>
    <div class="client-card-grid client-destination-grid">
        <?php foreach ($destinations as $destination): ?>
            <?php
            $fallback = client_destination_photo($destination['name']);
            $photo = client_image_url($destination['image'] ?? null) ?? $fallback;
            ?>
            <a class="client-destination" href="<?= e(base_url('/tours?' . http_build_query(['destination' => $destination['id']]))) ?>">
                <?php if ($photo): ?><img src="<?= e($photo) ?>" alt="" loading="lazy" decoding="async" data-photo data-fallback="<?= e($fallback) ?>"><?php endif; ?>
                <span><strong><?= e($destination['name']) ?></strong><small><?= (int) $destination['tour_count'] ?> tour</small></span>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
