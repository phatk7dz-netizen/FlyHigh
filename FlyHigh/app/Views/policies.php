<?php
$pageTitle = 'Chính sách đặt tour';
require __DIR__ . '/layouts/header.php';
?>
<section class="section container prose">
    <h1>Chính sách đặt tour</h1>
    <h2>Hướng dẫn đặt tour</h2>
    <p>Tìm tour, chọn lịch khởi hành, nhập số khách và kiểm tra thông tin hành khách, người liên hệ cùng tổng chi phí trước khi xác nhận. Cần đặt trước ngày khởi hành ít nhất <?= $minimumDays ?> ngày.</p>
    <h2>Thanh toán</h2>
    <ul>
        <li>Đặt cọc 25% trong vòng <?= (int) ($settings['deposit_deadline_hours'] ?? 48) ?> giờ kể từ khi tạo đơn để giữ chỗ.</li>
        <li>Thanh toán 75% còn lại theo hạn ghi trên đơn<?php if (isset($settings['balance_deadline_days_before_departure'])): ?>, trước ngày khởi hành <?= (int) $settings['balance_deadline_days_before_departure'] ?> ngày<?php endif; ?>.</li>
        <li>Có thể thanh toán bằng chuyển khoản QR hoặc tại văn phòng. Nhân viên xác nhận sau khi đối chiếu số tiền thực nhận.</li>
    </ul>
    <h2>Hủy tour và hoàn tiền</h2>
    <p>Số tiền hoàn căn cứ vào số tiền thực trả và chính sách áp dụng tại thời điểm xử lý.</p>
    <?php if ($refundPolicies): ?>
        <ul>
            <?php foreach ($refundPolicies as $policy): ?>
                <li>Từ <?= (int) $policy['days_before'] ?> ngày trước khởi hành · hoàn <?= $escape($policy['refund_percent']) ?>%<?= $policy['applies_to'] ? ' · ' . $escape($policy['applies_to']) : '' ?></li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <p>Chưa có tỷ lệ hoàn tiền được công bố.</p>
    <?php endif; ?>
    <?php foreach ($cancellationConditions as $condition): ?>
        <details>
            <summary><?= $escape($condition['name']) ?></summary>
            <?php if ($condition['min_days_before'] !== null): ?><p>Yêu cầu tối thiểu <?= (int) $condition['min_days_before'] ?> ngày trước khởi hành.</p><?php endif; ?>
            <p><?= $condition['allow_after_departure'] ? 'Có thể yêu cầu sau ngày khởi hành.' : 'Yêu cầu phải gửi trước ngày khởi hành.' ?></p>
            <?php if ($condition['require_reason']): ?><p>Cần nêu lý do hủy.</p><?php endif; ?>
            <?php if ($condition['allowed_booking_status']): ?><p>Trạng thái đơn áp dụng — <?= $escape($condition['allowed_booking_status']) ?></p><?php endif; ?>
            <?php if ($condition['allowed_payment_status']): ?><p>Trạng thái thanh toán áp dụng — <?= $escape($condition['allowed_payment_status']) ?></p><?php endif; ?>
        </details>
    <?php endforeach; ?>
    <h2>Câu hỏi thường gặp</h2>
    <details><summary>Khi nào chỗ được xác nhận?</summary><p>Nhân viên xác nhận đơn sau khi kiểm tra thông tin và xác nhận đã nhận đủ khoản đặt cọc.</p></details>
    <details><summary>Có thể xem giá trẻ em ở đâu?</summary><p>Giá trẻ em được hiển thị cùng giá người lớn trong phần lịch khởi hành của từng tour.</p></details>
</section>
<?php require __DIR__ . '/layouts/footer.php'; ?>
