<?php
$title = $title ?? 'FlyHigh';
$clientLayout = FLYHIGH_PORTAL === 'customer';
$stylesheet = $clientLayout ? 'css/client.css' : 'css/app.css';
$styleVersion = filemtime(__DIR__ . '/../../../public/assets/' . $stylesheet);
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= e($title) ?> · FlyHigh</title>
    <link rel="stylesheet" href="<?= e(asset_url('css/fonts.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url($stylesheet) . '?v=' . $styleVersion) ?>">
</head>
<body<?= $clientLayout ? ' class="client-site"' : '' ?>>
<?php if ($clientLayout): ?>
    <?php require __DIR__ . '/client-header.php'; ?>
<?php else: ?>
    <?php
    $portalRoot = '/' . FLYHIGH_PORTAL;
    $portalLabel = FLYHIGH_PORTAL === 'admin' ? 'Quản trị' : 'Nhân viên';
    $portalSignedIn = isset($_SESSION['user']);
    ?>
    <header>
        <a href="<?= e(base_url($portalRoot . ($portalSignedIn ? '/dashboard' : '/login'))) ?>">FlyHigh · <?= e($portalLabel) ?></a>
        <?php if ($portalSignedIn): ?>
            <nav aria-label="<?= e('Điều hướng khu vực ' . $portalLabel) ?>">
                <form method="post" action="<?= e(base_url($portalRoot . '/logout')) ?>">
                    <?= csrf_field() ?>
                    <button type="submit">Đăng xuất</button>
                </form>
            </nav>
        <?php endif; ?>
    </header>
<?php endif; ?>
<main<?= $clientLayout ? ' id="main-content" class="client-main"' : '' ?>>
<?php if ($success = flash('success')): ?><p class="notice success" role="status"><?= e($success) ?></p><?php endif; ?>
<?php if ($errorMessage = flash('error')): ?><p class="notice error" role="alert"><?= e($errorMessage) ?></p><?php endif; ?>
