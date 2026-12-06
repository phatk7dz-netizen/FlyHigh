<?php
$title = 'Không tải được dữ liệu';
$activePage = '';
$staffLayout = true;
require __DIR__ . '/../layouts/header.php';
?>
<section class="staff-shell">
    <?php require __DIR__ . '/_sidebar.php'; ?>
    <div class="staff-content">
        <div class="staff-error-card">
            <p class="staff-eyebrow">Kết nối dữ liệu</p>
            <h1>Chưa thể tải dữ liệu nhân viên</h1>
            <p>Không thể đọc dữ liệu cho chức năng này. Chi tiết lỗi:</p>
            <?php if (!empty($databaseError)): ?>
                <pre class="alert alert-error" role="alert" style="white-space:pre-wrap;overflow-wrap:anywhere"><?= e($databaseError) ?></pre>
            <?php else: ?>
                <p>Hãy kiểm tra cấu hình MySQL trong .env và schema FlyHigh.</p>
            <?php endif; ?>
            <a class="staff-primary-link" href="<?= e(base_url('/staff/dashboard')) ?>">Thử tải lại</a>
        </div>
    </div>
</section>
<?php require __DIR__ . '/../layouts/footer.php'; ?>
