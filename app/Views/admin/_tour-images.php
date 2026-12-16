<?php
$tourId = (int) $detail['id'];
$tourEditUrl = base_url('/admin/tours?id=' . $tourId);
$imageSlots = array_slice($tourImages, 0, TOUR_IMAGE_LIMIT);
$imageCount = count($imageSlots);
$selectedImageId = filter_var($_GET['image_id'] ?? '', FILTER_VALIDATE_INT);
?>
<section class="staff-panel" id="admin-tour-images" aria-labelledby="admin-tour-images-title">
    <div class="staff-panel-heading">
        <div>
            <h2 id="admin-tour-images-title">Ảnh tour (<?= $imageCount ?>/<?= TOUR_IMAGE_LIMIT ?>)</h2>
            <p class="admin-tour-photo-name"><?= e($detail['name']) ?></p>
        </div>
        <?php if (count($tourImages) > TOUR_IMAGE_LIMIT): ?>
            <a href="<?= e(base_url('/admin/images?tour_id=' . $tourId)) ?>">Quản lý tất cả ảnh →</a>
        <?php endif; ?>
    </div>
    <ol class="admin-tour-images">
        <?php for ($index = 0; $index < TOUR_IMAGE_LIMIT; $index++):
            $image = $imageSlots[$index] ?? null;
            $previewUrl = client_image_url($image['image_url'] ?? null);
            $credit = tour_image_credit($previewUrl);
            $photoLabel = $credit['caption'] ?? ($previewUrl ? parse_url($previewUrl, PHP_URL_HOST) : null);
            $number = $index + 1;
            $selected = $selectedImageId !== false && $selectedImageId === (int) ($image['id'] ?? 0)
                && ($image || $index === $imageCount);
            if ($selected) {
                $editorTitle = $image ? 'Sửa ảnh ' . $number : 'Thêm ảnh ' . $number;
                $selectedImage = $image;
                $selectedCredit = $credit;
            }
            $imageEditorUrl = $tourEditUrl . '&image_id=' . (int) ($image['id'] ?? 0) . '#tour-image-editor';
        ?>
            <li>
                <?php if ($image || $index === $imageCount): ?>
                    <a href="<?= e($imageEditorUrl) ?>"<?= $selected ? ' aria-current="true"' : '' ?>>
                        <?php if ($previewUrl): ?>
                            <img src="<?= e($previewUrl) ?>" alt="" loading="lazy">
                        <?php else: ?>
                            <span class="admin-tour-image-placeholder"><?= $image ? 'Chưa có ảnh xem trước' : '+' ?></span>
                        <?php endif; ?>
                        <span class="admin-tour-photo-label">
                            <?php if ($photoLabel): ?>
                                <strong><?= e($photoLabel) ?></strong>
                            <?php endif; ?>
                            <span><?= $image ? 'Sửa ảnh ' : 'Thêm ảnh ' ?><?= $number ?><?= !empty($image['is_primary']) ? ' · Đại diện' : '' ?></span>
                        </span>
                    </a>
                <?php else: ?>
                    <div class="admin-tour-image-empty">
                        <span class="admin-tour-image-placeholder" aria-hidden="true"></span>
                        <span>Ảnh <?= $number ?> · Trống</span>
                    </div>
                <?php endif; ?>
            </li>
        <?php endfor; ?>
    </ol>
    <?php if (isset($editorTitle)): ?>
        <form class="staff-action-form admin-entry-form" id="tour-image-editor" method="post"
              action="<?= e(base_url('/admin/images/save')) ?>" enctype="multipart/form-data"
              aria-labelledby="tour-image-editor-title">
            <?= csrf_field() ?>
            <input type="hidden" name="tour_image_editor" value="1">
            <input type="hidden" name="tour_id" value="<?= $tourId ?>">
            <input type="hidden" name="id" value="<?= (int) ($selectedImage['id'] ?? 0) ?>">
            <div class="admin-tour-image-editor-heading">
                <h3 id="tour-image-editor-title"><?= e($editorTitle) ?><?= $selectedCredit ? ' · ' . e($selectedCredit['caption']) : '' ?></h3>
                <?php if ($selectedCredit): ?>
                    <a class="staff-row-link" href="<?= e($selectedCredit['source']) ?>">Xem nguồn ảnh</a>
                <?php endif; ?>
            </div>
            <label>Đường dẫn ảnh
                <input type="text" name="image_url" maxlength="255" value="<?= e($selectedImage['image_url'] ?? '') ?>">
            </label>
            <label>Hoặc tải ảnh từ thiết bị (JPG, JPEG, PNG, WEBP, tối đa 5 MB)
                <input type="file" name="image_file" accept="image/jpeg,image/png,image/webp">
            </label>
            <div class="admin-tour-image-actions">
                <button class="staff-primary-button" type="submit">Lưu ảnh</button>
                <a class="staff-reset-link" href="<?= e($tourEditUrl . '#admin-tour-images') ?>">Hủy</a>
            </div>
        </form>
    <?php endif; ?>
</section>
