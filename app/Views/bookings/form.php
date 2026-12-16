<?php
$title = 'Đặt tour';
$clientLayout = true;
require __DIR__ . '/../layouts/header.php';
$tourPhoto = client_image_url($departure['tour_image'] ?? null)
    ?? client_image_url($departure['destination_image'] ?? null)
    ?? client_destination_photo($departure['tour_destination'] ?? '');
?>
<section class="client-container client-section booking-page">
    <a class="client-back" href="<?= e(base_url('/tour/' . $departure['tour_id'])) ?>">← Quay lại chi tiết tour</a>
    <header class="booking-page-heading"><h1>Đặt tour của bạn</h1><p>Hãy đảm bảo tất cả thông tin chi tiết trên trang này đã chính xác trước khi tiến hành thanh toán.</p></header>
    <?php if ($error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
    <?php if ($departure['available']): ?>
        <div class="booking-layout">
            <form id="tour-booking-form" method="post" class="client-form client-checkout-form booking-form" data-booking-form
                data-adult-price="<?= e($departure['adult_price']) ?>" data-child-price="<?= e($departure['child_price']) ?>"
                data-seats="<?= (int) $departure['seats_left'] ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="nonce" value="<?= e($nonce) ?>">
                <input type="hidden" name="signature" value="<?= e($signature) ?>">
                <div class="booking-form-main">
                    <fieldset class="booking-section">
                        <legend>Thông tin liên lạc</legend>
                        <div class="booking-contact-grid">
                            <label>Họ tên <em>(*)</em><input name="contact_name" data-required aria-required="true" minlength="2" maxlength="100" autocomplete="name" value="<?= e($contactName) ?>" placeholder="Nhập họ và tên"></label>
                            <label>Số điện thoại <em>(*)</em><input name="contact_phone" type="tel" data-required aria-required="true" maxlength="10" inputmode="numeric" autocomplete="tel" value="<?= e($phone) ?>" placeholder="Ví dụ: 0901234567"></label>
                            <label>Email <em>(*)</em><input name="contact_email" type="email" data-required aria-required="true" maxlength="190" autocomplete="email" value="<?= e($email) ?>" placeholder="name@example.com"></label>
                        </div>
                    </fieldset>

                    <fieldset class="booking-section">
                        <legend>Hành khách</legend>
                        <div class="booking-count-grid">
                            <label class="booking-count-label"><span><strong>Người lớn</strong><small>Từ 18 tuổi trở lên</small></span><input name="adult_count" type="number" data-required aria-required="true" min="1" max="<?= e(min(50, (int) $departure['seats_left'])) ?>" value="<?= e($adults) ?>"></label>
                            <label class="booking-count-label"><span><strong>Trẻ em</strong><small>Dưới 18 tuổi · áp dụng giá trẻ em</small></span><input name="child_count" type="number" data-required aria-required="true" min="0" max="<?= e(min(50, (int) $departure['seats_left'])) ?>" value="<?= e($children) ?>"></label>
                        </div>
                        <p class="booking-help">Chỉ cần nhập thông tin người đặt tour ở mục liên hệ. Người đặt tour sẽ là người đại diện cho cả đoàn.</p>
                    </fieldset>

                    <?php if ($vehicleOptions): ?>
                        <details class="booking-section booking-optional"<?= array_filter($vehicleFields) ? ' open' : '' ?>>
                            <summary>Thông tin chuyến xe <small>(không bắt buộc)</small></summary>
                            <div class="booking-optional-fields">
                                <label>Loại xe<select name="vehicle_type_id"><option value="">Không sử dụng xe đón</option><?php foreach ($vehicleOptions as $vehicle): ?><option value="<?= (int) $vehicle['id'] ?>" data-price="<?= e($vehicle['price']) ?>" data-seats="<?= (int) $vehicle['seat_count'] ?>" <?= $vehicleFields['vehicle_type_id'] === (string) $vehicle['id'] ? 'selected' : '' ?>><?= e($vehicle['name']) ?> · <?= (int) $vehicle['seat_count'] ?> chỗ · <?= e(money($vehicle['price'])) ?></option><?php endforeach; ?></select></label>
                                <label>Điểm đón<input name="pickup_location" maxlength="190" value="<?= e($vehicleFields['pickup_location']) ?>" placeholder="Địa chỉ đón"></label>
                                <label>Điểm trả<input name="dropoff_location" maxlength="190" value="<?= e($vehicleFields['dropoff_location']) ?>" placeholder="Địa chỉ trả"></label>
                                <label>Thời gian đón<input name="pickup_time" type="datetime-local" value="<?= e($vehicleFields['pickup_time']) ?>"></label>
                                <p>Nhân viên sẽ xác nhận xe sau khi tiếp nhận yêu cầu.</p>
                            </div>
                        </details>
                    <?php endif; ?>

                    <fieldset class="booking-section">
                        <legend>Phương thức thanh toán</legend>
                        <label>Chọn cách thanh toán<select name="payment_method" aria-describedby="booking-payment-help"><option value="qr" <?= $paymentMethod === 'qr' ? 'selected' : '' ?>>Chuyển khoản qua mã QR</option><option value="office" <?= $paymentMethod === 'office' ? 'selected' : '' ?>>Tiền mặt tại văn phòng</option></select></label>
                        <p id="booking-payment-help" class="booking-help">Tại văn phòng, bạn có thể nộp cọc hoặc thanh toán toàn bộ bằng tiền mặt. Nhân viên xác nhận đơn sau khi nhận đủ tiền cọc.</p>
                    </fieldset>
                </div>
            </form>

            <aside class="booking-sidebar">
                <section class="booking-side-card booking-order-summary">
                    <h2>Tóm tắt đơn hàng</h2>
                    <div class="booking-tour-summary">
                        <div class="booking-tour-thumb" aria-hidden="true"><?php if ($tourPhoto): ?><img src="<?= e($tourPhoto) ?>" alt="" data-photo><?php else: ?><span>✦</span><?php endif; ?></div>
                        <div><strong><?= e($departure['tour_name']) ?></strong><small>Mã lịch khởi hành #<?= (int) $departure['id'] ?></small></div>
                    </div>
                    <details class="booking-summary-accordion" open><summary>Thông tin chuyến đi</summary><div class="booking-summary-details"><p><span>Ngày khởi hành</span><strong><?= e(format_date($departure['departure_date'])) ?></strong></p><?php if ($departure['return_date']): ?><p><span>Ngày trở về</span><strong><?= e(format_date($departure['return_date'])) ?></strong></p><?php endif; ?><p><span>Chỗ còn lại</span><strong><?= (int) $departure['seats_left'] ?> chỗ</strong></p></div></details>
                    <details class="booking-summary-accordion"><summary>Chi tiết chi phí</summary><div class="booking-summary-details"><p><span>Người lớn</span><strong><?= e(money($departure['adult_price'])) ?> / khách</strong></p><p><span>Trẻ em</span><strong><?= e(money($departure['child_price'])) ?> / khách</strong></p></div></details>
                    <a class="booking-policy-link" href="<?= e(base_url('/policies')) ?>">Xem chính sách đặt tour</a>
                </section>
                <section class="booking-side-card booking-total-card">
                    <h2>Chi phí dự kiến</h2>
                    <p class="booking-price-line"><span>Người lớn</span><strong><?= e(money($departure['adult_price'])) ?></strong></p>
                    <p class="booking-price-line"><span>Trẻ em</span><strong><?= e(money($departure['child_price'])) ?></strong></p>
                    <output form="tour-booking-form" name="estimate" aria-live="polite"></output>
                    <button class="client-btn booking-submit" type="submit" form="tour-booking-form">Tiếp tục đặt tour <span aria-hidden="true">→</span></button>
                    <small class="booking-secure-note">Tổng tiền sẽ được xác nhận sau khi bạn nhập đủ thông tin hành khách.</small>
                </section>
            </aside>
        </div>
    <?php else: ?>
        <p class="client-empty">Đợt khởi hành này đã đóng hoặc hết chỗ.</p>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
