<?php
$title = 'Khám phá tour';
$clientLayout = true;
require __DIR__ . '/../layouts/header.php';
$activeFilters = [];
foreach ($filters as $key => $value) {
    if ($key !== 'sort' && $value !== '') {
        $activeFilters[$key] = $value;
    }
}

$filterLabels = [
    'q' => 'Từ khóa: ',
    'destination' => 'Điểm đến: ',
    'min' => 'Từ ',
    'max' => 'Đến ',
    'departure' => 'Khởi hành ',
];
$destinationName = $activeFilters['destination'] ?? '';
if ($destinationName !== '') {
    foreach ($destinations as $destination) {
        if ((string) $destination['id'] === $destinationName) {
            $destinationName = $destination['name'] ?? $destinationName;
            break;
        }
    }
}
?>
<section class="client-container client-section tour-finder">
    <aside class="tour-filter-panel" aria-label="Bộ lọc tìm kiếm">
        <div class="tour-filter-title"><span aria-hidden="true">☷</span><h2>Bộ lọc tìm kiếm</h2><a href="<?= e(base_url('/tours')) ?>">Xóa bộ lọc</a></div>
        <form class="client-form tour-filter-form" method="get" action="<?= e(base_url('/tours')) ?>" role="search">
            <label>Từ khóa<input type="search" name="q" maxlength="200" value="<?= e($filters['q']) ?>" placeholder="Tên tour, điểm đến"></label>
            <fieldset><legend>Điểm đến</legend>
                <label class="tour-choice"><input type="radio" name="destination" value="" <?= $filters['destination'] === '' ? 'checked' : '' ?>> Tất cả điểm đến</label>
                <?php foreach ($destinations as $destination): ?>
                    <label class="tour-choice"><input type="radio" name="destination" value="<?= (int) $destination['id'] ?>" <?= $filters['destination'] === (string) $destination['id'] ? 'checked' : '' ?>> <?= e($destination['name']) ?></label>
                <?php endforeach; ?>
            </fieldset>
            <fieldset class="tour-price-filter" data-price-range data-max="100000000">
                <legend>Khoảng giá (VNĐ)</legend>
                <div class="tour-price-values"><output data-price-min-label></output><span>—</span><output data-price-max-label></output></div>
                <div class="tour-range-sliders">
                    <input type="range" min="0" max="100000000" step="500000" value="<?= e($filters['min'] !== '' ? $filters['min'] : '0') ?>" data-price-min aria-label="Giá thấp nhất">
                    <input type="range" min="0" max="100000000" step="500000" value="<?= e($filters['max'] !== '' ? $filters['max'] : '100000000') ?>" data-price-max aria-label="Giá cao nhất">
                </div>
                <input type="hidden" name="min" value="<?= e($filters['min']) ?>" data-price-min-input>
                <input type="hidden" name="max" value="<?= e($filters['max']) ?>" data-price-max-input>
                <small class="tour-price-hint">Kéo hai đầu thanh để chọn giá</small>
            </fieldset>
            <label>Thời gian tour<select name="days"><option value="">Tất cả thời lượng</option><?php foreach ([1,2,3,4,5,6,7] as $days): ?><option value="<?= $days ?>" <?= $filters['days'] === (string) $days ? 'selected' : '' ?>><?= $days ?> ngày</option><?php endforeach; ?></select></label>
            <label>Khởi hành từ<input type="date" name="departure" value="<?= e($filters['departure']) ?>"></label>
            <label>Số khách<input type="number" name="guests" min="1" max="50" value="<?= e($filters['guests']) ?>" placeholder="1"></label>
            <input type="hidden" name="sort" value="<?= e($filters['sort']) ?>">
            <button class="client-btn" type="submit">Tìm tour</button>
        </form>
    </aside>
    <div class="tour-results">
        <header class="tour-results-heading">
            <div><p class="client-eyebrow">FlyHigh · Chuyến đi đáng nhớ</p><h1>Tất cả tour du lịch</h1><p>Chọn hành trình phù hợp và bắt đầu chuyến phiêu lưu của bạn.</p></div>
            <form method="get" action="<?= e(base_url('/tours')) ?>" class="tour-sort-form">
                <?php foreach ($activeFilters as $key => $value): ?><input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>"><?php endforeach; ?>
                <label for="tour-sort">Sắp xếp</label><select id="tour-sort" name="sort" onchange="this.form.requestSubmit()"><option value="date" <?= $filters['sort'] === 'date' ? 'selected' : '' ?>>Khởi hành gần nhất</option><option value="price-asc" <?= $filters['sort'] === 'price-asc' ? 'selected' : '' ?>>Giá thấp nhất</option><option value="price-desc" <?= $filters['sort'] === 'price-desc' ? 'selected' : '' ?>>Giá cao nhất</option></select>
            </form>
        </header>
        <?php if ($activeFilters): ?>
            <div class="tour-active-filters"><span>Đang lọc:</span>
                <?php foreach ($activeFilters as $key => $value):
                    $label = $filterLabels[$key] ?? '';
                    if ($key === 'destination') {
                        $value = $destinationName;
                    } elseif ($key === 'min' || $key === 'max') {
                        $value = number_format((int) $value) . 'đ';
                    } elseif ($key === 'days') {
                        $value .= ' ngày';
                    } elseif ($key === 'guests') {
                        $value .= ' khách';
                    }
                ?><span class="tour-filter-chip"><?= e($label . $value) ?></span><?php endforeach; ?>
                <a href="<?= e(base_url('/tours')) ?>">Xóa tất cả</a>
            </div>
        <?php endif; ?>
        <?php if ($filterError !== null): ?><p class="notice error" role="alert"><?= e($filterError) ?></p>
        <?php elseif ($tours): ?><p class="tour-count">Tìm thấy <strong><?= (int) $count ?></strong> tour phù hợp</p><?php require __DIR__ . '/client-cards.php'; ?>
            <?php if ($pageCount > 1): ?><nav class="client-pagination" aria-label="Trang danh sách tour"><?php if ($page > 1): ?><a class="client-btn client-btn-outline" href="<?= e(base_url('/tours?' . http_build_query($activeFilters + ['sort' => $filters['sort'], 'page' => $page - 1]))) ?>">Trang trước</a><?php endif; ?><span>Trang <?= (int) $page ?> / <?= (int) $pageCount ?></span><?php if ($page < $pageCount): ?><a class="client-btn client-btn-outline" href="<?= e(base_url('/tours?' . http_build_query($activeFilters + ['sort' => $filters['sort'], 'page' => $page + 1]))) ?>">Trang sau</a><?php endif; ?></nav><?php endif; ?>
        <?php else: ?><p class="client-empty">Không tìm thấy tour phù hợp. Hãy thử thay đổi bộ lọc.</p><?php endif; ?>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
