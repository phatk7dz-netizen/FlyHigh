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
    $valid = isset($_SESSION['_csrf']) && is_string($_POST['_csrf'] ?? null) && hash_equals($_SESSION['_csrf'], $_POST['_csrf']);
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

function input_text(array $input, string $key, bool $trim = true): string
{
    $value = $input[$key] ?? '';
    return is_string($value) ? ($trim ? trim($value) : $value) : '';
}

function text_fits(string $value, int $limit): bool
{
    return preg_match('/\A.{0,' . $limit . '}\z/us', $value) === 1;
}

function valid_phone(string $phone): bool
{
    $digits = preg_replace('/[^0-9]/', '', $phone);
    return strlen($phone) <= 30 && strlen($digits) >= 8 && strlen($digits) <= 15
        && preg_match('/^\+?[0-9 ().-]+$/D', $phone) === 1;
}

function money(string|int|float $amount): string
{
    $number = (float)$amount;
    return number_format($number, floor($number) === $number ? 0 : 2, ',', '.') . ' ₫';
}

function format_date(string $date): string
{
    return implode('/', array_reverse(explode('-', $date)));
}

function status_label(?string $status): string
{
    return match ($status) {
        'pending' => 'Chờ xử lý', 'confirmed' => 'Đã xác nhận',
        'unpaid' => 'Chưa thanh toán', 'paid' => 'Đã thanh toán',
        'partial', 'partially_paid' => 'Đã thanh toán một phần',
        'cancelled', 'canceled' => 'Đã hủy', 'completed' => 'Hoàn tất',
        'expired' => 'Hết hạn', 'approved' => 'Đã duyệt', 'rejected' => 'Đã từ chối',
        'refunded' => 'Đã hoàn tiền', default => $status ?? 'Chưa cập nhật',
    };
}
