<?php $pageTitle = 'Đặt tour'; require __DIR__ . '/../layouts/header.php'; ?>
<section class="section booking-page">
    <div class="container">
        <a class="back-link" href="<?= e(base_url('/tours/' . $departure['tour_id'])) ?>">← Quay lại chi tiết tour</a>
        <div class="booking-layout">
            <main class="booking-form-card">
                <p class="eyebrow">XÁC NHẬN HÀNH TRÌNH</p>
                <h1>Đặt tour <?= e($departure['tour_name']) ?></h1>
                <p class="booking-summary">Khởi hành <?= e(format_date($departure['departure_date'])) ?> · Còn <?= e($departure['seats_left']) ?> chỗ</p>
                <?php if ($error): ?><p class="form-alert" role="alert"><?= e($error) ?></p><?php endif; ?>
                <?php if ($departure['available']): ?>
                    <form method="post" action="<?= e(base_url('/departures/' . $departure['id'] . '/book')) ?>" class="booking-form" data-booking-form data-adult-price="<?= e($departure['adult_price']) ?>" data-child-price="<?= e($departure['child_price']) ?>" data-seats="<?= e($departure['seats_left']) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="nonce" value="<?= e($nonce) ?>">
                        <input type="hidden" name="signature" value="<?= e($signature) ?>">
                        <fieldset>
                            <legend>Thông tin liên hệ</legend>
                            <div class="form-grid">
                                <label>Họ và tên<input name="contact_name" required maxlength="150" autocomplete="name" value="<?= e($contactName) ?>"></label>
                                <label>Email<input name="contact_email" type="email" required maxlength="190" autocomplete="email" value="<?= e($email) ?>"></label>
                                <label>Số điện thoại<input name="contact_phone" type="tel" required maxlength="30" autocomplete="tel" value="<?= e($phone) ?>"></label>
                            </div>
                        </fieldset>
                        <fieldset>
                            <legend>Dịch vụ xe đón (không bắt buộc)</legend>
                            <div class="form-grid">
                                <label>Loại xe<select name="vehicle_type_id"><option value="" data-price="0">Không sử dụng xe đón</option><?php foreach ($vehicleTypes as $vehicle): ?><option value="<?= e($vehicle['id']) ?>" data-price="<?=e($vehicle['price'])?>" <?= (string)$vehicleTypeId === (string)$vehicle['id'] ? 'selected' : '' ?>><?= e($vehicle['name']) ?> · <?= e(money($vehicle['price'])) ?></option><?php endforeach; ?></select></label>
                                <label>Điểm đón<input name="pickup_location" maxlength="190" placeholder="Ví dụ: Sân bay Nội Bài"></label>
                                <label>Điểm trả<input name="dropoff_location" maxlength="190" placeholder="Ví dụ: Khách sạn tại Hà Nội"></label>
                                <label>Thời gian đón<input name="pickup_time" type="datetime-local"></label>
                            </div>
                            <p class="form-help">Xe được ghi nhận là yêu cầu; nhân viên sẽ xác nhận lại sau khi tiếp nhận đơn.</p>
                        </fieldset>
                        <fieldset>
                            <legend>Hành khách</legend>
                            <div class="form-grid form-grid-small">
                                <label>Người lớn<input name="adult_count" type="number" required min="1" max="<?= e(min(50, (int) $departure['seats_left'])) ?>" value="<?= e($adults) ?>"></label>
                                <label>Tổng số khách<input name="passenger_count" type="number" value="<?= e(max(1, count(array_filter(preg_split('/\R/u', $names) ?: [])))) ?>" readonly></label>
                            </div>
                            <label>Thông tin từng hành khách <span class="field-hint">(mỗi người một dòng: Họ tên | ngày sinh YYYY-MM-DD | giới tính male/female/other)</span><textarea name="passengers" rows="6" required maxlength="12000" placeholder="Nguyễn Văn A | 1990-05-21 | male&#10;Trần Thị B | 2015-08-12 | female"><?= e($names) ?></textarea></label>
                            <p class="form-help">Số hành khách tối đa: <?= e($departure['seats_left']) ?> người. Người lớn phải có ít nhất 1 người.</p>
                        </fieldset>
                        <div class="booking-total"><span>Tổng tiền dự kiến</span><strong data-booking-total>Được tính theo số khách</strong></div>
                        <button class="btn primary booking-submit" type="submit">Xác nhận đặt tour</button>
                    </form>
                <?php else: ?>
                    <p class="empty">Lịch khởi hành này đã đóng hoặc không còn đủ chỗ.</p>
                <?php endif; ?>
            </main>
            <aside class="booking-aside">
                <h2>Thông tin giá</h2>
                <p>Người lớn <strong><?= e(money($departure['adult_price'])) ?></strong></p>
                <p>Trẻ em <strong><?= e(money($departure['child_price'])) ?></strong></p>
                <p>Còn lại <strong><?= e($departure['seats_left']) ?> chỗ</strong></p>
                <a href="<?= e(base_url('/policies')) ?>">Xem chính sách đặt tour →</a>
            </aside>
        </div>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
