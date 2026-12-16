<?php
$reviewPath = '/admin/manage/refunds';
$reviewAction = $reviewPath . '/cancellation';
?>
<section class="staff-panel staff-detail-panel" id="cancellation-review" aria-labelledby="cancellation-review-title">
    <div class="staff-panel-heading">
        <h2 id="cancellation-review-title">Yêu cầu hủy chờ duyệt (<?= (int) $cancellationQueue['total'] ?>)</h2>
    </div>
    <?php if (!$cancellationQueue['items']): ?>
        <p><?= $query === '' ? 'Chưa có đề xuất từ nhân viên.' : 'Không tìm thấy yêu cầu phù hợp.' ?></p>
    <?php endif; ?>
    <?php foreach ($cancellationQueue['items'] as $request):
        $requestId = (int) $request['cancellation_id'];
        $decision = $request['policy_decision'];
    ?>
        <details id="cancellation-<?= $requestId ?>" class="staff-danger-details"<?= count($cancellationQueue['items']) === 1 ? ' open' : '' ?>>
            <summary>#<?= $requestId ?> · <?= e($request['booking_code']) ?> · <?= e($request['customer_name']) ?><?= $decision['eligible'] ? ' · ' . e(money($decision['proposed_amount'])) : '' ?></summary>
            <dl class="staff-definition-list">
                <div><dt>Đơn đặt</dt><dd><a href="<?= e(base_url('/admin/bookings/' . (int) $request['booking_id'])) ?>"><?= e($request['booking_code']) ?></a></dd></div>
                <div><dt>Nhân viên gửi</dt><dd><?= e($request['submitter_name'] ?? '—') ?></dd></div>
                <div><dt>Ngày gửi đề xuất</dt><dd><?= e($request['submitted_to_admin_at'] ?? '—') ?></dd></div>
                <?php if (isset($decision['paid_amount'])): ?>
                    <div><dt>Đã đối soát</dt><dd><?= e(money($decision['paid_amount'])) ?></dd></div>
                <?php endif; ?>
                <?php if ($decision['eligible']): ?>
                    <div><dt>Tỷ lệ hoàn</dt><dd><?= e($decision['refund_percent']) ?>%</dd></div>
                    <div><dt>Tiền hoàn</dt><dd><?= e(money($decision['proposed_amount'])) ?></dd></div>
                <?php endif; ?>
                <div class="staff-definition-wide"><dt>Lý do khách gửi</dt><dd><?= nl2br(e($request['reason'] ?: 'Không ghi lý do')) ?></dd></div>
                <?php if ($request['submission_note']): ?>
                    <div class="staff-definition-wide"><dt>Ghi chú nhân viên</dt><dd><?= nl2br(e($request['submission_note'])) ?></dd></div>
                <?php endif; ?>
            </dl>
            <?php if (!$decision['eligible']): ?><p class="staff-warning"><?= e($decision['reason']) ?></p><?php endif; ?>
            <?php if ($decision['eligible'] || $decision['manual_allowed']): ?>
                <form class="staff-action-form" method="post" action="<?= e(base_url($reviewAction)) ?>"
                      onsubmit="return confirm('Duyệt yêu cầu hủy và trả chỗ cho tour?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="request_id" value="<?= $requestId ?>">
                    <input type="hidden" name="decision" value="approve">
                    <input type="hidden" name="quote" value="<?= e(staff_operations_cancellation_quote($decision)) ?>">
                    <?php if ($decision['manual_allowed']): ?>
                        <label>Tỷ lệ hoàn cho riêng đơn này (%)<input type="number" name="refund_percent" min="0" max="100" step="0.01" data-required aria-required="true"></label>
                        <label>Lý do quyết định<textarea name="note" rows="2" maxlength="2800" data-required aria-required="true"></textarea></label>
                    <?php endif; ?>
                    <div><button class="staff-primary-button" type="submit">Duyệt hủy</button></div>
                </form>
            <?php endif; ?>
            <details class="staff-danger-details">
                <summary>Từ chối yêu cầu hủy</summary>
                <form class="staff-action-form" method="post" action="<?= e(base_url($reviewAction)) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="request_id" value="<?= $requestId ?>">
                    <input type="hidden" name="decision" value="reject">
                    <label>Lý do từ chối<textarea name="note" rows="2" maxlength="5000" data-required aria-required="true"></textarea></label>
                    <button class="staff-danger-button" type="submit">Từ chối</button>
                </form>
            </details>
        </details>
    <?php endforeach; ?>
    <?php if ($cancellationQueue['pages'] > 1): ?>
        <nav class="staff-pagination" aria-label="Trang yêu cầu hủy">
            <?php if ($cancellationQueue['page'] > 1): ?>
                <a href="<?= e(base_url($reviewPath . '?' . http_build_query(['q' => $query, 'review_page' => $cancellationQueue['page'] - 1]) . '#cancellation-review')) ?>">Trang trước</a>
            <?php endif; ?>
            <span>Trang <?= (int) $cancellationQueue['page'] ?>/<?= (int) $cancellationQueue['pages'] ?></span>
            <?php if ($cancellationQueue['page'] < $cancellationQueue['pages']): ?>
                <a href="<?= e(base_url($reviewPath . '?' . http_build_query(['q' => $query, 'review_page' => $cancellationQueue['page'] + 1]) . '#cancellation-review')) ?>">Trang sau</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
</section>
