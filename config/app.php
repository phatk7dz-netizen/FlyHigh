<?php
declare(strict_types=1);

function base_url(string $path = ''): string
{
    $scriptDirectory = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $base = $scriptDirectory === '/' || $scriptDirectory === '.' ? '' : rtrim($scriptDirectory, '/');
    return $base . '/' . ltrim($path, '/');
}

function asset_url(string $path): string
{
    $public = realpath(__DIR__ . '/../public');
    $documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $assetRoot = $public === $documentRoot || str_ends_with($script, '/public/index.php') ? 'assets/' : 'public/assets/';
    return base_url($assetRoot . ltrim($path, '/'));
}
