<?php require __DIR__ . '/../layouts/header.php'; ?>
<section class="section container account-panel"><p class="eyebrow">HỖ TRỢ</p><h1>Gửi yêu cầu hỗ trợ</h1>
<form method="post" action="<?= $url('/support') ?>"><?= csrf_field() ?>
<label>Loại yêu cầu<select name="request_type"><option value="booking">Đặt tour</option><option value="payment">Thanh toán</option><option value="change">Thay đổi thông tin</option><option value="general">Khác</option></select></label>
<label>Nội dung<textarea name="content" rows="7" maxlength="5000" required></textarea></label><button class="btn primary">Gửi yêu cầu</button></form></section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
