<?php
declare(strict_types=1);

if (PHP_SAPI === 'cli-server') {
    $requestedPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    $assetRoot = realpath(__DIR__ . '/public/assets');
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

ini_set('display_errors', '0');

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (int) ($_SERVER['SERVER_PORT'] ?? 80) === 443;
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();
if (is_file(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
    if (class_exists(\Dotenv\Dotenv::class)) {
        \Dotenv\Dotenv::createUnsafeImmutable(__DIR__)->safeLoad();
    }
}
require_once __DIR__ . '/config/app.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/app/Helpers/helpers.php';
foreach (glob(__DIR__ . '/app/Middleware/*.php') ?: [] as $file) require_once $file;
require_once __DIR__ . '/app/Controllers/ModuleController.php';
foreach (glob(__DIR__ . '/app/Controllers/*.php') as $file) {
    require_once $file;
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$basePath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
if ($basePath !== '/' && $basePath !== '.' && str_starts_with($path, $basePath)) $path = substr($path, strlen($basePath)) ?: '/';
$path = rtrim($path, '/') ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    foreach (require __DIR__ . '/routes/web.php' as [$verb, $pattern, $handler]) {
        $regex = '#^' . preg_replace('#\{[^/]+\}#', '([^/]+)', $pattern) . '/?$#';
        if ($verb !== $method || !preg_match($regex, $path, $matches)) continue;
        [$class, $action] = explode('@', $handler, 2);
        array_shift($matches);
        (new $class)->{$action}(...array_map('urldecode', $matches));
        exit;
    }

    (new ErrorController())->notFound();
} catch (Throwable $e) {
    error_log(sprintf('Unhandled application exception [%s].', get_class($e)));
    (new ErrorController())->serverError();
}
