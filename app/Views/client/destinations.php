<?php
$title = 'Điểm đến';
$clientLayout = true;
require __DIR__ . '/../layouts/header.php';
?>
<section class="client-container client-section">
    <h1>Điểm đến phổ biến</h1>
    <p>Chọn một điểm đến để xem các tour phù hợp.</p>
    <?php require __DIR__ . '/destination-cards.php'; ?>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
