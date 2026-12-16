<?php
declare(strict_types=1);

const TOUR_IMAGE_LIMIT = 5;

// Load local configuration without requiring a third-party dotenv package.
$envFile = dirname(__DIR__) . '/.env';
if (is_file($envFile) && is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        $currentValue = $key !== '' ? getenv($key) : false;
        if ($key !== '' && ($currentValue === false || trim($currentValue) === '')) {
            if (strlen($value) >= 2 && (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'")))) {
                $value = substr($value, 1, -1);
            }
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
        }
    }
}

function app_base_path(): string
{
    $scriptDirectory = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    return $scriptDirectory === '/' || $scriptDirectory === '.' ? '' : rtrim($scriptDirectory, '/');
}

function base_url(string $path = ''): string
{
    return app_base_path() . '/' . ltrim($path, '/');
}

function public_url(string $path): string
{
    $public = realpath(__DIR__ . '/../public');
    $documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $prefix = $public === $documentRoot || str_ends_with($script, '/public/index.php') ? '' : 'public/';
    return base_url($prefix . ltrim($path, '/'));
}

function asset_url(string $path): string
{
    return public_url('assets/' . ltrim($path, '/'));
}
