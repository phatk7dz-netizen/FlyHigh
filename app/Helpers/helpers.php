<?php
declare(strict_types=1);

require_once __DIR__ . '/form_validation.php';

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $path): never
{
    header('Location: ' . base_url($path));
    exit;
}

function old(string $key, string $default = ''): string
{
    return e($_POST[$key] ?? $default);
}

function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['_flash'][$key] = $message;
        return null;
    }
    // Thông báo chỉ xuất hiện một lần sau khi chuyển trang.
    $value = $_SESSION['_flash'][$key] ?? null;
    unset($_SESSION['_flash'][$key]);
    return $value;
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        regenerate_csrf_token();
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_is_valid(): bool
{
    return isset($_SESSION['_csrf']) && is_string($_POST['_csrf'] ?? null)
        && hash_equals($_SESSION['_csrf'], $_POST['_csrf']);
}

function verify_csrf(): void
{
    if (!csrf_is_valid()) {
        http_response_code(403);
        require __DIR__ . '/../Views/errors/403.php';
        exit;
    }
    verify_scalar_form();
}
function regenerate_csrf_token(): void
{
    $_SESSION['_csrf'] = bin2hex(random_bytes(32));
}
function role_home_path(string $role): string
{
    $paths = [
        'admin' => '/admin/dashboard',
        'staff' => '/staff/dashboard',
        'employee' => '/staff/dashboard',
    ];
    return $paths[strtolower(trim($role))] ?? '/client/dashboard';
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
    // Controller đặt tên các biến truyền cho file giao diện.
    extract($data, EXTR_SKIP);
    require __DIR__ . '/../Views/' . $name . '.php';
}

function input_text(array $input, string $key, bool $trim = true): string
{
    $value = $input[$key] ?? '';
    return is_string($value) ? ($trim ? trim($value) : $value) : '';
}

function search_text(int $limit = 200): string
{
    $query = input_text($_GET, 'q');
    return function_exists('mb_substr') ? mb_substr($query, 0, $limit, 'UTF-8') : substr($query, 0, $limit);
}

function text_fits(string $value, int $limit): bool
{
    return !str_contains($value, "\0") && preg_match('/\A.{0,' . $limit . '}\z/us', $value) === 1;
}

function new_password_error(string $password): ?string
{
    if ($password === '') return 'Vui lòng nhập mật khẩu.';
    if (!text_fits($password, 64) || !preg_match('/\A.{8,}\z/us', $password)) return 'Mật khẩu phải dài từ 8 đến 64 ký tự.';
    if (!preg_match('/\p{Lu}/u', $password)) return 'Mật khẩu cần ít nhất một chữ hoa.';
    if (!preg_match('/\p{Ll}/u', $password)) return 'Mật khẩu cần ít nhất một chữ thường.';
    if (!preg_match('/[0-9]/', $password)) return 'Mật khẩu cần ít nhất một chữ số.';
    if (!preg_match('/[\p{P}\p{S}]/u', $password)) return 'Mật khẩu cần ít nhất một ký tự đặc biệt.';
    return null;
}

function valid_http_url(string $value): bool
{
    return filter_var($value, FILTER_VALIDATE_URL) !== false
        && in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true);
}

function valid_email(string $email): bool
{
    return strlen($email) <= 190
        && preg_match('/\s/u', $email) === 0
        && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function valid_local_datetime(string $value): bool
{
    if (!preg_match('/\A(\d{4}-\d{2}-\d{2})T([01]\d|2[0-3]):[0-5]\d\z/', $value, $parts)) {
        return false;
    }
    return valid_iso_date($parts[1]);
}

function valid_phone(string $phone): bool
{
    return preg_match('/\A0[35789][0-9]{8}\z/', $phone) === 1;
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
    if (preg_match('~^/assets/images/tours/([a-z0-9-]+\.jpg)$~D', $source, $matches)) {
        return asset_url('images/tours/' . $matches[1]);
    }
    $name = strtolower(basename(str_replace('\\', '/', $source)));
    if (in_array($name, ['halong.jpg', 'hoian.jpg', 'kyoto.jpg', 'sapa.jpg'], true)) {
        return asset_url('images/client/' . $name);
    }
    return filter_var($source, FILTER_VALIDATE_URL) && parse_url($source, PHP_URL_SCHEME) === 'https' ? $source : null;
}

function client_destination_photo(string $destination): ?string
{
    $photos = [
        'Hạ Long' => 'halong.jpg',
        'Ha Long' => 'halong.jpg',
        'Hội An' => 'hoian.jpg',
        'Hoi An' => 'hoian.jpg',
        'Sa Pa' => 'sapa.jpg',
        'Kyoto' => 'kyoto.jpg',
    ];
    $photo = $photos[$destination] ?? null;
    return $photo === null ? null : asset_url('images/client/' . $photo);
}

function tour_image_credit(?string $url): ?array
{
    if ($url === null || !str_starts_with($url, asset_url('images/tours/'))) {
        return null;
    }

    static $credits = null;
    if ($credits === null) {
        $path = __DIR__ . '/../../public/assets/images/tours/credits.json';
        $credits = is_file($path) ? (json_decode(file_get_contents($path), true) ?? []) : [];
    }

    $filename = basename($url);
    return $url === asset_url('images/tours/' . $filename) ? ($credits[$filename] ?? null) : null;
}

function status_label(?string $status): string
{
    $labels = [
        'pending' => 'Chờ xử lý', 'pending_confirmation' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận',
        'pending_admin' => 'Chờ quản trị viên duyệt',
        'unpaid' => 'Chưa thanh toán', 'paid' => 'Đã thanh toán',
        'partial' => 'Đã thanh toán một phần', 'partially_paid' => 'Đã thanh toán một phần',
        'cancelled' => 'Đã hủy', 'canceled' => 'Đã hủy', 'completed' => 'Hoàn tất',
        'expired' => 'Hết hạn', 'approved' => 'Đã duyệt', 'rejected' => 'Đã từ chối',
        'refunded' => 'Đã hoàn tiền', 'non_refundable' => 'Không được hoàn tiền',
        'active' => 'Hoạt động', 'inactive' => 'Ngừng hoạt động', 'locked' => 'Đã khóa',
        'draft' => 'Bản nháp', 'published' => 'Đã xuất bản', 'hidden' => 'Đã ẩn', 'visible' => 'Đang hiển thị',
        'open' => 'Đang mở', 'available' => 'Đang mở', 'full' => 'Đã đủ chỗ', 'verified' => 'Đã xác minh',
        'failed' => 'Thất bại', 'success' => 'Thành công', 'processing' => 'Đang xử lý',
        'requested' => 'Đã gửi yêu cầu', 'resolved' => 'Đã xử lý', 'handled' => 'Đã xử lý', 'dismissed' => 'Đã đóng',
    ];
    return $labels[$status] ?? $status ?? 'Chưa cập nhật';
}

function payment_method_label(?string $method): string
{
    $labels = [
        'cash' => 'Tiền mặt tại văn phòng', 'office' => 'Tiền mặt tại văn phòng',
        'sepay' => 'Chuyển khoản qua mã QR', 'qr' => 'Chuyển khoản qua mã QR',
        'mock' => 'QR thử nghiệm (không phát sinh tiền thật)',
        'bank_transfer' => 'Chuyển khoản ngân hàng', 'transfer' => 'Chuyển khoản ngân hàng',
        'card' => 'Thẻ thanh toán',
    ];
    return $labels[$method] ?? 'Chưa xác định';
}

function payment_type_label(?string $type): string
{
    $labels = [
        'deposit' => 'Đặt cọc',
        'balance' => 'Thanh toán số dư',
        'full' => 'Thanh toán toàn bộ',
    ];
    return $labels[$type] ?? 'Khoản thanh toán';
}

function role_label(?string $role): string
{
    $labels = [
        'admin' => 'Quản trị viên',
        'staff' => 'Nhân viên', 'employee' => 'Nhân viên',
        'customer' => 'Khách hàng',
    ];
    return $labels[$role] ?? 'Chưa xác định';
}
