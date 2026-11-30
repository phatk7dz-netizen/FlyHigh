<?php
declare(strict_types=1);

session_start();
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

foreach (require __DIR__ . '/routes/web.php' as [$verb, $pattern, $handler]) {
    $regex = '#^' . preg_replace('#\{[^/]+\}#', '([^/]+)', $pattern) . '/?$#';
    if ($verb !== $method || !preg_match($regex, $path, $matches)) continue;
    [$class, $action] = explode('@', $handler, 2);
    array_shift($matches);
    (new $class)->{$action}(...array_map('urldecode', $matches));
    exit;
}

(new ErrorController())->notFound();
