<?php
$title = 'Quản lý ' . $cfg['label'];
$adminLayout = true;
$activePage = $moduleKey;
$base = '/admin/' . $moduleKey;
$filters = $cfg['filter'] ?? [];
$statusOptions = ['status' => $moduleKey === 'departures' ? ['open'=>'Đang mở','full'=>'Đã đủ chỗ','cancelled'=>'Đã hủy','completed'=>'Đã hoàn thành'] : ($moduleKey === 'customers' ? ['active'=>'Hoạt động','inactive'=>'Ngừng hoạt động'] : ['active'=>'Hoạt động','inactive'=>'Ngừng hoạt động','draft'=>'Bản nháp'])];
require __DIR__ . '/../layouts/header.php';
?>
<section class="staff-shell"><?php require __DIR__ . '/../admin/_sidebar.php'; ?><div class="staff-content admin-main"><div class="admin-page-head"><div><span class="admin-kicker">QUẢN TRỊ FLYHIGH</span><h1><?=e($cfg['label'])?></h1></div><span class="admin-user-chip"><?=e($_SESSION['user']['name']??'Admin')?></span></div>
<?php if ($message=flash('success')): ?><p><?=e($message)?></p><?php endif; ?>
<?php if ($message=flash('error')): ?><p role="alert"><?=e($message)?></p><?php endif; ?>
<form method="get" action="<?=e(base_url($base))?>">
    <label>Tìm kiếm <input type="search" name="q" value="<?=e($_GET['q']??'')?>"></label>
    <?php foreach($filters as $key): ?><label><?=e($cfg['fields'][$key][0])?>
        <?php if(in_array($key,['category_id','destination_id','tour_id'],true)): $opKey=match($key){'category_id'=>'category','destination_id'=>'destination',default=>'tour'}; ?>
            <select name="<?=e($key)?>"><option value="">Tất cả</option><?php foreach($options[$opKey]??[] as $option): ?><option value="<?=$option['id']?>" <?=((string)($_GET[$key]??'')===(string)$option['id'])?'selected':''?>><?=e($option['name'])?></option><?php endforeach; ?></select>
        <?php elseif($key==='status'): ?><select name="status"><option value="">Tất cả</option><?php foreach($statusOptions['status'] as $v=>$label): ?><option value="<?=e($v)?>" <?=((string)($_GET['status']??'')===$v)?'selected':''?>><?=e($label)?></option><?php endforeach; ?></select><?php endif; ?>
    </label><?php endforeach; ?>
    <button type="submit">Lọc</button> <a href="<?=e(base_url($base))?>">Xóa lọc</a>
</form>
<h2><?= $detail ? 'Chi tiết bản ghi #' . (int)$detail['id'] : 'Thêm mới' ?></h2>
<form method="post" action="<?=e(base_url($base.'/save'))?>" enctype="multipart/form-data" class="admin-entry-form module-<?=e($moduleKey)?>">
    <?=csrf_field()?><?php if($detail): ?><input type="hidden" name="id" value="<?=$detail['id']?>"><?php endif; ?>
    <?php foreach($cfg['fields'] as $key=>$field): $value=$detail[$key]??''; ?>
        <p><label><?=e($field[0])?><?= $field[2]?' *':'' ?><br>
        <?php if($field[1]==='textarea'): ?><textarea name="<?=e($key)?>" rows="4" <?= $field[2]?'required':'' ?>><?=e($value)?></textarea>
        <?php elseif(in_array($field[1],['category','destination','tour'],true)): $optionsKey=$field[1]; ?><select name="<?=e($key)?>" required><option value="">Chọn</option><?php foreach($options[$optionsKey]??[] as $option): ?><option value="<?=$option['id']?>" <?=((string)$value===(string)$option['id'])?'selected':''?>><?=e($option['name'])?></option><?php endforeach; ?></select>
        <?php elseif(($moduleKey==='destinations' && $key==='image') || ($moduleKey==='images' && $key==='image_url')): ?><input type="<?= $moduleKey==='images'?'text':'url' ?>" name="<?=e($key)?>" value="<?=e($value)?>" placeholder="https://example.com/anh.jpg" <?= ($field[2] && !($moduleKey==='images' && $key==='image_url'))?'required':'' ?> oninput="const p=this.parentElement.querySelector('img'); if(p){p.src=this.value; p.hidden=!this.value}"><?php if($value): ?><br><img src="<?=e($value)?>" alt="Ảnh xem trước" style="max-width:180px;max-height:120px;object-fit:cover" onerror="this.hidden=true"><?php else: ?><br><img alt="Ảnh xem trước" style="max-width:180px;max-height:120px;object-fit:cover" hidden onerror="this.hidden=true"><?php endif; ?>
        <?php elseif($field[1]==='checkbox'): ?><input type="checkbox" name="<?=e($key)?>" value="1" <?=((int)$value===1)?'checked':''?>>
        <?php elseif(in_array($field[1],['tour_status','departure_status','user_status'],true)): $allowed=match($field[1]){'tour_status'=>['active'=>'Hoạt động','inactive'=>'Ngừng hoạt động','draft'=>'Bản nháp'],'departure_status'=>['open'=>'Đang mở','full'=>'Đã đủ chỗ','cancelled'=>'Đã hủy','completed'=>'Đã hoàn thành'],default=>['active'=>'Hoạt động','inactive'=>'Ngừng hoạt động']}; ?><select name="<?=e($key)?>" required><?php foreach($allowed as $v=>$label): ?><option value="<?=e($v)?>" <?=((string)$value===$v || ($value==='' && $v==='active'))?'selected':''?>><?=e($label)?></option><?php endforeach; ?></select>
        <?php elseif($field[1]==='datetime-local'): ?><input type="datetime-local" name="<?=e($key)?>" value="<?=e($value ? str_replace(' ','T',substr((string)$value,0,16)) : '')?>">
        <?php else: ?><input type="<?=e($field[1])?>" name="<?=e($key)?>" value="<?=e($value)?>" <?= $field[2]?'required':'' ?> <?= $field[1]==='number'?'min="1"':'' ?> <?= $field[1]==='decimal'?'min="0" step="0.01"':'' ?>><?php endif; ?>
        </label></p>
    <?php endforeach; ?>
    <?php if($moduleKey==='images'): ?><p><label>Ảnh tải từ thiết bị (JPG, PNG, WEBP, GIF; tối đa 5 MB)<br><input type="file" name="image_file" accept="image/jpeg,image/png,image/webp,image/gif" onchange="const u=this.form.querySelector('[name=image_url]');if(u)u.required=false"></label></p><?php endif; ?>
    <?php if($moduleKey==='customers'): ?><p><label>Mật khẩu <?= $detail?'(để trống nếu không đổi)':'*' ?><br><input type="password" name="password" minlength="8" <?= $detail?'':'required' ?>></label></p><?php endif; ?>
    <button type="submit">Lưu</button> <?php if($detail): ?><a href="<?=e(base_url($base))?>">Bỏ xem chi tiết</a><?php endif; ?>
</form>
<h2>Danh sách (<?=$total?>)</h2>
<div class="staff-table-wrap"><table><thead><tr><th>Mã</th><?php foreach($cfg['fields'] as $field): ?><th><?=e($field[0])?></th><?php endforeach; ?><th>Thao tác</th></tr></thead><tbody>
<?php foreach ($rows as $row): ?>
    <tr><td><?= (int) $row['id'] ?></td>
    <?php foreach ($cfg['fields'] as $key => $field):
        $value = $row[$key] ?? null;
        $display = match ($key) {
            'category_id' => $row['category_name'] ?? $value,
            'destination_id' => $row['destination_name'] ?? $value,
            'tour_id' => $row['tour_name'] ?? $value,
            'status' => status_label($value),
            'gender' => match ($value) { 'male' => 'Nam', 'female' => 'Nữ', 'other' => 'Khác', default => $value },
            default => $value,
        };
    ?>
        <td><?php if (in_array($key, ['image', 'image_url'], true) && $display): ?>
            <img src="<?= e(client_image_url($display) ?? $display) ?>" alt="Ảnh <?= e($row['name'] ?? 'tour') ?>" style="width:120px;height:80px;object-fit:cover" onerror="this.hidden=true">
        <?php else: ?><?= e($display) ?><?php endif; ?></td>
    <?php endforeach; ?>
    <td><a href="<?= e(base_url($base . '?id=' . $row['id'])) ?>">Chi tiết / sửa</a>
        <form method="post" action="<?= e(base_url($base . '/delete')) ?>" onsubmit="return confirm('Xác nhận xóa hoặc ngừng hoạt động bản ghi này?')" style="display:inline">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><button type="submit"><?= $moduleKey === 'customers' ? 'Ngừng hoạt động' : 'Xóa' ?></button>
        </form>
    </td></tr>
<?php endforeach; ?>
<?php if(!$rows): ?><tr><td colspan="<?=count($cfg['fields'])+2?>">Chưa có dữ liệu phù hợp.</td></tr><?php endif; ?></tbody></table></div>
<nav aria-label="Phân trang"><?php if($page>1): ?><a href="<?=e(base_url($base.'?'.http_build_query(array_merge($_GET,['page'=>$page-1]))))?>">Trước</a><?php endif; ?> Trang <?=$page?>/<?=$pages?> <?php if($page<$pages): ?><a href="<?=e(base_url($base.'?'.http_build_query(array_merge($_GET,['page'=>$page+1]))))?>">Sau</a><?php endif; ?></nav>
<div class="admin-toast" aria-live="polite"></div></div></section><?php require __DIR__ . '/../layouts/footer.php'; ?>
