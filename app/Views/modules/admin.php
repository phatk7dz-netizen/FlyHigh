<?php
$title = 'Quản lý ' . $cfg['label'];
$adminLayout = true;
$activePage = $moduleKey;
$base = '/admin/' . $moduleKey;
$filters = $cfg['filter'] ?? [];
$userStatuses = ['active' => 'Hoạt động', 'inactive' => 'Ngừng hoạt động'];
$fieldStatuses = [
    'user_status' => $userStatuses,
    'tour_status' => $userStatuses + ['draft' => 'Bản nháp'],
    'departure_status' => ['open' => 'Đang mở', 'full' => 'Đã đủ chỗ', 'cancelled' => 'Đã hủy', 'completed' => 'Đã hoàn thành'],
];
$moduleStatusFields = ['departures' => 'departure_status', 'customers' => 'user_status'];
$statusOptions = $fieldStatuses[$moduleStatusFields[$moduleKey] ?? 'tour_status'];
$filterOptionKeys = ['category_id' => 'category', 'destination_id' => 'destination', 'tour_id' => 'tour'];
$nameFields = ['category_id' => 'category_name', 'destination_id' => 'destination_name', 'tour_id' => 'tour_name'];
$genderLabels = ['male' => 'Nam', 'female' => 'Nữ', 'other' => 'Khác'];
require __DIR__ . '/../layouts/header.php';
?>
<section class="staff-shell"><?php require __DIR__ . '/../admin/_sidebar.php'; ?><div class="staff-content">
<div class="staff-topbar"><div><p class="staff-eyebrow">Quản trị FlyHigh</p><h1><?=e($cfg['label'])?></h1></div></div>
<?php if ($message=flash('success')): ?><p><?=e($message)?></p><?php endif; ?>
<?php if ($message=flash('error')): ?><p role="alert"><?=e($message)?></p><?php endif; ?>
<?php if ($moduleKey === 'tours' && $detail) require __DIR__ . '/../admin/_tour-images.php'; ?>
<section class="staff-panel admin-module-panel">
<form class="staff-filter-form admin-module-filter" method="get" action="<?=e(base_url($base))?>">
    <label class="staff-search-field">Tìm kiếm <input type="search" name="q" maxlength="200" value="<?= e(search_text()) ?>"></label>
    <?php foreach($filters as $key): ?><label><?=e($cfg['fields'][$key][0])?>
        <?php if (isset($filterOptionKeys[$key])): $opKey = $filterOptionKeys[$key]; ?>
            <select name="<?=e($key)?>"><option value="">Tất cả</option><?php foreach($options[$opKey]??[] as $option): ?><option value="<?=$option['id']?>" <?=(input_text($_GET, $key)===(string)$option['id'])?'selected':''?>><?=e($option['name'])?></option><?php endforeach; ?></select>
        <?php elseif($key==='status'): ?><select name="status"><option value="">Tất cả</option><?php foreach($statusOptions as $v=>$label): ?><option value="<?=e($v)?>" <?=(input_text($_GET, 'status')===$v)?'selected':''?>><?=e($label)?></option><?php endforeach; ?></select><?php endif; ?>
    </label><?php endforeach; ?>
    <button type="submit">Lọc</button> <a class="staff-reset-link" href="<?=e(base_url($base))?>">Xóa lọc</a>
</form>
</section>
<section class="staff-panel admin-module-panel">
<h2><?= $detail ? 'Chi tiết bản ghi #' . (int)$detail['id'] : 'Thêm mới' ?></h2>
<form method="post" action="<?=e(base_url($base.'/save'))?>" enctype="multipart/form-data" class="staff-action-form admin-entry-form">
    <?=csrf_field()?><?php if($detail): ?><input type="hidden" name="id" value="<?=$detail['id']?>"><?php endif; ?>
    <?php foreach($cfg['fields'] as $key=>$field):
        $value = form_old($key, $base . '/save', (string) ($detail[$key] ?? ''));
        if (!$detail && $moduleKey === 'images' && $key === 'tour_id') {
            $value = input_text($_GET, 'tour_id');
        }
        $limit = admin_catalog_text_limit($cfg['table'], $key, $field[1]);
        $lengthAttribute = $limit === null ? '' : ' maxlength="' . $limit . '"';
    ?>
        <p><label><?=e($field[0])?><?= $field[2]?' *':'' ?>
        <?php if($field[1]==='textarea'): ?><textarea name="<?=e($key)?>" rows="4"<?= $lengthAttribute ?> <?= $field[2]?'data-required aria-required="true"':'' ?>><?=e($value)?></textarea>
        <?php elseif(in_array($field[1],['category','destination','tour'],true)): $optionsKey=$field[1]; ?><select name="<?=e($key)?>" data-required aria-required="true"><option value="">Chọn</option><?php foreach($options[$optionsKey]??[] as $option): ?><option value="<?=$option['id']?>" <?=((string)$value===(string)$option['id'])?'selected':''?>><?=e($option['name'])?></option><?php endforeach; ?></select>
        <?php elseif (in_array($key, ['image', 'image_url'], true)): ?><input type="<?= $key === 'image' ? 'url' : 'text' ?>" name="<?=e($key)?>" value="<?=e($value)?>"<?= $lengthAttribute ?> placeholder="https://example.com/anh.jpg" oninput="const p=this.parentElement.querySelector('img'); if(p){p.src=this.value; p.hidden=!this.value}"><img <?= $value ? 'src="' . e(client_image_url($value) ?? $value) . '"' : 'hidden' ?> alt="Ảnh xem trước" style="max-width:180px;max-height:120px;object-fit:cover" onerror="this.hidden=true">
        <?php elseif($field[1]==='checkbox'): ?><input type="checkbox" name="<?=e($key)?>" value="1" <?=((int)$value===1)?'checked':''?>>
        <?php elseif (isset($fieldStatuses[$field[1]])): ?><select name="<?=e($key)?>" data-required aria-required="true"><?php foreach($fieldStatuses[$field[1]] as $v=>$label): ?><option value="<?=e($v)?>" <?=((string)$value===$v || ($value==='' && $v==='active'))?'selected':''?>><?=e($label)?></option><?php endforeach; ?></select>
        <?php elseif ($key === 'gender'): ?><select name="gender"><option value="">Chưa cập nhật</option><?php foreach ($genderLabels as $option => $label): ?><option value="<?= e($option) ?>" <?= $value === $option ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
        <?php else: ?>
            <input type="<?= e($key === 'phone' ? 'tel' : ($field[1] === 'decimal' ? 'number' : $field[1])) ?>" name="<?=e($key)?>" value="<?=e($value)?>"<?= $lengthAttribute ?>
                <?= $field[2] ? 'data-required aria-required="true"' : '' ?>
                <?= $key === 'full_name' ? 'minlength="2"' : '' ?>
                <?= $key === 'address' || ($key === 'name' && $moduleKey === 'tours') ? 'minlength="5"' : '' ?>
                <?= $field[1] === 'number' ? 'min="1" max="' . admin_catalog_integer_max($key) . '" step="1"' : '' ?>
                <?= $field[1] === 'decimal' ? 'min="0.01" max="9999999999.99" step="0.01"' : '' ?>
                <?= $key === 'departure_date' && $departureMinDate ? 'min="' . e($departureMinDate) . '"' : '' ?>
                <?= $key === 'birth_date' ? 'max="' . date('Y-m-d') . '"' : '' ?>>
        <?php endif; ?>
        <?= form_field_error($key, $base . '/save') ?>
        </label></p>
    <?php endforeach; ?>
    <?php if($moduleKey==='images'): ?><p><label>Ảnh tải từ thiết bị (JPG, JPEG, PNG, WEBP; tối đa 5 MB)<input type="file" name="image_file" accept="image/jpeg,image/png,image/webp"></label></p><?php endif; ?>
    <?php if($moduleKey==='customers'): ?><p><label>Mật khẩu <?= $detail?'(để trống nếu không đổi)':'*' ?><input type="password" name="password" autocomplete="new-password" <?= $detail?'':'data-required aria-required="true"' ?>></label></p><?php endif; ?>
    <button class="staff-primary-button" type="submit">Lưu</button> <?php if($detail): ?><a href="<?=e(base_url($base))?>">Bỏ xem chi tiết</a><?php endif; ?>
</form>
</section>
<section class="staff-panel admin-module-panel">
<h2>Danh sách (<?=$total?>)</h2>
<div class="staff-table-wrap"><table class="staff-table"><thead><tr><th>Mã</th><?php foreach($cfg['fields'] as $field): ?><th><?=e($field[0])?></th><?php endforeach; ?><th>Thao tác</th></tr></thead><tbody>
<?php foreach ($rows as $row): ?>
    <tr><td><?= (int) $row['id'] ?></td>
    <?php foreach ($cfg['fields'] as $key => $field):
        $value = $row[$key] ?? null;
        $display = $value;
        if (isset($nameFields[$key])) {
            $display = $row[$nameFields[$key]] ?? $value;
        } elseif ($key === 'status') {
            $display = status_label($value);
        } elseif ($key === 'gender') {
            $display = $genderLabels[$value] ?? $value;
        }
    ?>
        <td<?= $field[1] === 'textarea' ? ' class="admin-table-text"' : '' ?>><?php if (in_array($key, ['image', 'image_url'], true) && $display): ?>
            <img src="<?= e(client_image_url($display) ?? $display) ?>" alt="Ảnh <?= e($row['name'] ?? 'tour') ?>" style="width:120px;height:80px;object-fit:cover" onerror="this.hidden=true">
        <?php else: ?><?= e($display) ?><?php endif; ?></td>
    <?php endforeach; ?>
    <td><a class="staff-row-link" href="<?= e(base_url($base . '?id=' . $row['id'])) ?>">Chi tiết / sửa</a>
        <form method="post" action="<?= e(base_url($base . '/delete')) ?>" onsubmit="return confirm('Xác nhận xóa hoặc ngừng hoạt động bản ghi này?')" style="display:inline">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><button type="submit"><?= $moduleKey === 'customers' ? 'Ngừng hoạt động' : 'Xóa' ?></button>
        </form>
    </td></tr>
<?php endforeach; ?>
<?php if(!$rows): ?><tr><td colspan="<?=count($cfg['fields'])+2?>">Chưa có dữ liệu phù hợp.</td></tr><?php endif; ?></tbody></table></div>
<nav class="staff-pagination" aria-label="Phân trang"><?php if($page>1): ?><a href="<?=e(base_url($base.'?'.http_build_query(array_merge($_GET,['page'=>$page-1]))))?>">Trước</a><?php endif; ?> Trang <?=$page?>/<?=$pages?> <?php if($page<$pages): ?><a href="<?=e(base_url($base.'?'.http_build_query(array_merge($_GET,['page'=>$page+1]))))?>">Sau</a><?php endif; ?></nav>
</section>
</div></section><?php require __DIR__ . '/../layouts/footer.php'; ?>
