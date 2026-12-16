<?php
require_once __DIR__ . '/../app/Controllers/HomeController.php';
require_once __DIR__ . '/../app/Controllers/TourController.php';
require_once __DIR__ . '/../app/Controllers/AuthController.php';
require_once __DIR__ . '/../app/Controllers/GoogleAuthController.php';
require_once __DIR__ . '/../app/Controllers/ContentController.php';
require_once __DIR__ . '/../app/Helpers/helpers.php';
require_once __DIR__ . '/../app/Middleware/AuthMiddleware.php';
require_once __DIR__ . '/../app/Controllers/ErrorController.php';
require_once __DIR__ . '/../app/Controllers/AccountController.php';
require_once __DIR__ . '/../app/Controllers/BookingController.php';
require_once __DIR__ . '/../app/Controllers/ClientController.php';
require_once __DIR__ . '/../app/Controllers/PaymentController.php';
require_once __DIR__ . '/../app/Controllers/SupportController.php';
require_once __DIR__ . '/../app/Controllers/ReviewController.php';
require_once __DIR__ . '/../app/Controllers/ChatController.php';
require_once __DIR__ . '/../app/Controllers/AdminController.php';
require_once __DIR__ . '/../app/Middleware/RoleMiddleware.php';

// Load local environment variables before OTP/mail code is used.
$envFile = __DIR__ . '/../.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value);
        if ($value !== '' && (($value[0] ?? '') === '"' || ($value[0] ?? '') === "'")) {
            $value = trim($value, "\"'");
        }
        if ($name !== '') putenv($name . '=' . $value);
    }
}
define('BASE_URL', rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/'));
date_default_timezone_set('Asia/Bangkok');
define('ASSET_URL', preg_replace('#/FlyHigh/public$#', '', BASE_URL) . '/assets');
ini_set('display_errors', '0');
set_exception_handler(static function (Throwable $exception): void {
    error_log('FlyHigh: ' . get_class($exception) . ' at ' . basename($exception->getFile()) . ':' . $exception->getLine());
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'FlyHigh chưa thể tải trang. Vui lòng thử lại sau.';
});
ini_set('session.use_strict_mode', '1');
session_name('flyhigh_session');
session_set_cookie_params([
    'path' => BASE_URL . '/',
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Lax',
]);
session_start();
define('COMPANY_SETTINGS', GuestContent::settings());

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/';
if (BASE_URL !== '' && strpos($path, BASE_URL . '/') === 0) {
    $path = substr($path, strlen(BASE_URL));
}
$path = rtrim($path, '/') ?: '/';
if ($path === '/index.php') $path = '/';
$method = $_SERVER['REQUEST_METHOD'];
$routes = require __DIR__ . '/../routes/web.php';
$route = $routes[($method === 'HEAD' ? 'GET' : $method) . ' ' . $path] ?? null;
if ($route) {
    [$controller, $action] = $route;
    (new $controller())->$action();
}
elseif (isset($routes['GET ' . $path]) && !in_array($method, ['GET', 'HEAD'], true)) {
    http_response_code(405);
    header(isset($routes['POST ' . $path]) ? 'Allow: GET, HEAD, POST' : 'Allow: GET, HEAD');
    echo 'Phương thức không được hỗ trợ.';
}
elseif (in_array($method, ['GET', 'HEAD'], true) && preg_match('#^/tours/(\d+)$#D', $path, $m)) {
    (new TourController())->show((int) $m[1]);
}
elseif (in_array($method, ['GET', 'HEAD'], true) && preg_match('#^/articles/(\d+)$#D', $path, $m)) {
    (new ContentController())->articles((int) $m[1]);
}
elseif (preg_match('#^/bookings/(\d+)/cancel$#D', $path, $m) && $method === 'POST') {
    (new BookingController())->cancel($m[1]);
}
elseif (preg_match('#^/bookings/(\d+)$#D', $path, $m) && in_array($method, ['GET', 'HEAD'], true)) {
    (new BookingController())->show($m[1]);
}
elseif (preg_match('#^/bookings/(\d+)/success$#D', $path, $m) && in_array($method, ['GET', 'HEAD'], true)) {
    (new BookingController())->success($m[1]);
}
elseif (preg_match('#^/admin/bookings/(\d+)$#D', $path, $m) && in_array($method, ['GET', 'HEAD'], true)) {
    (new AdminController())->bookingDetail($m[1]);
}
elseif ($path === '/bookings' && in_array($method, ['GET', 'HEAD'], true)) {
    (new BookingController())->index();
}
elseif (preg_match('#^/departures/(\d+)/book$#D', $path, $m) && $method === 'GET') {
    (new BookingController())->form($m[1]);
}
elseif (preg_match('#^/departures/(\d+)/book$#D', $path, $m) && $method === 'POST') {
    (new BookingController())->store($m[1]);
}
elseif (preg_match('#^/bookings/(\d+)/payment$#D', $path, $m) && $method === 'GET') {
    (new PaymentController())->show($m[1]);
}
elseif (preg_match('#^/bookings/(\d+)/payment$#D', $path, $m) && $method === 'POST') {
    (new PaymentController())->submit($m[1]);
}
elseif (preg_match('#^/bookings/(\d+)/review$#D', $path, $m) && $method === 'POST') {
    (new ReviewController())->submit($m[1]);
}
else {
    http_response_code(404);
    $pageTitle = 'Không tìm thấy trang';
    require __DIR__ . '/../app/Views/layouts/header.php';
    ?>
    <section class="section container prose">
        <h1>Không tìm thấy trang</h1>
        <p>Kiểm tra lại địa chỉ hoặc quay về trang chủ FlyHigh.</p>
        <a class="btn primary return-home" href="<?= $url() ?>">Về trang chủ</a>
    </section>
    <?php
    require __DIR__ . '/../app/Views/layouts/footer.php';
}
