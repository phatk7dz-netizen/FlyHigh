<?php $title = $tour['name']; require __DIR__ . '/../layouts/header.php'; ?>
<h1><?= e($tour['name']) ?></h1>
<p><?= e($tour['destination']) ?> · <?= e($tour['duration_days']) ?> ngày</p>
<p><?= nl2br(e($tour['description'])) ?></p>
<h2>Lịch khởi hành</h2>
<?php if (!$tour['departures']): ?><p>Hiện chưa có đợt khởi hành còn chỗ.</p><?php endif; ?>
<section class="grid">
    <?php foreach ($tour['departures'] as $departure): ?>
        <article>
            <h3><?= e(format_date($departure['departure_date'])) ?></h3>
            <?php if ($departure['return_date']): ?><p>Ngày về <?= e(format_date($departure['return_date'])) ?></p><?php endif; ?>
            <p>Còn <?= e($departure['seats_left']) ?> chỗ</p>
            <p>Người lớn <?= e(money($departure['adult_price'])) ?><br>Trẻ em <?= e(money($departure['child_price'])) ?></p>
            <a class="button" href="<?= e(base_url('/departures/' . $departure['id'] . '/book')) ?>">Chọn ngày này</a>
        </article>
    <?php endforeach; ?>
</section>
<?php if ($tour['itineraries']): ?>
    <h2>Lịch trình</h2>
    <?php foreach ($tour['itineraries'] as $day): ?>
        <article><h3>Ngày <?= e($day['day_number']) ?> · <?= e($day['title']) ?></h3><p><?= nl2br(e($day['description'])) ?></p></article>
    <?php endforeach; ?>
<?php endif; ?>
<?php foreach (['included_services' => 'Dịch vụ bao gồm', 'excluded_services' => 'Dịch vụ không bao gồm', 'notes' => 'Lưu ý'] as $key => $label): ?>
    <?php if ($tour[$key]): ?><h2><?= e($label) ?></h2><p><?= nl2br(e($tour[$key])) ?></p><?php endif; ?>
<?php endforeach; ?>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
