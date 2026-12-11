<?php
$title = 'Trang chủ';
$clientLayout = true;
require __DIR__ . '/layouts/header.php';
?>
<section class="client-hero">
    <img class="client-hero-photo" src="<?= e(asset_url('images/client/halong.jpg')) ?>" alt="" fetchpriority="high">
    <div class="client-container client-hero-content">
        <h1>Khám phá Việt Nam<br><span>theo cách của bạn.</span></h1>
        <p>Từ vịnh biển đến bản làng vùng cao. Tìm tour phù hợp, xem lịch khởi hành và giá trước khi đặt.</p>
        <a class="client-btn client-btn-gold" href="#tim-tour">Tìm tour <span aria-hidden="true">↓</span></a>
        <span class="client-hero-caption">Vịnh Hạ Long, Quảng Ninh</span>
    </div>
</section>
<div class="client-container client-search-dock" id="tim-tour">
    <form class="client-search client-home-search" method="get" action="<?= e(base_url('/tours')) ?>" role="search">
            <label for="home-tour-search">
                Bạn muốn đi đâu?
                <input id="home-tour-search" type="search" name="q" maxlength="200" placeholder="Nhập tên tour hoặc điểm đến">
            </label>
            <label for="home-departure">Ngày khởi hành
                <input id="home-departure" type="date" name="departure">
            </label>
            <label for="home-guests">Số khách
                <input id="home-guests" type="number" name="guests" min="1" max="50" value="1">
            </label>
            <button class="client-btn" type="submit">Tìm hành trình <span aria-hidden="true">→</span></button>
    </form>
</div>

<section class="client-container client-section client-featured">
    <div class="client-section-heading">
        <div>
            <h2>Hành trình nổi bật</h2>
            <p>Chọn một chuyến đi và xem lịch khởi hành còn chỗ.</p>
        </div>
        <a class="client-btn client-btn-outline" href="<?= e(base_url('/tours')) ?>">Tất cả tour <span aria-hidden="true">→</span></a>
    </div>
    <?php if ($tours): ?>
        <?php require __DIR__ . '/tours/client-cards.php'; ?>
    <?php else: ?>
        <p class="client-empty">Hiện chưa có tour được công bố.</p>
    <?php endif; ?>
</section>

<section id="diem-den" class="client-container client-section client-destinations">
    <div class="client-section-heading">
        <h2>Điểm đến được yêu mến</h2>
        <a class="client-btn client-btn-outline" href="<?= e(base_url('/destinations')) ?>">Tất cả điểm đến <span aria-hidden="true">→</span></a>
    </div>
    <?php require __DIR__ . '/client/destination-cards.php'; ?>
</section>

<section class="client-section client-section-soft">
    <div class="client-container">
        <h2>Đặt chuyến đi trong ba bước</h2>
        <div class="client-card-grid">
            <article class="client-card"><h3>Chọn hành trình</h3><p>Tìm tour và xem lịch khởi hành phù hợp.</p></article>
            <article class="client-card"><h3>Nhập thông tin đặt tour</h3><p>Điền thông tin liên hệ và danh sách hành khách.</p></article>
            <article class="client-card"><h3>Thanh toán đặt cọc</h3><p>Quét mã QR và theo dõi trạng thái đơn trong tài khoản.</p></article>
        </div>
    </div>
</section>

<?php if ($reviews): ?>
<section class="client-container client-section">
    <div class="client-section-heading">
        <h2>Những ký ức mang về</h2>
        <a class="client-btn client-btn-outline" href="<?= e(base_url('/reviews')) ?>">Xem đánh giá</a>
    </div>
    <?php require __DIR__ . '/client/review-cards.php'; ?>
</section>
<?php endif; ?>

<?php if ($articles): ?>
<section class="client-section client-section-soft">
    <div class="client-container">
        <div class="client-section-heading">
            <h2>Cẩm nang du lịch</h2>
            <a class="client-btn client-btn-outline" href="<?= e(base_url('/articles')) ?>">Đọc bài viết</a>
        </div>
        <?php require __DIR__ . '/client/article-cards.php'; ?>
    </div>
</section>
<?php endif; ?>

<section class="client-container client-section">
    <div class="client-section-heading">
        <h2>Câu hỏi thường gặp</h2>
        <a class="client-btn client-btn-outline" href="<?= e(base_url('/policies')) ?>">Chính sách đặt tour</a>
    </div>
    <?php require __DIR__ . '/client/faq.php'; ?>
</section>
<?php require __DIR__ . '/layouts/footer.php'; ?>
