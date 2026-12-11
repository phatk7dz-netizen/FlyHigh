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
        default => '/client/dashboard',
    };
}
function destroy_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'],
        ]);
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

function valid_iso_date(string $date): bool
{
    if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $date, $parts)) return false;
    return (int) $parts[1] >= 1000 && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
}

function client_image_url(?string $source): ?string
{
    if (!$source) return null;
    if (preg_match('~^/uploads/tours/[a-f0-9]{32}\.(?:jpg|png|webp|gif)$~D', $source)) {
        return public_url($source);
    }
    $name = strtolower(basename(str_replace('\\', '/', $source)));
    if (in_array($name, ['halong.jpg', 'hoian.jpg', 'kyoto.jpg', 'sapa.jpg'], true)) {
        return asset_url('images/client/' . $name);
    }
    return filter_var($source, FILTER_VALIDATE_URL) && parse_url($source, PHP_URL_SCHEME) === 'https' ? $source : null;
}

function client_destination_photo(string $destination): ?string
{
    $photo = match ($destination) {
        'Hạ Long', 'Ha Long' => 'halong.jpg',
        'Hội An', 'Hoi An' => 'hoian.jpg',
        'Sa Pa' => 'sapa.jpg',
        'Kyoto' => 'kyoto.jpg',
        default => null,
    };
    return $photo === null ? null : asset_url('images/client/' . $photo);
}

function status_label(?string $status): string
{
    return match ($status) {
        'pending' => 'Chờ xử lý', 'pending_confirmation' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận',
        'pending_admin' => 'Chờ quản trị viên duyệt',
        'unpaid' => 'Chưa thanh toán', 'paid' => 'Đã thanh toán',
        'partial', 'partially_paid' => 'Đã thanh toán một phần',
        'cancelled', 'canceled' => 'Đã hủy', 'completed' => 'Hoàn tất',
        'expired' => 'Hết hạn', 'approved' => 'Đã duyệt', 'rejected' => 'Đã từ chối',
        'refunded' => 'Đã hoàn tiền', 'non_refundable' => 'Không được hoàn tiền',
        'active' => 'Hoạt động', 'inactive' => 'Ngừng hoạt động', 'locked' => 'Đã khóa',
        'draft' => 'Bản nháp', 'published' => 'Đã xuất bản', 'hidden' => 'Đã ẩn', 'visible' => 'Đang hiển thị',
        'open', 'available' => 'Đang mở', 'full' => 'Đã đủ chỗ', 'verified' => 'Đã xác minh',
        'failed' => 'Thất bại', 'success' => 'Thành công', 'processing' => 'Đang xử lý',
        'requested' => 'Đã gửi yêu cầu', 'resolved', 'handled' => 'Đã xử lý', 'dismissed' => 'Đã đóng',
        default => $status ?? 'Chưa cập nhật',
    };
}

function payment_method_label(?string $method): string
{
    return match ($method) {
        'cash', 'office' => 'Tiền mặt tại văn phòng',
        'sepay', 'qr' => 'Chuyển khoản qua mã QR',
        'mock' => 'QR thử nghiệm (không phát sinh tiền thật)',
        'bank_transfer', 'transfer' => 'Chuyển khoản ngân hàng',
        'card' => 'Thẻ thanh toán',
        default => 'Chưa xác định',
    };
}

function payment_type_label(?string $type): string
{
    return match ($type) {
        'deposit' => 'Đặt cọc',
        'balance' => 'Thanh toán số dư',
        'full' => 'Thanh toán toàn bộ',
        default => 'Khoản thanh toán',
    };
}

function role_label(?string $role): string
{
    return match ($role) {
        'admin' => 'Quản trị viên',
        'staff', 'employee' => 'Nhân viên',
        'customer' => 'Khách hàng',
        default => 'Chưa xác định',
    };
}
