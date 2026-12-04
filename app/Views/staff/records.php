<?php
$title = $title ?? 'Quản lý';
$staffLayout = true;
$idKeys = ['transactions' => 'transaction_id', 'no-money' => 'transaction_id', 'cancellations' => 'cancellation_id', 'refunds' => 'refund_id', 'departures' => 'departure_id', 'reports' => 'report_id', 'support' => 'request_id'];
$idKey = $idKeys[$activePage] ?? 'id';
$detailBases = ['no-money' => '/staff/transactions'];
$detailBase = $detailBases[$activePage] ?? $basePath;
$queryArgs = ['q' => $search, 'status' => $status];
if ($dateFilters) { $queryArgs['date_from'] = $dateFrom; $queryArgs['date_to'] = $dateTo; }
require __DIR__ . '/../layouts/header.php';
?>
<section class="staff-shell">
    <?php require __DIR__ . '/_sidebar.php'; ?>
    <div class="staff-content">
        <div class="staff-topbar"><div><p class="staff-eyebrow"><?= e($activePage === 'transactions' || $activePage === 'no-money' ? 'Thanh toán' : 'Nghiệp vụ nhân viên') ?></p><h1><?= e($title) ?></h1><p><?= e($description) ?></p></div></div>
        <?php if ($message = flash('success')): ?><p class="alert alert-success" role="status"><?= e($message) ?></p><?php endif; ?>
        <?php if ($message = flash('error')): ?><p class="alert alert-error" role="alert"><?= e($message) ?></p><?php endif; ?>
        <section class="staff-panel">
            <form class="staff-filter-form" method="get" action="<?= e(base_url($basePath)) ?>">
                <label class="staff-search-field" for="staff-search">Tìm kiếm
                    <input id="staff-search" type="search" name="q" value="<?= e($search) ?>" placeholder="Mã, tên hoặc nội dung">
                </label>
                <?php if ($statuses !== []): ?><label class="staff-status-field" for="staff-status">Trạng thái
                    <select id="staff-status" name="status"><option value="">Tất cả</option><?php foreach ($statuses as $option): ?><option value="<?= e($option) ?>" <?= $status === $option ? 'selected' : '' ?>><?= e(staff_status_label($option)) ?></option><?php endforeach; ?></select>
                </label><?php endif; ?>
                <?php if ($dateFilters): ?><label class="staff-date-field" for="staff-date-from">Từ ngày<input id="staff-date-from" type="date" name="date_from" value="<?= e($dateFrom) ?>"></label><label class="staff-date-field" for="staff-date-to">Đến ngày<input id="staff-date-to" type="date" name="date_to" value="<?= e($dateTo) ?>"></label><?php endif; ?>
                <button type="submit">Tìm / lọc</button>
                <?php if ($search !== '' || $status !== '' || $dateFrom !== '' || $dateTo !== ''): ?><a class="staff-reset-link" href="<?= e(base_url($basePath)) ?>">Xóa lọc</a><?php endif; ?>
            </form>
            <div class="staff-results-caption">Có <strong><?= number_format((int) $total) ?></strong> kết quả</div>
            <?php if ($rows === []): ?>
                <div class="staff-empty"><strong><?= e($emptyText) ?></strong><p>Dữ liệu sẽ hiển thị tại đây khi database có bản ghi phù hợp.</p></div>
            <?php else: ?>
                <div class="staff-table-wrap"><table class="staff-table"><thead><tr><?php foreach ($fields as $field): ?><th><?= e($field['label']) ?></th><?php endforeach; ?><th></th></tr></thead><tbody>
                    <?php foreach ($rows as $row): ?><tr>
                        <?php foreach ($fields as $field): $value = $row[$field['key']] ?? null; ?><td>
                            <?php if (($field['format'] ?? '') === 'money'): ?><?= $value === null ? '—' : e(staff_money($value)) ?>
                            <?php elseif (($field['format'] ?? '') === 'date'): ?><?= e(staff_datetime($value, true)) ?>
                            <?php elseif (($field['format'] ?? '') === 'datetime'): ?><?= e(staff_datetime($value)) ?>
                            <?php elseif (($field['format'] ?? '') === 'status'): ?><span class="staff-status status-<?= e(staff_status_class((string) $value)) ?>"><?= e(staff_status_label((string) $value)) ?></span>
                            <?php elseif (($field['format'] ?? '') === 'percent'): ?><?= $value === null ? '—' : e(number_format((float) $value, 2, ',', '.') . '%') ?>
                            <?php else: ?><?= $value === null || $value === '' ? '—' : e($value) ?><?php endif; ?>
                        </td><?php endforeach; ?>
                        <td><a class="staff-row-link" href="<?= e(base_url($detailBase . '/' . (int) ($row[$idKey] ?? 0))) ?>">Chi tiết</a></td>
                    </tr><?php endforeach; ?>
                </tbody></table></div>
                <?php if ($pages > 1): ?><nav class="staff-pagination" aria-label="Phân trang">
                    <?php if ($page > 1): ?><a href="<?= e(base_url($basePath) . '?' . http_build_query($queryArgs + ['page' => $page - 1])) ?>">← Trước</a><?php else: ?><span class="disabled">← Trước</span><?php endif; ?>
                    <span>Trang <?= number_format((int) $page) ?> / <?= number_format((int) $pages) ?></span>
                    <?php if ($page < $pages): ?><a href="<?= e(base_url($basePath) . '?' . http_build_query($queryArgs + ['page' => $page + 1])) ?>">Sau →</a><?php else: ?><span class="disabled">Sau →</span><?php endif; ?>
                </nav><?php endif; ?>
            <?php endif; ?>
        </section>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
