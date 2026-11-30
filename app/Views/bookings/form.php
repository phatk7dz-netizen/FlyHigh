<?php $title = 'Đặt tour'; require __DIR__ . '/../layouts/header.php'; ?>
<a href="<?= e(base_url('/tour/' . $departure['tour_id'])) ?>">Quay lại chi tiết tour</a>
<h1>Đặt tour <?= e($departure['tour_name']) ?></h1>
<p>Khởi hành <?= e(format_date($departure['departure_date'])) ?> · Còn <?= e($departure['seats_left']) ?> chỗ</p>
<p>Người lớn <?= e(money($departure['adult_price'])) ?> · Trẻ em <?= e(money($departure['child_price'])) ?></p>
<?php if ($error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($departure['available']): ?>
    <form method="post" class="panel fields" data-booking-form
          data-adult-price="<?= e($departure['adult_price']) ?>" data-child-price="<?= e($departure['child_price']) ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="nonce" value="<?= e($nonce) ?>">
        <input type="hidden" name="signature" value="<?= e($signature) ?>">
        <h2>Thông tin liên hệ</h2>
        <label>Họ và tên <input name="contact_name" required maxlength="150" autocomplete="name" value="<?= e($contactName) ?>"></label>
        <label>Email <input name="contact_email" type="email" required maxlength="190" autocomplete="email" value="<?= e($email) ?>"></label>
        <label>Số điện thoại <input name="contact_phone" type="tel" required maxlength="30" autocomplete="tel" value="<?= e($phone) ?>"></label>
        <h2>Hành khách</h2>
        <label>Số người lớn <input name="adult_count" type="number" required min="1" max="<?= e(min(50, (int)$departure['seats_left'])) ?>" value="<?= e($adults) ?>"></label>
        <label>Họ tên hành khách
            <textarea name="passengers" rows="5" required maxlength="7550" aria-describedby="passengers-help"><?= e($names) ?></textarea>
        </label>
        <p id="passengers-help">Nhập mỗi người một dòng, theo thứ tự người lớn trước và trẻ em sau. Tối đa 50 người mỗi đơn.</p>
        <p><output name="estimate" aria-live="polite"></output></p>
        <button>Gửi đơn đặt tour</button>
    </form>
<?php else: ?>
    <p>Đợt khởi hành này đã đóng hoặc hết chỗ.</p>
<?php endif; ?>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
