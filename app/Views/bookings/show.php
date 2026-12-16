<?php
$title = 'Chi tiết đơn đặt tour';
$clientLayout = true;
require __DIR__ . '/../layouts/header.php';
$photo = client_image_url($booking['tour_image']);
$bookingPath = '/bookings/' . (int) $booking['id'];
$isCancelled = in_array($booking['status'], ['cancelled', 'canceled'], true);
$genders = ['male' => 'Nam', 'female' => 'Nữ', 'other' => 'Khác'];
$canPay = in_array($booking['status'], ['pending', 'pending_confirmation', 'confirmed'], true)
    && in_array($booking['payment_status'], ['unpaid', 'pending', 'partial', 'partially_paid'], true);
?>
<section class="client-container client-section booking-detail-page <?= $isCancelled ? 'is-cancelled' : '' ?>">
    <a class="client-back" href="<?= e(base_url('/bookings')) ?>">← Về Đơn của tôi</a>
    <div class="booking-detail-hero">
        <?php if ($photo): ?><img src="<?= e($photo) ?>" alt="" data-photo><?php endif; ?>
        <div class="booking-detail-hero-copy">
            <p class="client-eyebrow">Mã đơn <?= e($booking['booking_code']) ?></p>
            <h1><?= e($booking['tour_name']) ?></h1>
            <p>Khởi hành <?= e(format_date($booking['departure_date'])) ?><?= $booking['return_date'] ? ' · Ngày về ' . e(format_date($booking['return_date'])) : '' ?></p>
            <p class="client-status"><?= $booking['status'] === 'confirmed' ? 'Đặt tour thành công' : e(status_label($booking['status'])) ?></p>
        </div>
    </div>
    <div class="client-booking-grid">
        <article class="client-card">
            <h2>Thông tin đơn</h2>
            <dl>
                <dt>Thanh toán</dt><dd><?= e(status_label($booking['payment_status'])) ?></dd>
                <dt>Phương thức thanh toán số dư</dt><dd><?= e(payment_method_label($booking['office_payment'] ? 'cash' : 'qr')) ?></dd>
                <dt>Tổng tiền</dt><dd><?= e(money($booking['total_amount'])) ?></dd>
                <?php if (!$booking['office_payment']): ?>
                <dt>Tiền đặt cọc</dt><dd><?= $booking['deposit_amount'] === null ? 'Chưa cập nhật' : e(money($booking['deposit_amount'])) ?></dd>
                <dt>Số dư sau cọc theo đơn</dt><dd><?= $booking['remaining_amount'] === null ? 'Chưa cập nhật' : e(money($booking['remaining_amount'])) ?></dd>
                <?php endif; ?>
                <?php if (in_array($booking['status'], ['pending', 'pending_confirmation', 'confirmed', 'completed'], true)): ?>
                    <dt>Còn phải trả</dt><dd id="booking-outstanding"><?= e(money($booking['payment_status'] === 'paid' ? 0 : $booking['outstanding_amount'])) ?></dd>
                <?php endif; ?>
                <?php if ($booking['deposit_deadline'] && in_array($booking['status'], ['pending', 'pending_confirmation'], true)): ?><dt>Hạn đặt cọc</dt><dd><?= e($booking['deposit_deadline']) ?></dd><?php endif; ?>
                <?php if ($booking['balance_deadline']): ?><dt>Hạn thanh toán số dư</dt><dd><?= e($booking['balance_deadline']) ?></dd><?php endif; ?>
            </dl>
            <?php if ($canPay): ?>
                <?php if ($booking['office_payment']): ?>
                    <p>Vui lòng mang mã đơn đến văn phòng FlyHigh để thanh toán. Bạn có thể liên hệ hỗ trợ để hỏi địa chỉ và giờ làm việc.</p>
                    <a href="<?= e(base_url('/support')) ?>">Liên hệ hỗ trợ</a>
                <?php else: ?>
                    <a class="client-btn client-btn-outline" href="<?= e(base_url('/payments/' . $booking['id'])) ?>"><?= in_array($booking['payment_status'], ['partial', 'partially_paid'], true) ? 'Thanh toán 75% còn lại bằng mã QR' : 'Thanh toán đặt cọc bằng mã QR' ?></a>
                <?php endif; ?>
            <?php endif; ?>
        </article>
        <article class="client-card booking-people-card">
            <section class="booking-contact-block" aria-labelledby="booking-contact-title">
                <div class="booking-people-heading">
                    <div><p class="client-eyebrow">Đầu mối của đơn</p><h2 id="booking-contact-title">Người liên hệ đặt tour</h2></div>
                    <span class="booking-person-tag">Đại diện đặt tour</span>
                </div>
                <dl class="booking-contact-list">
                    <div><dt>Họ và tên</dt><dd><?= e($booking['contact_name'] ?: 'Chưa cập nhật') ?></dd></div>
                    <div><dt>Số điện thoại</dt><dd><a href="tel:<?= e($booking['contact_phone']) ?>"><?= e($booking['contact_phone'] ?: 'Chưa cập nhật') ?></a></dd></div>
                    <div><dt>Email</dt><dd><a href="mailto:<?= e($booking['contact_email']) ?>"><?= e($booking['contact_email'] ?: 'Chưa cập nhật') ?></a></dd></div>
                </dl>
            </section>
            <section class="booking-passengers-block" aria-labelledby="booking-passengers-title">
                <div class="booking-people-heading">
                    <div><p class="client-eyebrow">Quy mô đoàn</p><h2 id="booking-passengers-title">Hành khách</h2></div>
                    <span class="booking-person-tag"><?= number_format((int) $booking['adult_count'] + (int) $booking['child_count']) ?> khách</span>
                </div>
                <div class="booking-passenger-counts">
                    <div><span>Người lớn</span><strong><?= number_format((int) $booking['adult_count']) ?></strong></div>
                    <div><span>Trẻ em</span><strong><?= number_format((int) $booking['child_count']) ?></strong></div>
                </div>
                <?php if ($booking['passengers']): ?>
                    <ol class="booking-passenger-list">
                        <?php foreach ($booking['passengers'] as $index => $passenger): ?>
                            <li>
                                <span class="booking-passenger-number"><?= sprintf('%02d', $index + 1) ?></span>
                                <div class="booking-passenger-main">
                                    <strong><?= e($passenger['full_name']) ?></strong>
                                    <span><?= count($booking['passengers']) === 1 && (int) $booking['adult_count'] + (int) $booking['child_count'] > 1 ? 'Người đặt tour · Đại diện đoàn' : 'Hành khách' ?></span>
                                </div>
                                <dl class="booking-passenger-meta">
                                    <div><dt>Ngày sinh</dt><dd><?= $passenger['birth_date'] ? e(format_date($passenger['birth_date'])) : 'Chưa cung cấp' ?></dd></div>
                                    <div><dt>Giới tính</dt><dd><?= e($genders[$passenger['gender']] ?? 'Chưa cung cấp') ?></dd></div>
                                </dl>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                    <?php if (count($booking['passengers']) === 1 && (int) $booking['adult_count'] + (int) $booking['child_count'] > 1): ?>
                        <p class="booking-passenger-note">Thông tin cá nhân hiển thị là của người đặt tour đại diện. Số lượng người lớn và trẻ em là tổng số khách trong đơn.</p>
                    <?php endif; ?>
                <?php else: ?>
                    <p class="booking-passenger-note">Chưa có thông tin cá nhân hành khách cho đơn này.</p>
                <?php endif; ?>
            </section>
        </article>
    </div>

    <?php if ($booking['vehicles'] && !$isCancelled): ?>
        <section class="client-booking-section">
            <h2>Dịch vụ xe đón</h2>
            <?php foreach ($booking['vehicles'] as $vehicle): ?>
                <article class="client-card">
                    <h3><?= e($vehicle['name']) ?></h3>
                    <p><?= e($vehicle['pickup_location']) ?> → <?= e($vehicle['dropoff_location']) ?></p>
                    <p><?= e($vehicle['pickup_time']) ?> · <?= e(money($vehicle['transport_fee'])) ?> · <?= e($vehicle['status'] === 'requested' ? 'Đã gửi yêu cầu' : status_label($vehicle['status'])) ?></p>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
    <section class="client-booking-grid client-booking-section <?= $isCancelled ? 'booking-cancelled-statuses' : '' ?>">
        <article class="client-card" id="booking-payment-history" aria-labelledby="booking-payment-history-title">
            <h2 id="booking-payment-history-title">Lịch sử thanh toán qua QR</h2>
            <?php if ($booking['qr_payment_stages']): ?>
                <table class="client-payment-stages" aria-labelledby="booking-payment-history-title">
                    <thead><tr><th scope="col">Khoản thanh toán</th><th scope="col">Số tiền</th><th scope="col">Trạng thái</th></tr></thead>
                    <tbody>
                        <?php foreach ($booking['qr_payment_stages'] as $stage):
                            $label = $stage['type'] === 'deposit' ? 'Đặt cọc' : 'Thanh toán';
                            $percent = rtrim(rtrim(number_format($stage['percent'], 2, ',', ''), '0'), ',');
                            $status = $stage['status'];
                            if ($status === 'verifying') {
                                $status = 'Chờ đối soát';
                            } elseif ($status === 'not_required') {
                                $status = 'Không cần thanh toán';
                            } else {
                                $status = status_label($status);
                            }
                        ?>
                            <tr data-payment-stage="<?= e($stage['type']) ?>">
                                <th scope="row"><?= e($label . ' ' . $percent) ?>%</th>
                                <td><?= e(money($stage['amount'])) ?></td>
                                <td><span class="client-status client-payment-stage-status is-<?= e($stage['status']) ?>"><?= e($status) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p>Chưa có giao dịch qua QR.</p>
            <?php endif; ?>
        </article>
    </section>

    <?php if ($booking['cancellations'] || $booking['cancellable']): ?>
        <section class="client-booking-section <?= $isCancelled ? 'booking-cancelled-details' : '' ?>">
            <h2>Hủy tour và hoàn tiền</h2>
            <?php foreach ($booking['cancellations'] as $request): ?>
                <article class="client-card">
                    <strong><?= e(status_label($request['status'])) ?></strong>
                    <p><?= nl2br(e($request['reason'])) ?></p>
                    <?php if ($request['status'] === 'rejected' && $request['reject_reason']): ?><p><?= nl2br(e($request['reject_reason'])) ?></p><?php endif; ?>
                    <?php if ($request['refund_status']): ?>
                        <p>Hoàn tiền <?= e(status_label($request['refund_status'])) ?> · Đề xuất <?= e(money($request['proposed_amount'])) ?> (<?= e($request['refund_percent']) ?>%)</p>
                        <?php if ($request['refunded_at'] && $request['actual_amount'] !== null): ?><p>Đã hoàn <?= e(money($request['actual_amount'])) ?> · <?= e($request['refunded_at']) ?></p><?php endif; ?>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
            <?php if ($booking['cancellable'] && !array_intersect(['pending', 'pending_admin', 'approved'], array_column($booking['cancellations'], 'status'))): ?>
                <form class="client-form client-profile" method="post" action="<?= e(base_url($bookingPath . '/cancel')) ?>">
                    <?= csrf_field() ?>
                    <label for="booking-cancel-reason">Lý do hủy</label>
                    <textarea id="booking-cancel-reason" name="reason" data-required aria-required="true" maxlength="1000" rows="3"></textarea>
                    <button class="client-btn" type="submit">Gửi yêu cầu hủy</button>
                </form>
            <?php endif; ?>
            <p><a href="<?= e(base_url('/policies')) ?>">Xem chính sách hủy và hoàn tiền</a></p>
        </section>
    <?php endif; ?>

    <?php if ($booking['status'] === 'completed' && ($_SESSION['user']['role'] ?? '') === 'customer'): ?>
        <section class="client-booking-section">
            <h2>Đánh giá của bạn</h2>
            <?php if ($booking['review']): ?>
                <p><?= (int) $booking['review']['rating'] ?> trên 5 sao</p>
                <p><?= nl2br(e($booking['review']['content'])) ?></p>
            <?php else: ?>
                <form class="client-form client-profile" method="post" action="<?= e(base_url($bookingPath . '/review')) ?>">
                    <?= csrf_field() ?>
                    <label for="booking-rating">Số sao</label>
                    <select id="booking-rating" name="rating" data-required aria-required="true">
                        <option value="">Chọn số sao</option>
                        <?php for ($star = 5; $star >= 1; $star--): ?><option value="<?= $star ?>"><?= $star ?> sao</option><?php endfor; ?>
                    </select>
                    <label for="booking-review">Nội dung</label>
                    <textarea id="booking-review" name="content" rows="4" maxlength="1000" data-required aria-required="true"></textarea>
                    <button class="client-btn" type="submit">Gửi đánh giá</button>
                </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
