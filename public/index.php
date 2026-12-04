<?php
if (PHP_SAPI === 'cli-server') {
    $requestedPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $assetRoot = realpath(__DIR__ . '/assets');
    $requestedFile = realpath(__DIR__ . $requestedPath);

    if (
        $assetRoot !== false
        && $requestedFile !== false
        && is_file($requestedFile)
        && str_starts_with($requestedFile, $assetRoot . DIRECTORY_SEPARATOR)
    ) {
        return false;
    }
}

require dirname(__DIR__) . '/index.php';
