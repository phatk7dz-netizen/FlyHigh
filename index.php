<?php
declare(strict_types=1);

if (is_file(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
    if (class_exists(\Dotenv\Dotenv::class)) {
        \Dotenv\Dotenv::createUnsafeImmutable(__DIR__)->safeLoad();
    }
}
require_once __DIR__ . '/config/app.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$basePath = app_base_path();
if ($basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath . '/'))) {
    $path = substr($path, strlen($basePath)) ?: '/';
}
$path = rtrim($path, '/') ?: '/';
$section = explode('/', ltrim($path, '/'), 2)[0];
define('FLYHIGH_PORTAL', in_array($section, ['admin', 'staff'], true) ? $section : 'customer');

[$sessionName, $sessionPath] = match (FLYHIGH_PORTAL) {
    'admin' => ['FlyHighAdmin', $basePath . '/admin'],
    'staff' => ['FlyHighStaff', $basePath . '/staff'],
    default => ['FlyHighCustomer', $basePath . '/'],
};
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (int) ($_SERVER['SERVER_PORT'] ?? 80) === 443;
session_name($sessionName);
session_set_cookie_params([
    'lifetime' => 0,
    'path' => $sessionPath,
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start(['use_strict_mode' => 1]);
if (isset($_SESSION['_portal']) && $_SESSION['_portal'] !== FLYHIGH_PORTAL) {
    session_abort();
    session_id('');
    unset($_COOKIE[$sessionName]);
    session_start(['use_strict_mode' => 1]);
}
$_SESSION['_portal'] = FLYHIGH_PORTAL;

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/app/Helpers/helpers.php';
foreach (glob(__DIR__ . '/app/Middleware/*.php') ?: [] as $file) require_once $file;
require_once __DIR__ . '/app/Controllers/ModuleController.php';
foreach (glob(__DIR__ . '/app/Controllers/*.php') as $file) {
    require_once $file;
}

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
