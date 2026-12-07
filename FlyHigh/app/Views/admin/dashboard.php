<?php require __DIR__ . '/../layouts/header.php'; ?>
<section class="section container admin-dashboard">
    <div class="benefit-grid"><div class="benefit"><h3><?= (int)$metrics['tours'] ?> tour đang bán</h3></div><div class="benefit"><h3><?= (int)$metrics['bookings'] ?> đơn trong tháng</h3></div><div class="benefit"><h3><?= (int)$metrics['pending'] ?> đơn chờ xử lý</h3></div><div class="benefit"><h3><?= (int)$metrics['customers'] ?> khách hàng</h3></div><div class="benefit"><h3>Doanh thu thực thu <?= e(money($metrics['revenue'])) ?></h3></div></div>
    <p>Đơn thanh toán nốt quá hạn: <strong><?= (int)$metrics['overdue'] ?></strong></p>
    <p><a class="btn primary" href="<?= $url('/admin/bookings') ?>">Quản lý đơn (<?= (int)$metrics['pending'] ?> chờ xử lý)</a> <a class="btn outline" href="<?= $url('/admin/support') ?>">Yêu cầu hỗ trợ (<?= (int)$metrics['support'] ?> mới)</a> <a class="btn outline" href="<?= $url('/admin/catalog') ?>">Quản lý tour và lịch</a> <a class="btn outline" href="<?= $url('/admin/manage') ?>">Bài viết, khách hàng, chính sách, cấu hình</a></p>
    <p class="eyebrow">KHU VỰC QUẢN TRỊ</p>
    <h1>Bảng điều khiển</h1>
    <p>Xin chào <?= $escape($_SESSION['user']['name'] ?? '') ?>. Bạn đang đăng nhập với quyền quản trị viên.</p>
    <div class="home-panels">
        <a class="home-panel" href="<?= $url('/admin/payments') ?>"><span>00</span><h3>Thanh toán</h3><p>Kiểm tra và xác nhận giao dịch khách hàng gửi lên.</p><b>Mở giao dịch →</b></a>
        <a class="home-panel" href="<?= $url('/admin/cancellations') ?>"><span>04</span><h3>Yêu cầu hủy</h3><p>Duyệt yêu cầu hủy và tạo đề xuất hoàn tiền theo chính sách.</p><b>Mở yêu cầu →</b></a>
        <a class="home-panel" href="<?= $url('/admin/refunds') ?>"><span>05</span><h3>Hoàn tiền</h3><p>Ghi nhận số tiền thực tế đã hoàn cho khách hàng.</p><b>Mở hoàn tiền →</b></a>
        <a class="home-panel" href="<?= $url('/tours') ?>"><span>01</span><h3>Quản lý tour</h3><p>Xem danh sách hành trình đang có.</p><b>Mở danh sách →</b></a>
        <a class="home-panel" href="<?= $url('/destinations') ?>"><span>02</span><h3>Điểm đến</h3><p>Kiểm tra nội dung các điểm đến.</p><b>Xem điểm đến →</b></a>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
