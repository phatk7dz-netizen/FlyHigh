<?php
declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$publicFile = __DIR__ . '/public' . ($path === '/' ? '/index.php' : $path);
if (str_starts_with($path, '/public/')) {
    $publicFile = __DIR__ . '/public/' . substr($path, strlen('/public/'));
}

if ($path !== '/' && is_file($publicFile)) {
    $extension = strtolower(pathinfo($publicFile, PATHINFO_EXTENSION));
    $types = [
        'css' => 'text/css',
        'js' => 'application/javascript',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'svg' => 'image/svg+xml',
        'ico' => 'image/x-icon',
    ];
    if (isset($types[$extension])) {
        header('Content-Type: ' . $types[$extension]);
    }
    return false;
}

require __DIR__ . '/public/index.php';
