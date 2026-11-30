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
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    return base_url(str_ends_with($script, '/public/index.php') ? 'assets/' . ltrim($path, '/') : 'public/assets/' . ltrim($path, '/'));
}
