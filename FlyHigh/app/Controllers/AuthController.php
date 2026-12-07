<?php
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/../../config/OtpMailer.php';

class AuthController
{
    public function login(): void
    {
        $error = '';
        $email = self::field($_POST, 'email');
        $next = self::field($_POST, 'next') ?: self::field($_GET, 'next');
        $next = preg_match('~^/tours/[1-9][0-9]*$~D', $next) ? $next : '/';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!self::validToken()) {
                http_response_code(403);
                $error = 'Phiên biểu mẫu đã hết hạn. Vui lòng thử lại.';
            } elseif (!self::allowLoginAttempt()) {
                http_response_code(429);
                $error = 'Bạn đã thử quá nhiều lần. Vui lòng thử lại sau 15 phút.';
            } else {
                $password = self::field($_POST, 'password', false);
                $user = filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($email) <= 190 && strlen($password) <= 4096
                    ? User::findByEmail($email) : null;
                $valid = password_verify($password, $user['password'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
                if ($valid && $user && $user['status'] === 'active' && $user['email_verified_at'] && in_array($user['role'], ['customer', 'admin', 'staff'], true)) {
                    session_regenerate_id(true);
                    unset($_SESSION['pending_email'], $_SESSION['pending_id'], $_SESSION['csrf']);
                    $_SESSION['user'] = ['id' => (int) $user['id'], 'name' => $user['full_name'], 'role' => $user['role']];
                    $destination = match ($user['role']) {
                        'admin' => '/admin/dashboard',
                        'staff' => '/admin/dashboard',
                        default => $next,
                    };
                    self::redirect($destination);
                }
                if ($valid && $user && $user['status'] === 'pending' && !$user['email_verified_at'] && $user['role'] === 'customer') {
                    session_regenerate_id(true);
                    unset($_SESSION['user'], $_SESSION['csrf']);
                    $_SESSION['pending_id'] = (int) $user['id'];
                    $_SESSION['pending_email'] = $user['email'];
                    $_SESSION['otp_notice'] = 'Hãy xác thực email trước khi đăng nhập.';
                    self::redirect('/verify-email');
                }
                $error = 'Email, mật khẩu hoặc trạng thái tài khoản không hợp lệ.';
            }
        }
        $notice = $_SESSION['auth_notice'] ?? '';
        unset($_SESSION['auth_notice']);
        require __DIR__ . '/../Views/auth/login.php';
    }

    public function logout(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && !self::validToken()) {
            http_response_code(403);
            exit('Phiên đăng xuất không hợp lệ.');
        }
        $_SESSION = [];
        session_destroy();
        self::redirect('/');
    }

    public function register(): void
    {
        $name = self::field($_POST, 'name');
        $email = self::field($_POST, 'email');
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $password = self::field($_POST, 'password', false);
            $passwordConfirmation = self::field($_POST, 'password_confirmation', false);
            if (!self::validToken()) {
                http_response_code(403);
                $error = 'Phiên biểu mẫu đã hết hạn. Vui lòng thử lại.';
            } elseif ($name === '' || mb_strlen($name) > 150 || strlen($email) > 190
                || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($password) < 8
                || strlen($password) > 72 || strpos($password, "\0") !== false) {
                $error = 'Nhập họ tên, email hợp lệ và mật khẩu ít nhất 8 ký tự, tối đa 72 byte.';
            } elseif (!hash_equals($password, $passwordConfirmation)) {
                $error = 'Mật khẩu xác nhận không khớp.';
            } else {
                try {
                    session_regenerate_id(true);
                    unset($_SESSION['user'], $_SESSION['csrf']);
                    $_SESSION['pending_name'] = $name;
                    $_SESSION['pending_email'] = $email;
                    $_SESSION['pending_password'] = password_hash($password, PASSWORD_DEFAULT);
                    $_SESSION['otp_attempts'] = 0;
                    $_SESSION['otp_notice'] = self::sendPendingOtp($email);
                    self::redirect('/verify-email');
                } catch (PDOException $exception) {
                    if (($exception->errorInfo[1] ?? null) !== 1062) {
                        throw $exception;
                    }
                    $error = 'Email này đã được đăng ký.';
                }
            }
        }
        require __DIR__ . '/../Views/auth/register.php';
    }

    public function verifyEmail(): void
    {
        $name = $_SESSION['pending_name'] ?? null;
        $email = $_SESSION['pending_email'] ?? null;
        if (!$name || !$email || empty($_SESSION['pending_password'])) {
            self::redirect('/register');
        }
        $notice = $_SESSION['otp_notice'] ?? '';
        unset($_SESSION['otp_notice']);
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!self::validToken()) {
                http_response_code(403);
                $error = 'Phiên biểu mẫu đã hết hạn. Vui lòng thử lại.';
            } elseif (self::field($_POST, 'action') === 'resend') {
                $lastSent = (int) ($_SESSION['otp_last_sent_at'] ?? 0);
                if ($lastSent > time() - 60) {
                    $notice = 'Vui lòng chờ ít nhất 60 giây trước khi gửi lại mã.';
                } else {
                    $notice = self::sendPendingOtp($email);
                }
            } else {
                $code = self::field($_POST, 'code');
                $_SESSION['otp_attempts'] = (int) ($_SESSION['otp_attempts'] ?? 0) + 1;
                if ($_SESSION['otp_attempts'] > 5) {
                    $error = 'Bạn đã nhập sai quá 5 lần. Vui lòng bấm gửi lại mã để nhận mã mới.';
                    $otpAttempts = 5;
                    require __DIR__ . '/../Views/auth/verify.php';
                    return;
                }
                try {
                    $digest = preg_match('/^[0-9]{6}$/D', $code) ? OtpMailer::digest(0, $code) : null;
                } catch (RuntimeException $exception) {
                    $digest = null;
                }
                if ($digest && hash_equals((string) ($_SESSION['pending_otp'] ?? ''), $digest)
                    && (int) ($_SESSION['pending_otp_expires'] ?? 0) >= time()) {
                    try {
                        User::registerVerified($name, $email, (string) $_SESSION['pending_password']);
                    } catch (PDOException $exception) {
                        if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
                            $error = 'Email này đã được đăng ký.';
                            require __DIR__ . '/../Views/auth/verify.php';
                            return;
                        }
                        throw $exception;
                    }
                    session_regenerate_id(true);
                    unset($_SESSION['pending_name'], $_SESSION['pending_email'], $_SESSION['pending_password'], $_SESSION['pending_otp'], $_SESSION['pending_otp_expires'], $_SESSION['otp_attempts'], $_SESSION['csrf']);
                    $_SESSION['auth_notice'] = 'Email đã được xác thực. Bạn có thể đăng nhập.';
                    $_SESSION['user'] = ['id' => 0, 'name' => $name, 'role' => 'customer'];
                    $createdUser = User::findByEmail($email);
                    if ($createdUser) {
                        $_SESSION['user']['id'] = (int) $createdUser['id'];
                    }
                    self::redirect('/client/dashboard');
                }
                $error = 'Mã không đúng, đã hết hạn hoặc đã vượt quá số lần thử. Bạn có thể yêu cầu mã mới.';
            }
        }
        $otpAttempts = min(5, (int) ($_SESSION['otp_attempts'] ?? 0));
        require __DIR__ . '/../Views/auth/verify.php';
    }

    public static function token(): string
    {
        return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    }

    private static function validToken(): bool
    {
        return isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], self::field($_POST, 'csrf'));
    }

    private static function field(array $source, string $key, bool $trim = true): string
    {
        $value = $source[$key] ?? '';
        return is_string($value) ? ($trim ? trim($value) : $value) : '';
    }

    private static function redirect(string $path): void
    {
        header('Location: ' . BASE_URL . $path, true, 303);
        exit;
    }

    private static function sendOtp(int $id, string $email): string
    {
        $failure = 'Chưa gửi được email xác thực. Vui lòng thử gửi lại sau.';
        $code = sprintf('%06d', random_int(0, 999999));
        try {
            $digest = OtpMailer::digest($id, $code);
        } catch (RuntimeException $exception) {
            return $failure;
        }
        if (!User::issueOtp($id, $digest)) {
            return 'Vui lòng đợi ít nhất 60 giây trước khi yêu cầu mã mới.';
        }
        return OtpMailer::send($email, $code) ? 'Đã gửi mã xác thực. Mã có hiệu lực trong 5 phút.' : $failure;
    }

    private static function sendPendingOtp(string $email): string
    {
        $code = sprintf('%06d', random_int(0, 999999));
        try {
            $digest = OtpMailer::digest(0, $code);
        } catch (RuntimeException $exception) {
            return 'OTP chưa được cấu hình. Vui lòng kiểm tra FLYHIGH_OTP_KEY.';
        }
        $_SESSION['pending_otp'] = $digest;
        $_SESSION['pending_otp_expires'] = time() + 300;
        $_SESSION['otp_last_sent_at'] = time();
        $_SESSION['otp_attempts'] = 0;
        if (OtpMailer::send($email, $code)) {
            return 'Đã gửi mã xác thực mới. Mã có hiệu lực trong 5 phút.';
        }
        // Local fallback: keeps the registration flow testable until Gmail SMTP is configured.
        $_SESSION['otp_debug_code'] = $code;
        return 'Không gửi được email. Mã OTP tạm thời trên máy local của bạn là: ' . $code;
    }

    private static function allowLoginAttempt(): bool
    {
        $key = hash('sha256', __DIR__ . '|' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
        $file = fopen(sys_get_temp_dir() . '/flyhigh-login-' . $key, 'c+');
        if (!$file || !flock($file, LOCK_EX)) {
            if ($file) {
                fclose($file);
            }
            return false;
        }
        try {
            $attempts = json_decode(stream_get_contents($file), true) ?: [];
            $now = time();
            $attempts = array_values(array_filter($attempts, static fn ($value) => $value > $now - 900));
            if (count($attempts) >= 10) {
                return false;
            }
            $attempts[] = $now;
            rewind($file);
            ftruncate($file, 0);
            fwrite($file, json_encode($attempts));
            return true;
        } finally {
            fclose($file);
        }
    }
}
