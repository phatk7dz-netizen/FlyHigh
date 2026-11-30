<?php $title = 'Danh sách tour'; require __DIR__ . '/../layouts/header.php'; ?>
<h1>Khám phá tour</h1>
<form method="get" action="<?= e(base_url('/tours')) ?>">
    <input name="q" value="<?= e($search) ?>" aria-label="Tìm tour hoặc điểm đến" placeholder="Tên tour hoặc điểm đến">
    <button>Tìm kiếm</button>
</form>
<?php if (!$tours): ?>
    <p><?= $search === '' ? 'Hiện chưa có tour được công bố.' : 'Không tìm thấy tour phù hợp.' ?></p>
<?php endif; ?>
<section class="grid">
    <?php foreach ($tours as $tour): ?>
        <article>
            <h2><?= e($tour['name']) ?></h2>
            <p><?= e($tour['destination']) ?> · <?= e($tour['duration_days']) ?> ngày</p>
            <p><?= $tour['from_price'] === null ? 'Chưa có lịch mở bán' : 'Từ ' . e(money($tour['from_price'])) . ' / người lớn' ?></p>
            <a href="<?= e(base_url('/tour/' . $tour['id'])) ?>">Xem chi tiết</a>
        </article>
    <?php endforeach; ?>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
