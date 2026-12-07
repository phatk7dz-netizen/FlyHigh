<?php if (!$tours): ?>
    <p class="empty">Không tìm thấy tour phù hợp.</p>
<?php else: ?>
    <div class="tour-grid">
        <?php foreach ($tours as $card): ?>
            <article class="tour-card">
                <a class="tour-photo" href="<?= $url('/tours/' . $card['id']) ?>">
                    <img src="<?= $imageUrl($card['image']) ?>" alt="<?= $escape($card['location']) ?>">
                    <span class="tag"><?= $card['days'] ?> ngày</span>
                </a>
                <div class="tour-content">
                    <p class="meta"><?= $escape($card['location']) ?></p>
                    <h3><a href="<?= $url('/tours/' . $card['id']) ?>"><?= $escape($card['title']) ?></a></h3>
                    <div class="departure">
                        <?php if (isset($card['date'])): ?>
                            <span>Khởi hành <?= $formatDate($card['date']) ?></span>
                            <span><?= $card['seats'] > 0 ? 'Còn ' . $card['seats'] . ' chỗ' : 'Hết chỗ' ?></span>
                        <?php else: ?>
                            <span>Chưa có lịch phù hợp</span>
                        <?php endif; ?>
                    </div>
                    <div class="tour-bottom">
                        <?php if (isset($card['price'])): ?>
                            <div><small>Giá từ / người lớn</small><strong><?= $money($card['price']) ?></strong></div>
                        <?php endif; ?>
                        <a class="btn outline" href="<?= $url('/tours/' . $card['id']) ?>">Xem tour</a>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
