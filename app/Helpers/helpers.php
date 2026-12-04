<?php
declare(strict_types=1);

function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function redirect(string $path): never { header('Location: ' . base_url($path)); exit; }
function old(string $key, string $default = ''): string { return e($_POST[$key] ?? $default); }
function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) { $_SESSION['_flash'][$key] = $message; return null; }
    $value = $_SESSION['_flash'][$key] ?? null; unset($_SESSION['_flash'][$key]); return $value;
}
function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) { $_SESSION['_csrf'] = bin2hex(random_bytes(32)); }
    return $_SESSION['_csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">'; }
function verify_csrf(): void
{
    $valid = isset($_SESSION['_csrf'], $_POST['_csrf']) && hash_equals($_SESSION['_csrf'], (string)$_POST['_csrf']);
    if (!$valid) { http_response_code(403); require __DIR__ . '/../Views/errors/403.php'; exit; }
}
function regenerate_csrf_token(): void
{
    $_SESSION['_csrf'] = bin2hex(random_bytes(32));
}
function role_home_path(string $role): string
{
    return match (strtolower(trim($role))) {
        'admin' => '/admin/dashboard',
        'staff', 'employee' => '/staff/dashboard',
        default => '/tours',
    };
}
function destroy_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
    }
    session_destroy();
}
function view(string $name, array $data = []): void
{
    extract($data, EXTR_SKIP);
    require __DIR__ . '/../Views/' . $name . '.php';
}
