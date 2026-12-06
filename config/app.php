<?php
declare(strict_types=1);

// Load local configuration without requiring a third-party dotenv package.
$envFile = dirname(__DIR__) . '/.env';
if (is_file($envFile) && is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if ($key !== '' && getenv($key) === false) {
            if (strlen($value) >= 2 && (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'")))) {
                $value = substr($value, 1, -1);
            }
            putenv($key . '=' . $value);
            $_ENV[$key] = $value;
        }
    }
}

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
