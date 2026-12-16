<?php
$labels=['staff'=>'Nhân viên','refunds'=>'Phê duyệt hoàn tiền','posts'=>'Bài viết','reviews'=>'Đánh giá','settings'=>'Cấu hình hệ thống'];
$title=$labels[$module]??'Quản trị'; $adminLayout=true; $activePage=$module; require __DIR__.'/../layouts/header.php';
$moduleColumns = [
    'staff' => ['id'=>'Mã nhân viên','full_name'=>'Họ tên','email'=>'Email','phone'=>'Điện thoại','status'=>'Trạng thái','role'=>'Vai trò'],
    'refunds' => ['id'=>'Mã đề xuất','booking_code'=>'Mã đơn','contact_name'=>'Khách hàng','contact_email'=>'Email',
        'paid_amount'=>'Đã nhận','refund_percent'=>'Tỷ lệ hoàn','proposed_amount'=>'Đề xuất hoàn','actual_amount'=>'Thực hoàn',
        'refund_status'=>'Trạng thái','reason'=>'Lý do hủy','note'=>'Ghi chú','transaction_reference'=>'Mã giao dịch','created_at'=>'Ngày lập','refunded_at'=>'Ngày hoàn'],
    'posts' => ['id'=>'Mã bài viết','title'=>'Tiêu đề','content'=>'Nội dung','status'=>'Trạng thái','published_at'=>'Ngày xuất bản','created_at'=>'Ngày tạo'],
    'reviews' => ['id'=>'Mã đánh giá','full_name'=>'Khách hàng','tour_name'=>'Tên tour','rating'=>'Điểm đánh giá','content'=>'Nội dung','status'=>'Trạng thái','created_at'=>'Ngày gửi'],
    'settings' => ['setting_key'=>'Khóa cấu hình','setting_value'=>'Giá trị'],
];
$columns = $moduleColumns[$module];
$settingLabels = [
    'deposit_percent'=>'Tỷ lệ đặt cọc (%)', 'deposit_deadline_hours'=>'Hạn đặt cọc (giờ)',
    'minimum_booking_advance_days'=>'Số ngày tối thiểu để đặt tour',
    'balance_deadline_days_before_departure'=>'Hạn thanh toán số dư (số ngày trước khởi hành)',
    'company_phone'=>'Điện thoại công ty', 'company_email'=>'Email công ty',
    'company_address'=>'Địa chỉ công ty', 'office_hours'=>'Giờ làm việc', 'site_name'=>'Tên trang web',
];
?>
<section class="staff-shell"><?php require __DIR__.'/../admin/_sidebar.php'; ?>
<div class="staff-content"><div class="staff-topbar"><div><p class="staff-eyebrow">Quản trị FlyHigh</p><h1><?=e($labels[$module])?></h1></div></div><p data-admin-message role="status" hidden></p>
<?php if($module==='refunds'): ?><section class="staff-panel admin-module-panel"><form class="staff-filter-form" method="get"><label class="staff-search-field">Tìm đơn / khách / lý do <input name="q" value="<?=e($query)?>"></label><button type="submit">Tìm</button></form></section>
<?php elseif(in_array($module,['staff','posts','reviews'],true)): ?><section class="staff-panel admin-module-panel"><form class="staff-filter-form" method="get"><label class="staff-search-field">Tìm kiếm <input name="q" value="<?=e($query)?>"></label><button type="submit">Tìm</button></form></section><?php endif; ?>
<?php if ($module === 'refunds') require __DIR__ . '/../admin/_cancellation-review.php'; ?>
<?php if(in_array($module,['staff','posts','settings'],true)): ?><section class="staff-panel admin-module-panel"><h2><?=$detail?'Chỉnh sửa':'Thêm mới'?></h2><form class="staff-action-form admin-entry-form" method="post" action="<?=e(base_url('/admin/manage/'.$module.'/save'))?>" data-admin-ajax><?=csrf_field()?><?php if($detail):?><input type="hidden" name="id" value="<?=e($detail['id'])?>"><?php endif;?>
<?php if($module==='staff'): ?><p><label>Họ tên *<input name="full_name" minlength="2" maxlength="100" data-required aria-required="true" value="<?=e($detail['full_name']??'')?>"></label></p><p><label>Email *<input type="email" name="email" maxlength="190" data-required aria-required="true" value="<?=e($detail['email']??'')?>"></label></p><p><label>Điện thoại<input type="tel" name="phone" maxlength="10" inputmode="numeric" value="<?=e($detail['phone']??'')?>"></label></p><p><label>Mật khẩu <?=$detail?'(bỏ trống nếu giữ nguyên)':'*'?><input type="password" name="password" <?=$detail?'':'data-required aria-required="true"'?> autocomplete="new-password"></label></p><p><label>Trạng thái<select name="status"><option value="active">Hoạt động</option><option value="locked" <?=($detail['status']??'')==='locked'?'selected':''?>>Đã khóa</option></select></label></p>
<?php elseif($module==='posts'): ?><p><label>Tiêu đề *<input name="title" maxlength="200" data-required aria-required="true" value="<?=e($detail['title']??'')?>"></label></p><p><label>Ảnh đại diện (URL)<input type="url" name="thumbnail" maxlength="255" value="<?=e($detail['thumbnail']??'')?>"></label></p><p><label>Nội dung *<textarea name="content" maxlength="12000" data-required aria-required="true" rows="8"><?=e($detail['content']??'')?></textarea></label></p><?php if(!empty($detail['content'])):?><details><summary>Xem trước bài viết</summary><div><?=nl2br(e($detail['content']))?></div></details><?php endif;?><p><label>Trạng thái<select name="status"><option value="draft">Bản nháp</option><option value="published" <?=($detail['status']??'')==='published'?'selected':''?>>Xuất bản</option><option value="hidden" <?=($detail['status']??'')==='hidden'?'selected':''?>>Ẩn</option></select></label></p>
<?php else: ?><p><label>Khóa cấu hình *<input name="setting_key" minlength="2" maxlength="100" pattern="[A-Za-z0-9_.\-]+" data-required aria-required="true" value="<?=e($detail['setting_key']??'')?>"></label></p><p><label>Giá trị<textarea name="setting_value" rows="3" maxlength="2000"><?=e($detail['setting_value']??'')?></textarea></label></p><?php endif; ?><button class="staff-primary-button" type="submit">Lưu</button></form></section><?php endif;?>
<section class="staff-panel admin-module-panel">
<h2><?= $module === 'refunds' ? 'Hồ sơ hoàn tiền' : 'Danh sách' ?> (<?=count($rows)?>)</h2>
<div class="staff-table-wrap"><table class="staff-table"><thead><tr><?php foreach ($columns as $label): ?><th><?= e($label) ?></th><?php endforeach; ?><th>Thao tác</th></tr></thead><tbody>
<?php foreach ($rows as $row): ?><tr data-row-id="<?=e($row['id']??'')?>">
    <?php foreach ($columns as $key => $label):
        $value = $row[$key] ?? null;
        if ($key === 'actual_amount' && empty($row['refunded_at'])) $value = null;
        if ($key === 'proposed_amount' && (float) $value <= 0) $value = $row['refund_amount'] ?? $value;
        $display = $value;
        if ($value === null || $value === '') {
            $display = '—';
        } elseif ($key === 'status' || $key === 'refund_status') {
            $display = status_label((string) $value);
        } elseif ($key === 'role') {
            $display = role_label((string) $value);
        } elseif ($key === 'setting_key') {
            $display = $settingLabels[$value] ?? $value;
        } elseif (in_array($key, ['paid_amount', 'proposed_amount', 'actual_amount'], true)) {
            $display = money($value);
        } elseif ($key === 'refund_percent') {
            $display = $value . ' %';
        }
    ?><td><?php if (in_array($key, ['content', 'reason', 'note'], true) && $value): ?><details><summary>Xem</summary><?= nl2br(e($value)) ?></details><?php else: ?><?= e($display) ?><?php endif; ?></td><?php endforeach; ?>
    <td><?php if(in_array($module,['staff','posts','settings'],true)):?><a href="?id=<?=e($row['id'])?>">Sửa</a> <?php endif;?>
<?php if (in_array($module, ['staff', 'posts', 'reviews'], true)):
    if ($module === 'staff') {
        $isActive = $row['status'] === 'active';
        $nextState = $isActive ? 'locked' : 'active';
        $actionLabel = $isActive ? 'Khóa' : 'Mở khóa';
    } else {
        $isPublished = $row['status'] === 'published';
        $nextState = $isPublished ? 'hidden' : 'published';
        $actionLabel = $isPublished ? 'Ẩn' : ($module === 'posts' ? 'Xuất bản' : 'Hiện');
    }
?><form method="post" action="<?=e(base_url('/admin/manage/'.$module.'/state'))?>" data-admin-ajax><?=csrf_field()?><input type="hidden" name="id" value="<?=e($row['id'])?>"><input type="hidden" name="module" value="<?=e($module)?>"><input type="hidden" name="state" value="<?=e($nextState)?>"><button type="submit"><?=e($actionLabel)?></button></form><?php endif;?>
<?php if($module==='refunds'&&($row['refund_status']??'')==='pending'):?><form method="post" action="<?=e(base_url('/admin/manage/refunds/decision'))?>" data-admin-ajax><?=csrf_field()?><input type="hidden" name="id" value="<?=e($row['id'])?>"><input type="hidden" name="decision" value="approved"><button type="submit">Duyệt</button></form><form method="post" action="<?=e(base_url('/admin/manage/refunds/decision'))?>" data-admin-ajax><?=csrf_field()?><input type="hidden" name="id" value="<?=e($row['id'])?>"><input type="hidden" name="decision" value="rejected"><input name="note" maxlength="5000" data-required aria-required="true" placeholder="Lý do từ chối"><button type="submit">Từ chối</button></form><?php endif;?>
<?php if(!in_array($module,['refunds'],true)):?><form method="post" action="<?=e(base_url('/admin/manage/'.$module.'/delete'))?>" data-admin-ajax><?=csrf_field()?><input type="hidden" name="id" value="<?=e($row['id'])?>"><button type="submit"><?= $module === 'staff' ? 'Khóa tài khoản' : 'Xóa' ?></button></form><?php endif;?></td></tr><?php endforeach;?><?php if(!$rows):?><tr><td colspan="<?= count($columns) + 1 ?>">Chưa có dữ liệu.</td></tr><?php endif;?></tbody></table></div>
</section>
</div></section>
<script>
(() => {
    const message = document.querySelector('[data-admin-message]');
    const noticeKey = 'flyhigh.admin.notice:' + location.pathname;
    function announce(text, success) {
        message.hidden = false;
        message.className = success ? 'notice success' : 'notice error';
        message.textContent = text;
        message.scrollIntoView({ block: 'nearest' });
    }
    const pending = sessionStorage.getItem(noticeKey);
    if (pending) {
        sessionStorage.removeItem(noticeKey);
        announce(pending, true);
    }
    document.querySelectorAll('[data-admin-ajax]').forEach(form => form.addEventListener('submit', async event => {
        event.preventDefault();
        const button = event.submitter || form.querySelector('button[type="submit"]');
        if (!button || button.disabled) return;
        const action = new URL(form.action).pathname;
        if (/\/(?:delete|decision)$/.test(action) && !confirm('Xác nhận thực hiện thao tác này?')) return;
        const label = button.textContent;
        const body = new FormData(form);
        button.disabled = true;
        button.textContent = 'Đang xử lý…';
        try {
            const response = await fetch(form.action, { method: 'POST', body, headers: { 'X-Requested-With': 'fetch' } });
            const data = await response.json();
            if (!response.ok || !data.ok) {
                if (data.errors) form.dispatchEvent(new CustomEvent('form-errors', { detail: data.errors }));
                throw new Error(data.message || 'Thao tác thất bại.');
            }
            sessionStorage.setItem(noticeKey, data.message || 'Đã lưu thay đổi.');
            const next = new URL(location.href);
            next.searchParams.delete('id');
            location.assign(next);
        } catch (error) {
            announce(error.message || 'Không thể kết nối. Vui lòng thử lại.', false);
            button.disabled = false;
            button.textContent = label;
        }
    }));
})();
</script>
<?php require __DIR__.'/../layouts/footer.php'; ?>
