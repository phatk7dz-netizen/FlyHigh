<?php
$pageTitle = 'Tour du lịch';
require __DIR__ . '/../layouts/header.php';
?>
<section class="section container">
    <div class="section-heading"><h1>Tour du lịch</h1></div>
    <form class="filter-form" method="get" action="<?= $url('/tours') ?>">
        <label>Tìm kiếm<input type="search" name="q" value="<?= $escape($filters['q']) ?>" placeholder="Tên tour hoặc điểm đến"></label>
        <label>Điểm đến
            <select name="destination">
                <option value="">Tất cả</option>
                <?php foreach ($destinations as $option): $location = $option['location']; ?>
                    <option value="<?= $escape($location) ?>" <?= $filters['destination'] === $location ? 'selected' : '' ?>><?= $escape($location) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Giá từ (₫)<input type="number" name="min" min="0" value="<?= $escape($filters['min']) ?>"></label>
        <label>Giá đến (₫)<input type="number" name="max" min="0" value="<?= $escape($filters['max']) ?>"></label>
        <label>Số ngày<input type="number" name="days" min="1" value="<?= $escape($filters['days']) ?>"></label>
        <label>Khởi hành từ<input type="date" name="departure" value="<?= $escape($filters['departure']) ?>"></label>
        <label>Số khách<input type="number" name="guests" min="1" value="<?= $escape($filters['guests']) ?>"></label>
        <label>Sắp xếp
            <select name="sort">
                <?php foreach (['date' => 'Khởi hành gần nhất', 'price-asc' => 'Giá thấp đến cao', 'price-desc' => 'Giá cao đến thấp'] as $value => $label): ?>
                    <option value="<?= $value ?>" <?= $filters['sort'] === $value ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="filter-actions"><button class="btn primary">Áp dụng</button><a class="btn outline" href="<?= $url('/tours') ?>">Xóa bộ lọc</a></div>
    </form>
    <?php if ($filterError): ?>
        <p class="empty" role="alert"><?= $escape($filterError) ?></p>
    <?php else: ?>
        <p class="result-count"><?= $totalTours ?> tour</p>
        <?php require __DIR__ . '/cards.php'; ?>
        <?php if ($pageCount > 1): ?>
            <nav class="pagination" aria-label="Trang danh sách tour">
                <?php if ($page > 1): ?><a class="btn outline" href="<?= $url('/tours?' . http_build_query($filters + ['page' => $page - 1])) ?>">Trang trước</a><?php endif; ?>
                <span>Trang <?= $page ?> / <?= $pageCount ?></span>
                <?php if ($page < $pageCount): ?><a class="btn outline" href="<?= $url('/tours?' . http_build_query($filters + ['page' => $page + 1])) ?>">Trang sau</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
