<?php
$title = 'Chính sách đặt tour';
$clientLayout = true;
require __DIR__ . '/../layouts/header.php';
$rate = BOOKING_DEPOSIT_PERCENT;
$hours = filter_var($settings['deposit_deadline_hours'] ?? 48, FILTER_VALIDATE_INT);
$hours = max(1, min(720, $hours === false ? 48 : $hours));
$advanceDays = filter_var($settings['minimum_booking_advance_days'] ?? 3, FILTER_VALIDATE_INT);
$advanceDays = max(0, min(365, $advanceDays === false ? 3 : $advanceDays));
$balanceDays = filter_var($settings['balance_deadline_days_before_departure'] ?? 3, FILTER_VALIDATE_INT);
$balanceDays = max(0, min(365, $balanceDays === false ? 3 : $balanceDays));
$paidPolicies = [];
$unpaidPolicies = [];
foreach ($policies as $policy) {
    $scope = cancellation_policy_scope($policy['applies_to']);
    if ($scope === 'paid') {
        $paidPolicies[] = $policy;
    } elseif ($scope === 'unpaid') {
        $unpaidPolicies[] = $policy;
    }
}
?>
<div class="client-container client-section policy-page">
    <header class="policy-hero">
        <p class="client-eyebrow">FlyHigh · Thông tin cần biết</p>
        <h1>Chính sách đặt tour</h1>
        <p>Nắm rõ thời hạn thanh toán, điều kiện hủy và hoàn tiền trước khi khởi hành.</p>
        <a class="client-btn" href="<?= e(base_url('/tours')) ?>">Khám phá tour <span aria-hidden="true">→</span></a>
        <span class="policy-hero-mark" aria-hidden="true">✦</span>
    </header>

    <div class="policy-key-points" aria-label="Tóm tắt chính sách">
        <article><span class="policy-point-icon" aria-hidden="true">◷</span><div><small>Đặt tour trước ít nhất</small><strong><?= (int) $advanceDays ?> ngày</strong></div></article>
        <?php if ($rate > 0): ?><article><span class="policy-point-icon" aria-hidden="true">₫</span><div><small>Mức đặt cọc</small><strong><?= e($rate) ?>% · trong <?= (int) $hours ?> giờ</strong></div></article><?php endif; ?>
        <article><span class="policy-point-icon" aria-hidden="true">▣</span><div><small>Thanh toán phần còn lại</small><strong>Trước ngày đi <?= (int) $balanceDays ?> ngày</strong></div></article>
    </div>

    <nav class="policy-nav" aria-label="Mục chính sách">
        <a href="#dat-tour">Đặt tour &amp; thanh toán</a><a href="#huy-hoan-tien">Hủy tour &amp; hoàn tiền</a><a href="#dieu-kien">Điều kiện áp dụng</a><a href="#cau-hoi">Câu hỏi thường gặp</a>
    </nav>

    <section class="policy-section" id="dat-tour">
        <div class="policy-section-heading"><div><p class="client-eyebrow">01 · Quy trình đặt chỗ</p><h2>Đặt tour và thanh toán</h2></div><p>Thông tin thời hạn và khoản tiền áp dụng được ghi trên từng đơn đặt tour.</p></div>
        <div class="policy-booking-grid">
            <article class="policy-card policy-payment-card">
                <span class="policy-card-number">01</span><h3>Gửi yêu cầu đặt tour</h3>
                <p>Chọn tour và ngày khởi hành, nhập thông tin người đặt tour cùng số lượng khách, rồi kiểm tra chi phí trước khi gửi đơn.</p>
                <div class="policy-note"><strong>Thời hạn đặt</strong><span>Đặt tour trước ngày khởi hành ít nhất <?= (int) $advanceDays ?> ngày.</span></div>
            </article>
            <article class="policy-card policy-payment-card">
                <span class="policy-card-number">02</span><h3>Thanh toán đơn</h3>
                <?php if ($rate > 0): ?><p>Mức đặt cọc hiện tại là <strong><?= e($rate) ?>%</strong>. Hạn đặt cọc tối đa <?= (int) $hours ?> giờ và có thể ngắn hơn nếu ngày khởi hành gần.</p><?php else: ?><p>Vui lòng xem số tiền và hạn thanh toán được ghi trong đơn đặt tour.</p><?php endif; ?>
                <div class="policy-note"><strong>Phương thức</strong><span>Thanh toán bằng mã QR hoặc tiền mặt tại văn phòng theo lựa chọn khi đặt.</span></div>
            </article>
            <article class="policy-card policy-payment-card policy-payment-wide">
                <span class="policy-card-number">03</span><h3>Hoàn tất phần còn lại</h3>
                <p>Khoản còn lại cần được thanh toán trước ngày khởi hành <?= (int) $balanceDays ?> ngày. Hạn và số tiền cụ thể được ghi trên đơn của bạn.</p>
                <a href="<?= e(base_url('/support')) ?>">Cần hỗ trợ thanh toán? Liên hệ FlyHigh →</a>
            </article>
        </div>
    </section>

    <section class="policy-section policy-cancellation-section" id="huy-hoan-tien">
        <div class="policy-section-heading"><div><p class="client-eyebrow">02 · Thay đổi kế hoạch</p><h2>Hủy tour và hoàn tiền</h2></div><p>Gửi yêu cầu hủy từ trang chi tiết đơn. FlyHigh xem xét theo thời gian còn lại trước ngày khởi hành và tình trạng thanh toán.</p></div>
        <div class="policy-refund-grid">
            <article class="policy-card policy-refund-card">
                <div class="policy-card-title"><span class="policy-point-icon" aria-hidden="true">↩</span><div><h3>Đơn đã thu tiền</h3><p>Mức hoàn tính từ ngày gửi yêu cầu đến ngày khởi hành.</p></div></div>
                <?php if ($paidPolicies): ?>
                    <div class="policy-rates">
                        <?php $nextThreshold = null; ?>
                        <?php foreach ($paidPolicies as $policy):
                            $days = (int) $policy['days_before'];
                            if ($nextThreshold === $days) continue;
                            if ($nextThreshold === null) {
                                $range = 'Từ ' . $days . ' ngày trước';
                            } elseif ($days === 0) {
                                $range = 'Dưới ' . $nextThreshold . ' ngày';
                            } elseif ($days === $nextThreshold - 1) {
                                $range = $days . ' ngày trước';
                            } else {
                                $range = 'Từ ' . $days . ' đến ' . ($nextThreshold - 1) . ' ngày trước';
                            }
                            $nextThreshold = $days;
                        ?>
                            <div class="policy-rate-row"><span><?= e($range) ?></span><strong><?= (float) $policy['refund_percent'] > 0 ? 'Hoàn ' . e($policy['refund_percent']) . '%' : 'Không hoàn tiền' ?></strong><?php if (!empty($policy['description'])): ?><small><?= e($policy['description']) ?></small><?php endif; ?></div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?><p class="policy-empty">Chưa có tỷ lệ hoàn tiền được công bố. <a href="<?= e(base_url('/support')) ?>">Gửi yêu cầu hỗ trợ</a> để được giải đáp.</p><?php endif; ?>
            </article>
            <?php if ($unpaidPolicies): ?>
                <article class="policy-card policy-refund-card">
                    <div class="policy-card-title"><span class="policy-point-icon" aria-hidden="true">⌁</span><div><h3>Đơn chưa thu tiền</h3><p>Điều kiện hủy trước ngày khởi hành.</p></div></div>
                    <div class="policy-rates">
                        <?php foreach ($unpaidPolicies as $policy): ?><div class="policy-rate-row"><span>Trước <?= (int) $policy['days_before'] ?> ngày</span><strong><?= e($policy['description'] ?: 'Hủy đơn và trả chỗ.') ?></strong></div><?php endforeach; ?>
                    </div>
                </article>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($conditions): ?>
        <section class="policy-section" id="dieu-kien">
            <div class="policy-section-heading"><div><p class="client-eyebrow">03 · Trường hợp cần lưu ý</p><h2>Điều kiện áp dụng</h2></div></div>
            <div class="policy-conditions">
                <?php foreach ($conditions as $condition): ?><details><summary><?= e($condition['name']) ?></summary><div><?php if ($condition['min_days_before'] !== null): ?><p>Gửi yêu cầu trước ngày khởi hành ít nhất <?= (int) $condition['min_days_before'] ?> ngày.</p><?php endif; ?><?php if ($condition['require_reason']): ?><p>Vui lòng nêu lý do trong yêu cầu hủy.</p><?php endif; ?></div></details><?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <section class="policy-section" id="cau-hoi">
        <div class="policy-section-heading"><div><p class="client-eyebrow">04 · Giải đáp nhanh</p><h2>Câu hỏi thường gặp</h2></div></div>
        <?php require __DIR__ . '/faq.php'; ?>
    </section>
</div>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
