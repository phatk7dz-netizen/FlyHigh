<?php
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/../Models/RegistrationOtp.php';
require_once __DIR__ . '/../Models/PasswordResetOtp.php';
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
                    unset($_SESSION['pending_email'], $_SESSION['pending_id'], $_SESSION['csrf'], $_SESSION['_csrf']);
                    $_SESSION['user'] = ['id' => (int) $user['id'], 'name' => $user['full_name'], 'role' => $user['role']];
                    $_SESSION['auth_time'] = time();
                    $_SESSION['recent_reauth_at'] = time();
                    $destination = match ($user['role']) {
                        'admin' => '/admin/dashboard',
                        'staff' => '/admin/dashboard',
                        default => $next,
                    };
                    self::redirect($destination);
                }
                if ($valid && $user && $user['status'] === 'pending' && !$user['email_verified_at'] && $user['role'] === 'customer') {
                    session_regenerate_id(true);
                    unset($_SESSION['user'], $_SESSION['csrf'], $_SESSION['pending_registration_id']);
                    $_SESSION['pending_id'] = (int) $user['id'];
                    $_SESSION['pending_email'] = $user['email'];
                    $delivery = self::sendOtp((int) $user['id'], (string) $user['email']);
                    $_SESSION['otp_notice'] = $delivery['message'];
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
        $email = strtolower(self::field($_POST, 'email'));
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
            } elseif (!self::allowOtpRequest('registration|' . $email)) {
                http_response_code(429);
                $error = 'Bạn đã yêu cầu gửi mã quá nhiều lần. Vui lòng thử lại sau.';
            } elseif (User::findByEmail($email) !== null) {
                $error = 'Email này đã được đăng ký.';
            } elseif (!OtpMailer::isConfigured()) {
                $error = 'Chức năng gửi email hiện chưa được cấu hình. Vui lòng liên hệ quản trị viên.';
            } else {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $code = sprintf('%06d', random_int(0, 999999));
                $otpHash = password_hash($code, PASSWORD_DEFAULT);
                if (!is_string($passwordHash) || !is_string($otpHash)) {
                    $error = 'Không thể tạo yêu cầu xác minh. Vui lòng thử lại sau.';
                } else {
                    $otpModel = new RegistrationOtp(Database::connection());
                    try {
                        $reservation = $otpModel->reserveNew($name, $email, null, $passwordHash);
                        if (!OtpMailer::send($email, $code)) {
                            $error = 'Không gửi được email xác minh. Nếu bạn đã có mã còn hạn, mã cũ vẫn sử dụng được.';
                        } elseif (!$otpModel->activateNew(
                            (int) $reservation['id'],
                            (string) $reservation['reserved_at'],
                            $name,
                            $email,
                            null,
                            $passwordHash,
                            $otpHash,
                        )) {
                            $error = 'Không thể hoàn tất yêu cầu xác minh. Vui lòng thử gửi mã mới.';
                        } else {
                            session_regenerate_id(true);
                            unset(
                                $_SESSION['user'], $_SESSION['csrf'], $_SESSION['pending_id'],
                                $_SESSION['pending_name'], $_SESSION['pending_email'],
                                $_SESSION['pending_password'], $_SESSION['pending_otp'],
                                $_SESSION['pending_otp_expires'], $_SESSION['otp_debug_code']
                            );
                            $_SESSION['pending_registration_id'] = (int) $reservation['id'];
                            $_SESSION['pending_email'] = $email;
                            $_SESSION['otp_notice'] = 'Mã xác minh đã được gửi. Mã có hiệu lực trong 10 phút.';
                            self::redirect('/verify-email');
                        }
                    } catch (DomainException $exception) {
                        http_response_code(429);
                        $error = self::otpRequestError($exception->getMessage());
                    } catch (PDOException $exception) {
                        if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) throw $exception;
                        $error = 'Email này đã được đăng ký.';
                    }
                }
            }
        }
        $notice = $_SESSION['auth_notice'] ?? '';
        unset($_SESSION['auth_notice']);
        require __DIR__ . '/../Views/auth/register.php';
    }

    public function verifyEmail(): void
    {
        $registrationId = (int) ($_SESSION['pending_registration_id'] ?? 0);
        $legacyUserId = (int) ($_SESSION['pending_id'] ?? 0);
        if ($registrationId < 1 && $legacyUserId < 1) {
            self::redirect('/register');
        }

        $otpModel = new RegistrationOtp(Database::connection());
        $registration = $registrationId > 0 ? $otpModel->pending($registrationId) : null;
        $legacyUser = $legacyUserId > 0 ? User::findPendingCustomer($legacyUserId) : null;
        if (($registrationId > 0 && (!$registration || $registration['used_at'] !== null))
            || ($legacyUserId > 0 && !$legacyUser)) {
            unset($_SESSION['pending_registration_id'], $_SESSION['pending_id'], $_SESSION['pending_email']);
            self::redirect('/register');
        }

        $email = $registration ? (string) $registration['email'] : (string) $legacyUser['email'];
        $legacyOtp = $legacyUserId > 0 ? User::latestOtp($legacyUserId) : null;
        $otpAttempts = $registration
            ? min(5, (int) $registration['attempts'])
            : min(5, (int) ($legacyOtp['attempts'] ?? 0));
        $expiresAt = $registration
            ? (strtotime((string) $registration['expires_at'] . ' UTC') ?: 0)
            : (strtotime((string) ($legacyOtp['expires_at'] ?? '')) ?: 0);
        $notice = $_SESSION['otp_notice'] ?? '';
        unset($_SESSION['otp_notice']);
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!self::validToken()) {
                http_response_code(403);
                $error = 'Phiên biểu mẫu đã hết hạn. Vui lòng thử lại.';
            } elseif (self::field($_POST, 'action') === 'resend') {
                if (!self::allowOtpRequest('resend|' . $email)) {
                    http_response_code(429);
                    $error = 'Bạn đã yêu cầu gửi mã quá nhiều lần. Vui lòng thử lại sau.';
                } elseif (!OtpMailer::isConfigured()) {
                    $error = 'Chức năng gửi email hiện chưa được cấu hình. Vui lòng liên hệ quản trị viên.';
                } elseif ($registration) {
                    try {
                        $reservation = $otpModel->reserveResend($registrationId);
                        $code = sprintf('%06d', random_int(0, 999999));
                        $otpHash = password_hash($code, PASSWORD_DEFAULT);
                        if (!is_string($otpHash)) {
                            $error = 'Không thể tạo mã xác minh. Mã trước đó vẫn còn hiệu lực.';
                        } elseif (!OtpMailer::send($email, $code)) {
                            $error = 'Không gửi được email xác minh. Mã trước đó vẫn còn hiệu lực nếu chưa hết hạn.';
                        } elseif (!$otpModel->activateResend($registrationId, (string) $reservation['reserved_at'], $otpHash)) {
                            $error = 'Không thể cập nhật mã xác minh. Vui lòng thử lại sau.';
                        } else {
                            $notice = 'Mã xác minh mới đã được gửi. Mã có hiệu lực trong 10 phút.';
                        }
                    } catch (DomainException $exception) {
                        http_response_code(429);
                        $error = self::otpRequestError($exception->getMessage());
                    }
                } else {
                    $delivery = self::sendOtp($legacyUserId, $email);
                    if ($delivery['success']) $notice = $delivery['message'];
                    else $error = $delivery['message'];
                }
            } else {
                $code = self::field($_POST, 'code');
                if (strlen($code) > 32) $code = 'invalid-code';
                if ($registration) {
                    $result = $otpModel->verifyAndCreate($registrationId, $code);
                } else {
                    try {
                        $digest = OtpMailer::digest($legacyUserId, $code);
                        $result = User::verifyOtp($legacyUserId, $digest) ? 'success' : 'invalid';
                    } catch (RuntimeException $exception) {
                        $result = 'expired';
                    }
                }

                if ($result === 'success') {
                    $createdUser = User::findByEmail($email);
                    if (!$createdUser) {
                        $error = 'Không thể hoàn tất đăng ký. Vui lòng đăng nhập lại hoặc liên hệ FlyHigh.';
                    } else {
                        session_regenerate_id(true);
                        unset(
                            $_SESSION['pending_registration_id'], $_SESSION['pending_id'],
                            $_SESSION['pending_name'], $_SESSION['pending_email'],
                            $_SESSION['pending_password'], $_SESSION['pending_otp'],
                            $_SESSION['pending_otp_expires'], $_SESSION['otp_attempts'],
                            $_SESSION['otp_debug_code'], $_SESSION['csrf'], $_SESSION['_csrf']
                        );
                        $_SESSION['auth_notice'] = 'Email đã được xác thực. Tài khoản của bạn đã sẵn sàng.';
                        $_SESSION['user'] = [
                            'id' => (int) $createdUser['id'],
                            'name' => $createdUser['full_name'],
                            'role' => $createdUser['role'],
                        ];
                        $_SESSION['auth_time'] = time();
                        $_SESSION['recent_reauth_at'] = time();
                        self::redirect('/client/dashboard');
                    }
                } elseif ($result === 'email_exists') {
                    $error = 'Email này đã được đăng ký. Vui lòng đăng nhập.';
                } elseif ($result === 'locked' || $result === 'expired') {
                    $error = 'Mã xác minh đã hết hạn hoặc vượt quá số lần nhập. Vui lòng gửi mã mới.';
                } else {
                    $error = 'Mã xác minh không chính xác. Vui lòng thử lại.';
                }
            }
        }
        if ($registrationId > 0) $registration = $otpModel->pending($registrationId);
        if ($legacyUserId > 0) $legacyOtp = User::latestOtp($legacyUserId);
        $otpAttempts = $registration
            ? min(5, (int) $registration['attempts'])
            : min(5, (int) ($legacyOtp['attempts'] ?? 0));
        $expiresAt = $registration
            ? (strtotime((string) $registration['expires_at'] . ' UTC') ?: 0)
            : (strtotime((string) ($legacyOtp['expires_at'] ?? '')) ?: 0);
        $otpLifetimeMinutes = $registration ? 10 : 5;
        require __DIR__ . '/../Views/auth/verify.php';
    }

    public function forgotPassword(): void
    {
        $email = strtolower(self::field($_POST, 'email'));
        $error = '';
        $notice = $_SESSION['password_reset_form_notice'] ?? '';
        unset($_SESSION['password_reset_form_notice']);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!self::validToken()) {
                http_response_code(403);
                $error = 'Phiên biểu mẫu đã hết hạn. Vui lòng thử lại.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
                $error = 'Vui lòng nhập địa chỉ email hợp lệ.';
            } elseif (!self::allowOtpRequest('password-reset|' . hash('sha256', $email), 10)) {
                http_response_code(429);
                $error = 'Bạn đã gửi quá nhiều yêu cầu. Vui lòng thử lại sau.';
            } elseif (!OtpMailer::isConfigured()) {
                $error = 'Chức năng gửi email hiện chưa được cấu hình. Vui lòng liên hệ quản trị viên.';
            } else {
                $userId = 0;
                $model = new PasswordResetOtp(Database::connection());
                try {
                    $account = User::findByEmail($email);
                    if (is_array($account) && $account['status'] === 'active'
                        && $account['email_verified_at'] !== null && is_string($account['password'])
                        && $account['password'] !== '') {
                        $userId = (int) $account['id'];
                        $reservation = $model->reserveSend($userId, (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
                        $code = sprintf('%06d', random_int(0, 999999));
                        $otpHash = password_hash($code, PASSWORD_DEFAULT);
                        if (is_string($otpHash) && OtpMailer::send($email, $code, 'password_reset')) {
                            if (!$model->activateOtp(
                                $userId,
                                (int) $reservation['id'],
                                (string) $reservation['reserved_at'],
                                $otpHash,
                            )) {
                                error_log('FlyHigh password reset mail delivered; category=otp_activation');
                            }
                        }
                    }
                } catch (DomainException) {
                    // Keep the same public response for eligible and ineligible addresses.
                } catch (Throwable $exception) {
                    error_log('FlyHigh password reset request failed; category=internal; exception=' . get_class($exception));
                }

                $_SESSION['password_reset_flow'] = [
                    'user_id' => $userId,
                    'expires_at' => time() + 600,
                    'attempts' => 0,
                    'resend_available_at' => time() + 60,
                    'sends' => 1,
                ];
                $_SESSION['password_reset_notice'] = 'Nếu email thuộc tài khoản đủ điều kiện, hệ thống sẽ xử lý yêu cầu khi dịch vụ email khả dụng. Nếu chưa nhận được mã, vui lòng thử lại sau hoặc liên hệ FlyHigh.';
                self::redirect('/forgot-password/verify');
            }
        }

        require __DIR__ . '/../Views/auth/forgot-password.php';
    }

    public function verifyPasswordReset(): void
    {
        $flow = $_SESSION['password_reset_flow'] ?? null;
        if (!is_array($flow) || (int) ($flow['expires_at'] ?? 0) <= time()) {
            self::clearPasswordResetFlow();
            $_SESSION['password_reset_form_notice'] = 'Yêu cầu đã hết hạn. Vui lòng nhập lại email để tiếp tục.';
            self::redirect('/forgot-password');
        }

        $notice = $_SESSION['password_reset_notice'] ?? '';
        unset($_SESSION['password_reset_notice']);
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!self::validToken()) {
                http_response_code(403);
                $error = 'Phiên biểu mẫu đã hết hạn. Vui lòng tải lại trang.';
            } elseif (self::field($_POST, 'action') === 'resend') {
                $flow['attempts'] = min(5, max(0, (int) ($flow['attempts'] ?? 0)));
                $flow['sends'] = min(5, max(1, (int) ($flow['sends'] ?? 1)));
                $flow['resend_available_at'] = max(0, (int) ($flow['resend_available_at'] ?? 0));
                if ($flow['resend_available_at'] > time()) {
                    http_response_code(429);
                    $error = 'Vui lòng chờ ít nhất 60 giây trước khi gửi lại mã.';
                } elseif ($flow['sends'] >= 5 || !self::allowOtpRequest('password-reset-resend', 10)) {
                    http_response_code(429);
                    $error = 'Bạn đã đạt giới hạn gửi mã. Vui lòng thử lại sau.';
                } elseif (!OtpMailer::isConfigured()) {
                    $error = 'Chức năng gửi email hiện chưa được cấu hình. Vui lòng liên hệ quản trị viên.';
                } else {
                    $flow['resend_available_at'] = time() + 60;
                    $flow['sends']++;
                    $userId = max(0, (int) ($flow['user_id'] ?? 0));
                    if ($userId > 0) {
                        try {
                            $model = new PasswordResetOtp(Database::connection());
                            $account = $model->eligibleAccount($userId);
                            if ($account !== null) {
                                $reservation = $model->reserveSend($userId, (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
                                $code = sprintf('%06d', random_int(0, 999999));
                                $otpHash = password_hash($code, PASSWORD_DEFAULT);
                                if (is_string($otpHash) && OtpMailer::send($account['email'], $code, 'password_reset')
                                    && $model->activateOtp(
                                        $userId,
                                        (int) $reservation['id'],
                                        (string) $reservation['reserved_at'],
                                        $otpHash,
                                    )) {
                                    $flow['expires_at'] = time() + 600;
                                    $flow['attempts'] = 0;
                                }
                            }
                        } catch (DomainException) {
                            // Use the same response for account-specific cooldown and rate limits.
                        } catch (Throwable $exception) {
                            error_log('FlyHigh password reset resend failed; category=internal; exception=' . get_class($exception));
                        }
                    } else {
                        $flow['attempts'] = 0;
                    }
                    $notice = 'Nếu mã được phát hành cho tài khoản đủ điều kiện, vui lòng kiểm tra email. Nếu chưa nhận được, hãy thử lại sau.';
                }
                $_SESSION['password_reset_flow'] = $flow;
            } else {
                $userId = max(0, (int) ($flow['user_id'] ?? 0));
                $code = self::field($_POST, 'code');
                $result = 'invalid';
                if ($userId > 0) {
                    try {
                        $rawToken = bin2hex(random_bytes(32));
                        if (session_regenerate_id(true)) {
                            unset($_SESSION['csrf']);
                            $tokenHash = hash('sha256', $rawToken);
                            $sessionHash = hash_hmac('sha256', $rawToken, session_id());
                            $model = new PasswordResetOtp(Database::connection());
                            $result = $model->verifyAndIssueToken($userId, $code, $tokenHash, $sessionHash);
                            if ($result === 'success') {
                                $_SESSION['password_reset_user_id'] = $userId;
                                $_SESSION['password_reset_token'] = $rawToken;
                                unset($_SESSION['password_reset_flow'], $_SESSION['password_reset_notice']);
                                self::redirect('/reset-password');
                            }
                        } else {
                            $error = 'Không thể xác minh yêu cầu lúc này. Vui lòng thử lại.';
                        }
                    } catch (Throwable $exception) {
                        error_log('FlyHigh password reset verification failed; category=internal; exception=' . get_class($exception));
                        $error = 'Không thể xác minh yêu cầu lúc này. Vui lòng thử lại.';
                    }
                } else {
                    $attempts = (int) ($flow['attempts'] ?? 0) + 1;
                    $flow['attempts'] = min(5, $attempts);
                    $_SESSION['password_reset_flow'] = $flow;
                    $result = $attempts >= 5 ? 'locked' : 'invalid';
                }

                if ($error === '') {
                    $error = 'Mã không chính xác, đã hết hạn hoặc không còn hiệu lực. Vui lòng kiểm tra mã hoặc yêu cầu mã mới.';
                }
            }
        }

        $flow = $_SESSION['password_reset_flow'] ?? $flow;
        $attempts = min(5, max(0, (int) ($flow['attempts'] ?? 0)));
        require __DIR__ . '/../Views/auth/forgot-password-verify.php';
    }

    public function resetPassword(): void
    {
        $userId = (int) ($_SESSION['password_reset_user_id'] ?? 0);
        $rawToken = $_SESSION['password_reset_token'] ?? '';
        $model = new PasswordResetOtp(Database::connection());
        if ($userId < 1 || !is_string($rawToken) || !preg_match('/^[a-f0-9]{64}$/D', $rawToken)
            || !$model->validResetSession(
                $userId,
                hash('sha256', $rawToken),
                hash_hmac('sha256', $rawToken, session_id()),
            )) {
            unset($_SESSION['password_reset_user_id'], $_SESSION['password_reset_token']);
            $_SESSION['password_reset_form_notice'] = 'Phiên đặt lại mật khẩu không còn hiệu lực. Vui lòng yêu cầu mã mới.';
            self::redirect('/forgot-password');
        }

        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $password = self::field($_POST, 'password', false);
            $confirmation = self::field($_POST, 'password_confirmation', false);
            $passwordLength = function_exists('mb_strlen') ? mb_strlen($password) : strlen($password);
            if (!self::validToken()) {
                http_response_code(403);
                $error = 'Phiên biểu mẫu đã hết hạn. Vui lòng tải lại trang.';
            } elseif ($passwordLength < 8 || strlen($password) > 72 || strpos($password, "\0") !== false) {
                $error = 'Mật khẩu phải có ít nhất 8 ký tự và tối đa 72 byte.';
            } elseif (!hash_equals($password, $confirmation)) {
                $error = 'Mật khẩu xác nhận không khớp.';
            } else {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                if (!is_string($passwordHash)) {
                    $error = 'Không thể cập nhật mật khẩu lúc này. Vui lòng thử lại.';
                } else {
                    try {
                        $completed = $model->completeReset(
                            $userId,
                            hash('sha256', $rawToken),
                            hash_hmac('sha256', $rawToken, session_id()),
                            $passwordHash,
                        );
                        if ($completed) {
                            session_regenerate_id(true);
                            unset(
                                $_SESSION['password_reset_user_id'], $_SESSION['password_reset_token'],
                                $_SESSION['password_reset_flow'], $_SESSION['password_reset_notice'], $_SESSION['csrf']
                            );
                            $_SESSION['auth_notice'] = 'Mật khẩu đã được thay đổi thành công. Bạn có thể đăng nhập bằng mật khẩu mới.';
                            self::redirect('/login');
                        }
                    } catch (Throwable $exception) {
                        error_log('FlyHigh password reset completion failed; category=internal; exception=' . get_class($exception));
                    }
                    $error = 'Phiên đặt lại mật khẩu không còn hiệu lực. Vui lòng yêu cầu mã mới.';
                }
            }
        }

        require __DIR__ . '/../Views/auth/reset-password.php';
    }

    private static function clearPasswordResetFlow(): void
    {
        unset($_SESSION['password_reset_flow'], $_SESSION['password_reset_notice']);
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

    private static function sendOtp(int $id, string $email): array
    {
        if (!self::allowOtpRequest('legacy|' . $id . '|' . $email)) {
            return ['success' => false, 'message' => 'Bạn đã yêu cầu gửi mã quá nhiều lần. Vui lòng thử lại sau.'];
        }
        if (!OtpMailer::isConfigured()) {
            return ['success' => false, 'message' => 'Chức năng gửi email hiện chưa được cấu hình. Vui lòng liên hệ quản trị viên.'];
        }
        if (!User::canIssueOtp($id)) {
            $latest = User::latestOtp($id);
            $cooldown = (int) ($latest['seconds_left'] ?? 0) > 240;
            return [
                'success' => false,
                'message' => $cooldown
                    ? 'Vui lòng chờ ít nhất 60 giây trước khi yêu cầu mã mới.'
                    : 'Bạn đã yêu cầu quá nhiều mã. Vui lòng thử lại sau.',
            ];
        }

        $code = sprintf('%06d', random_int(0, 999999));
        try {
            $digest = OtpMailer::digest($id, $code);
        } catch (RuntimeException $exception) {
            return ['success' => false, 'message' => 'Chức năng xác minh email chưa được cấu hình. Vui lòng liên hệ quản trị viên.'];
        }
        if (!OtpMailer::send($email, $code)) {
            return ['success' => false, 'message' => 'Không gửi được email xác minh. Mã cũ vẫn còn hiệu lực nếu chưa hết hạn.'];
        }

        if (!User::issueOtp($id, $digest)) {
            return ['success' => false, 'message' => 'Không thể cập nhật mã xác minh. Mã cũ vẫn còn hiệu lực nếu chưa hết hạn.'];
        }
        return ['success' => true, 'message' => 'Mã xác minh đã được gửi. Mã có hiệu lực trong 5 phút.'];
    }

    private static function otpRequestError(string $reason): string
    {
        return match ($reason) {
            'otp_cooldown' => 'Vui lòng chờ ít nhất 60 giây trước khi gửi lại mã.',
            'otp_send_limit' => 'Bạn đã đạt giới hạn gửi mã trong giờ này. Vui lòng thử lại sau.',
            'otp_expired' => 'Yêu cầu xác minh không còn hiệu lực. Vui lòng đăng ký lại.',
            default => 'Không thể gửi mã xác minh. Vui lòng thử lại sau.',
        };
    }

    private static function allowOtpRequest(string $scope, int $scopeLimit = 10): bool
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        return self::allowOtpRateBucket('ip|' . $ip, 30)
            && self::allowOtpRateBucket('scope|' . $ip . '|' . $scope, max(1, $scopeLimit));
    }

    private static function allowOtpRateBucket(string $bucket, int $limit): bool
    {
        $key = hash('sha256', 'flyhigh-otp-rate-v1|' . $bucket);
        $file = @fopen(sys_get_temp_dir() . '/flyhigh-otp-rate-' . $key, 'c+');
        if (!$file || !flock($file, LOCK_EX)) {
            if (is_resource($file)) fclose($file);
            return false;
        }
        try {
            $attempts = json_decode((string) stream_get_contents($file), true);
            if (!is_array($attempts)) $attempts = [];
            $now = time();
            $attempts = array_values(array_filter(
                $attempts,
                static fn ($value): bool => is_int($value) && $value > $now - 3600,
            ));
            if (count($attempts) >= $limit) return false;
            $attempts[] = $now;
            rewind($file);
            ftruncate($file, 0);
            fwrite($file, json_encode($attempts, JSON_THROW_ON_ERROR));
            fflush($file);
            return true;
        } catch (Throwable) {
            return false;
        } finally {
            flock($file, LOCK_UN);
            fclose($file);
        }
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
