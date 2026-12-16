<?php
$title = 'Chính sách hủy và hoàn tiền';
$activePage = 'policies';
$policyPath = '/admin/manage/policies';
$fields = $submitted + ($detail ?? []);
$scope = cancellation_policy_scope($fields['applies_to'] ?? null);
$paidPolicyActive = false;
foreach ($rows as $row) {
    if ($row['status'] === 'active' && cancellation_policy_scope($row['applies_to']) === 'paid') {
        $paidPolicyActive = true;
        break;
    }
}
require __DIR__ . '/../layouts/header.php';
?>
<section class="staff-shell">
    <?php require __DIR__ . '/_sidebar.php'; ?>
    <div class="staff-content admin-policies">
        <div class="staff-topbar">
            <div><p class="staff-eyebrow">Quản trị FlyHigh</p><h1>Chính sách hủy và hoàn tiền</h1></div>
            <a class="staff-primary-link" href="<?= e(base_url($policyPath)) ?>#policy-form">Thêm chính sách</a>
        </div>
        <?php if (!$paidPolicyActive): ?>
            <p class="staff-warning">Chưa áp dụng chính sách chung cho đơn đã thu tiền. Thêm một mốc ngày và tỷ lệ hoàn để nhân viên có thể duyệt những yêu cầu phù hợp.</p>
        <?php endif; ?>
        <div class="staff-detail-grid">
            <section class="staff-panel staff-detail-panel" id="policy-form">
                <h2><?= $detail ? 'Sửa chính sách #' . (int) $detail['id'] : 'Thêm chính sách hủy tour' ?></h2>
                <form class="staff-action-form" method="post" action="<?= e(base_url($policyPath . '/save')) ?>" data-policy-form>
                    <?= csrf_field() ?>
                    <?php if ($detail): ?><input type="hidden" name="id" value="<?= (int) $detail['id'] ?>"><?php endif; ?>
                    <label>Áp dụng cho
                        <select name="applies_to">
                            <option value="paid" <?= $scope === 'paid' ? 'selected' : '' ?>>Đơn đã thu tiền</option>
                            <option value="unpaid" <?= $scope === 'unpaid' ? 'selected' : '' ?>>Đơn chưa thu tiền</option>
                        </select>
                    </label>
                    <label>Số ngày tối thiểu trước khởi hành
                        <input name="days_before" type="number" min="0" max="2147483647" step="1" value="<?= e($fields['days_before'] ?? '') ?>" data-required aria-required="true">
                    </label>
                    <label data-policy-percent>Tỷ lệ hoàn trên số tiền đã nhận (%)
                        <input name="refund_percent" type="number" min="0" max="100" step="0.01" value="<?= e($fields['refund_percent'] ?? '') ?>">
                    </label>
                    <label>Ghi chú công bố cho khách
                        <textarea name="description" rows="3" maxlength="500"><?= e($fields['description'] ?? '') ?></textarea>
                    </label>
                    <label>Trạng thái
                        <select name="status">
                            <option value="inactive">Chưa áp dụng</option>
                            <option value="active" <?= ($fields['status'] ?? '') === 'active' ? 'selected' : '' ?>>Áp dụng ngay</option>
                        </select>
                    </label>
                    <div class="policy-buttons">
                        <button class="staff-primary-button" type="submit">Lưu chính sách</button>
                        <?php if ($detail): ?><a href="<?= e(base_url($policyPath)) ?>#policy-form">Hủy chỉnh sửa</a><?php endif; ?>
                    </div>
                </form>
            </section>
            <section class="staff-panel staff-detail-panel">
                <h2>Cách FlyHigh chọn chính sách</h2>
                <ul class="policy-help">
                    <li>Mốc hoàn tiền tính theo ngày khách gửi yêu cầu hủy.</li>
                    <li>Nếu nhiều mốc đang áp dụng cùng phù hợp, hệ thống dùng mốc lớn nhất.</li>
                    <li>Mốc <strong>0 ngày</strong> bao gồm ngày khởi hành. Đơn chưa thu tiền sẽ không phát sinh hoàn tiền.</li>
                    <li>Đơn đã thu tiền sẽ tính tỷ lệ hoàn trên số tiền đã đối soát. Yêu cầu có giao dịch chưa đối soát cần được kiểm tra trước khi duyệt.</li>
                </ul>
            </section>
            <section class="staff-panel staff-detail-panel staff-detail-wide">
                <h2>Chính sách đã lưu</h2>
                <div class="staff-table-wrap">
                    <table class="staff-table">
                        <thead><tr><th>Mốc trước khởi hành</th><th>Nhóm đơn</th><th>Tỷ lệ hoàn</th><th>Trạng thái</th><th>Ghi chú</th><th>Thao tác</th></tr></thead>
                        <tbody>
                            <?php foreach ($rows as $row): $active = $row['status'] === 'active'; ?>
                                <tr>
                                    <td>Từ <?= (int) $row['days_before'] ?> ngày</td>
                                    <td><?= cancellation_policy_scope($row['applies_to']) === 'unpaid' ? 'Chưa thu tiền' : 'Đã thu tiền' ?></td>
                                    <td><?= e($row['refund_percent']) ?>%</td>
                                    <td><?= $active ? 'Đang áp dụng' : 'Chưa áp dụng' ?></td>
                                    <td class="policy-description"><?= e($row['description'] ?: '—') ?></td>
                                    <td class="policy-buttons">
                                        <a href="<?= e(base_url($policyPath . '?id=' . (int) $row['id'])) ?>#policy-form">Sửa</a>
                                        <form method="post" action="<?= e(base_url($policyPath . '/state')) ?>"
                                              onsubmit="return confirm('Xác nhận thay đổi trạng thái chính sách này?')">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                            <input type="hidden" name="state" value="<?= $active ? 'inactive' : 'active' ?>">
                                            <button class="staff-primary-button" type="submit"><?= $active ? 'Ngừng áp dụng' : 'Áp dụng' ?></button>
                                        </form>
                                        <?php if (!$active): ?>
                                            <form method="post" action="<?= e(base_url($policyPath . '/delete')) ?>"
                                                  onsubmit="return confirm('Xóa chính sách này?')">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                                                <button class="staff-danger-button" type="submit">Xóa</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$rows): ?><tr><td colspan="6">Chưa có chính sách. Dùng biểu mẫu phía trên để thêm.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
            <section class="staff-panel staff-detail-panel staff-detail-wide">
                <h2>Đơn đã thu tiền chờ nhân viên gửi đề xuất</h2>
                <p>Đề xuất đã gửi nằm trong <a href="<?= e(base_url('/admin/manage/refunds#cancellation-review')) ?>">Phê duyệt hoàn tiền</a>.</p>
                <?php if (!$requests): ?>
                    <p>Hiện không có yêu cầu nào.</p>
                <?php else: ?>
                    <div class="staff-table-wrap">
                        <table class="staff-table">
                            <thead><tr><th>Yêu cầu</th><th>Đơn đặt</th><th>Ngày còn lại khi gửi</th><th>Đã đối soát</th><th>Mốc hoàn phù hợp</th></tr></thead>
                            <tbody>
                                <?php foreach ($requests as $request): $match = $request['matched_policy']; ?>
                                    <tr>
                                        <td>#<?= (int) $request['id'] ?></td>
                                        <td><a href="<?= e(base_url('/admin/bookings/' . $request['booking_id'])) ?>"><?= e($request['booking_code']) ?></a></td>
                                        <td><?= (int) $request['days_at_request'] ?> ngày</td>
                                        <td><?= e(money($request['paid_amount'])) ?></td>
                                        <td><?= $request['departure_passed'] ? 'Đã khởi hành' : ($match ? 'Hoàn ' . e($match['refund_percent']) . '% · từ ' . (int) $match['days_before'] . ' ngày' : 'Chưa có mốc phù hợp') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </div>
</section>
<script>
(() => {
    const form = document.querySelector('[data-policy-form]');
    const scope = form.elements.applies_to;
    const percent = form.elements.refund_percent;
    function updateScope() {
        const appliesToPaid = scope.value === 'paid';
        form.querySelector('[data-policy-percent]').hidden = !appliesToPaid;
        percent.disabled = !appliesToPaid;
        percent.toggleAttribute('data-required', appliesToPaid);
    }
    scope.addEventListener('change', updateScope);
    form.addEventListener('submit', event => {
        if (form.elements.status.value === 'active' && !confirm('Áp dụng chính sách này cho các yêu cầu hủy phù hợp?')) event.preventDefault();
    });
    updateScope();
})();
</script>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
