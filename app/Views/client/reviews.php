<?php
$title = 'Đánh giá khách hàng';
$clientLayout = true;
require __DIR__ . '/../layouts/header.php';
?>
<section class="client-container client-section">
    <h1>Khách hàng nói gì?</h1>
    <p>Những chia sẻ sau mỗi hành trình cùng FlyHigh.</p>
    <?php require __DIR__ . '/review-cards.php'; ?>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
