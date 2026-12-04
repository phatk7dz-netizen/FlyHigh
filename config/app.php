<?php
declare(strict_types=1);

// Tự nhận diện thư mục gốc khi chạy bằng Laragon hoặc PHP built-in server.
function base_url(string $path = ''): string
{
    $scriptDirectory = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $base = $scriptDirectory === '/' || $scriptDirectory === '.' ? '' : rtrim($scriptDirectory, '/');
    return $base . '/' . ltrim($path, '/');
}

function asset_url(string $path): string
{
    $documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    $publicRoot = realpath(dirname(__DIR__) . '/public');

    if ($documentRoot !== false && $publicRoot !== false && strcasecmp($documentRoot, $publicRoot) === 0) {
        return base_url('assets/' . ltrim($path, '/'));
    }

    return base_url('public/assets/' . ltrim($path, '/'));
}
