<?php
declare(strict_types=1);
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/../Models/RegistrationOtp.php';
require_once __DIR__ . '/../Models/PasswordResetOtp.php';
require_once __DIR__ . '/../Services/OtpMailer.php';

const AUTH_CONTROLLER_PENDING_REGISTRATION = '_pending_registration';

function auth_controller_show_login(): void { view('auth/login'); }

function auth_controller_show_admin_login(): void
{
    $user = auth_middleware_current_user();
    if (strtolower((string) ($user['role'] ?? '')) === 'admin') {
        redirect('/admin/dashboard');
    }
    view('admin/login');
}

function auth_controller_show_register(): void
{
    view('auth/register', ['hasPendingRegistration' => auth_controller_pending_registration() !== null]);
}

function auth_controller_show_forgot_password(): void { view('auth/forgot-password'); }

function auth_controller_request_password_reset(): void
{
    verify_csrf();
    $startedAt = microtime(true);
    $email = strtolower(input_text($_POST, 'email', false));
    if (!valid_email($email)) {
        form_error('email', 'Nhập địa chỉ email hợp lệ.');
        redirect('/forgot-password');
    }
    $db = null;
    $lockName = null;
    try {
        $db = db_connection();
        $ipAddress = auth_controller_request_ip_address();
        $lockName = auth_controller_acquire_password_reset_ip_lock($db, $ipAddress);
        if ($lockName !== null) {
            auth_controller_issue_password_reset_otp($db, $email, $ipAddress);
        }
    } catch (Throwable $e) {
        if ($db instanceof PDO && $db->inTransaction()) $db->rollBack();
        error_log(sprintf('[FlyHigh password reset] Request failed [%s].', get_class($e)));
    } finally {
        if ($db instanceof PDO && $lockName !== null) auth_controller_release_password_reset_ip_lock($db, $lockName);
    }

    session_regenerate_id(true);
    regenerate_csrf_token();
    unset($_SESSION['_password_reset_authorization']);
    $_SESSION['_password_reset_email'] = $email;
    $_SESSION['_password_reset_next_send_at'] = time() + 60;
    auth_controller_wait_for_generic_reset_response($startedAt);
    flash('info', 'Yêu cầu đã được tiếp nhận. Nếu địa chỉ đủ điều kiện, mã xác minh có thể được gửi. Nếu bạn chưa nhận được mã, hãy thử gửi lại sau khi hết thời gian chờ. Nếu thường đăng nhập bằng Google, bạn cũng có thể chọn Google tại trang đăng nhập.');
    redirect('/forgot-password/verify');
}

function auth_controller_show_password_reset_otp(): void
{
    $email = $_SESSION['_password_reset_email'] ?? null;
    if (!is_string($email)) redirect('/forgot-password');
    $resendAfter = max(0, (int) ($_SESSION['_password_reset_next_send_at'] ?? 0) - time());
    view('auth/forgot-password-verify', ['email' => $email, 'resendAfter' => $resendAfter]);
}

function auth_controller_resend_password_reset_otp(): void
{
    verify_csrf();
    $email = $_SESSION['_password_reset_email'] ?? null;
    if (!is_string($email)) redirect('/forgot-password');
    if ((int) ($_SESSION['_password_reset_next_send_at'] ?? 0) > time()) {
        redirect('/forgot-password/verify');
    }

    $startedAt = microtime(true);
    $db = null;
    $lockName = null;
    try {
        if (valid_email($email)) {
            $db = db_connection();
            $ipAddress = auth_controller_request_ip_address();
            $lockName = auth_controller_acquire_password_reset_ip_lock($db, $ipAddress);
            if ($lockName !== null) auth_controller_issue_password_reset_otp($db, $email, $ipAddress);
        }
    } catch (Throwable $e) {
        if ($db instanceof PDO && $db->inTransaction()) $db->rollBack();
        error_log(sprintf('[FlyHigh password reset] Resend failed [%s].', get_class($e)));
    } finally {
        if ($db instanceof PDO && $lockName !== null) auth_controller_release_password_reset_ip_lock($db, $lockName);
    }

    $_SESSION['_password_reset_next_send_at'] = time() + 60;
    auth_controller_wait_for_generic_reset_response($startedAt);
    flash('info', 'Yêu cầu đã được tiếp nhận. Nếu địa chỉ đủ điều kiện, mã xác minh có thể được gửi. Nếu bạn chưa nhận được mã, hãy thử gửi lại sau khi hết thời gian chờ. Nếu thường đăng nhập bằng Google, bạn cũng có thể chọn Google tại trang đăng nhập.');
    redirect('/forgot-password/verify');
}

function auth_controller_verify_password_reset_otp(): void
{
    verify_csrf();
    $email = $_SESSION['_password_reset_email'] ?? null;
    $otp = input_text($_POST, 'otp', false);
    if (!is_string($email) || !valid_email($email) || !preg_match('/\A[0-9]{6}\z/', $otp)) {
        form_error('otp', 'Mã OTP không hợp lệ hoặc đã hết hạn. Vui lòng thử lại hoặc yêu cầu mã mới.');
        redirect('/forgot-password/verify');
    }

    $db = null;
    $result = 'unavailable';
    $token = bin2hex(random_bytes(32));
    try {
        $db = db_connection();
        $db->beginTransaction();
        $user = password_reset_otp_find_eligible_user_for_update($db, $email);
        if ($user !== null) {
            $result = password_reset_otp_verify_otp_for_reset($db, (int) $user['id'], $otp);
            if ($result === 'matched') {
                session_regenerate_id(true);
                $result = password_reset_otp_issue_reset_authorization($db,
                    (int) $user['id'],
                    hash('sha256', $token),
                    hash('sha256', session_id())
                ) ? 'verified' : 'unavailable';
            }
        } else {
            // Keep nonexistent, unverified and Google-only addresses on the same verification path.
            password_verify($otp, '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
        }
        $db->commit();
        if ($result === 'verified') {
            regenerate_csrf_token();
            unset($_SESSION['_password_reset_email'], $_SESSION['_password_reset_next_send_at']);
            $_SESSION['_password_reset_authorization'] = [
                'user_id' => (int) $user['id'],
                'token' => $token,
                'expires_at' => time() + 600,
            ];
            redirect('/forgot-password/reset');
        }
    } catch (Throwable $e) {
        if ($db instanceof PDO && $db->inTransaction()) $db->rollBack();
        error_log(sprintf('[FlyHigh password reset] OTP verification failed [%s].', get_class($e)));
    }

    form_error('otp', 'Mã OTP không hợp lệ hoặc đã hết hạn. Vui lòng thử lại hoặc yêu cầu mã mới.');
    redirect('/forgot-password/verify');
}

function auth_controller_show_new_password_form(): void
{
    $authorization = auth_controller_password_reset_authorization();
    if ($authorization === null || !auth_controller_is_password_reset_authorization_valid($authorization)) {
        auth_controller_clear_password_reset_session();
        flash('error', 'Quy trình đặt lại mật khẩu đã hết hạn. Vui lòng bắt đầu lại.');
        redirect('/forgot-password');
    }
    view('auth/reset-password');
}

function auth_controller_update_password_from_reset(): void
{
    verify_csrf();
    $authorization = auth_controller_password_reset_authorization();
    if ($authorization === null || !auth_controller_is_password_reset_authorization_valid($authorization)) {
        auth_controller_clear_password_reset_session();
        flash('error', 'Quy trình đặt lại mật khẩu đã hết hạn. Vui lòng bắt đầu lại.');
        redirect('/forgot-password');
    }

    $password = input_text($_POST, 'password', false);
    $confirmation = input_text($_POST, 'password_confirmation', false);
    if (($passwordError = new_password_error($password)) !== null) {
        form_error('password', $passwordError);
        redirect('/forgot-password/reset');
    }
    if (!hash_equals($password, $confirmation)) {
        form_error('password_confirmation', 'Mật khẩu xác nhận không khớp.');
        redirect('/forgot-password/reset');
    }

    $db = null;
    $completed = false;
    try {
        $db = db_connection();
        $db->beginTransaction();
        $completed = password_reset_otp_complete_password_reset($db,
            (int) $authorization['user_id'],
            password_hash($password, PASSWORD_ARGON2ID),
            (string) $authorization['token'],
            session_id()
        );
        if ($completed) $db->commit();
        else $db->rollBack();
    } catch (Throwable $e) {
        if ($db instanceof PDO && $db->inTransaction()) $db->rollBack();
        error_log(sprintf('[FlyHigh password reset] Completion failed [%s].', get_class($e)));
    }

    if (!$completed) {
        auth_controller_clear_password_reset_session();
        flash('error', 'Quy trình đặt lại mật khẩu đã hết hạn hoặc đã được sử dụng. Vui lòng bắt đầu lại.');
        redirect('/forgot-password');
    }

    auth_controller_clear_password_reset_session();
    unset($_SESSION['user']);
    session_regenerate_id(true);
    regenerate_csrf_token();
    flash('success', 'Mật khẩu đã được đặt lại thành công. Vui lòng đăng nhập bằng mật khẩu mới.');
    redirect('/login');
}

function auth_controller_issue_password_reset_otp(PDO $db, string $email, string $ipAddress): void
{
    $db->beginTransaction();
    try {
        $user = password_reset_otp_find_eligible_user_for_update($db, $email);
        if ($user === null) {
            $db->commit();
            return;
        }

        $otp = (string) random_int(100000, 999999);
        if (!password_reset_otp_prepare_otp($db, (int) $user['id'], $otp, $ipAddress)) {
            $db->commit();
            return;
        }
        otp_mailer_send_password_reset_otp((string) $user['email'], (string) $user['full_name'], $otp);
        password_reset_otp_record_send($db, (int) $user['id'], $ipAddress);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

function auth_controller_acquire_password_reset_ip_lock(PDO $db, string $ipAddress): ?string
{
    $lockName = 'flyhigh_password_reset_' . substr(hash('sha256', (string) inet_pton($ipAddress)), 0, 36);
    $q = $db->prepare('SELECT GET_LOCK(:lock_name, 5)');
    $q->execute(['lock_name' => $lockName]);
    if ((int) $q->fetchColumn() !== 1) throw new RuntimeException('Could not acquire password reset rate limit lock.');
    return $lockName;
}

function auth_controller_release_password_reset_ip_lock(PDO $db, string $lockName): void
{
    try {
        $q = $db->prepare('SELECT RELEASE_LOCK(:lock_name)');
        $q->execute(['lock_name' => $lockName]);
    } catch (Throwable $e) {
        error_log(sprintf('[FlyHigh password reset] Rate limit lock release failed [%s].', get_class($e)));
    }
}

function auth_controller_request_ip_address(): string
{
    $ipAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return filter_var($ipAddress, FILTER_VALIDATE_IP) ? $ipAddress : '0.0.0.0';
}

function auth_controller_wait_for_generic_reset_response(float $startedAt): void
{
    // Make no-account and eligible-account requests share a minimum response time.
    $remainingMicroseconds = (int) max(0, (2.0 - (microtime(true) - $startedAt)) * 1_000_000);
    if ($remainingMicroseconds > 0) usleep($remainingMicroseconds);
}

function auth_controller_password_reset_authorization(): ?array
{
    $authorization = $_SESSION['_password_reset_authorization'] ?? null;
    if (!is_array($authorization)
        || !is_int($authorization['user_id'] ?? null)
        || $authorization['user_id'] < 1
        || !is_string($authorization['token'] ?? null)
        || !preg_match('/^[a-f0-9]{64}$/', $authorization['token'])
        || !is_int($authorization['expires_at'] ?? null)
        || $authorization['expires_at'] <= time()) return null;
    return $authorization;
}

function auth_controller_is_password_reset_authorization_valid(array $authorization): bool
{
    try {
        return password_reset_otp_is_authorization_valid(db_connection(),
            (int) $authorization['user_id'],
            (string) $authorization['token'],
            session_id()
        );
    } catch (Throwable $e) {
        error_log(sprintf('[FlyHigh password reset] Authorization lookup failed [%s].', get_class($e)));
        return false;
    }
}

function auth_controller_clear_password_reset_session(): void
{
    unset(
        $_SESSION['_password_reset_email'],
        $_SESSION['_password_reset_next_send_at'],
        $_SESSION['_password_reset_authorization']
    );
}

function auth_controller_show_verify_registration(): void
{
    $registration = auth_controller_pending_registration();
    if ($registration === null) redirect('/register');
    try {
        $db = db_connection();
        $record = registration_otp_find_by_email($db, $registration['email']);
        if (!auth_controller_matches_pending_registration($record, $registration)) auth_controller_discard_pending_registration();
        $attempts = (int) $record['attempts'];
        view('auth/verify-otp', [
            'email' => $registration['email'],
            'attemptsRemaining' => max(0, 5 - $attempts),
            'resendAfter' => registration_otp_resend_wait_seconds($db, (int) $record['id']),
            'isExpired' => registration_otp_is_expired($db, (int) $record['id']),
            'isLocked' => $attempts >= 5,
        ]);
    } catch (Throwable $e) {
        error_log(sprintf('OTP status lookup failed [%s].', get_class($e)));
        flash('error', 'Không thể tải trạng thái xác minh. Vui lòng thử lại.');
        redirect('/register');
    }
}

function auth_controller_login(): void
{
    auth_controller_login_with_password(false);
}

function auth_controller_login_admin(): void
{
    auth_controller_login_with_password(true);
}

function auth_controller_login_with_password(bool $adminOnly): never
{
    verify_csrf();
    $loginPath = $adminOnly ? '/admin/login' : '/login';
    $email = input_text($_POST, 'email', false);
    $password = input_text($_POST, 'password', false);
    if (!valid_email($email)) {
        form_error('email', 'Nhập địa chỉ email hợp lệ và không có khoảng trắng.');
        redirect($loginPath);
    }
    if ($password === '') {
        form_error('password', 'Vui lòng nhập mật khẩu.');
        redirect($loginPath);
    }
    try {
        $user = user_find_active_by_email(db_connection(), $email);
    } catch (Throwable) {
        $user = null;
    }
    $role = strtolower((string) ($user['role'] ?? ''));
    if (!$user || empty($user['email_verified_at'])
        || $role !== ($adminOnly ? 'admin' : 'customer')
        || !is_string($user['password']) || !password_verify($password, $user['password'])) {
        form_error('password', 'Email hoặc mật khẩu không đúng.');
        redirect($loginPath);
    }
    session_regenerate_id(true);
    regenerate_csrf_token();
    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'name' => (string) $user['full_name'],
        'role' => $role,
    ];
    $departure = $_SESSION['checkout_departure'] ?? '';
    unset($_SESSION['checkout_departure']);
    if ($role === 'customer' && is_string($departure) && ctype_digit($departure)) {
        redirect('/departures/' . $departure . '/book');
    }
    redirect(role_home_path($role));
}

function auth_controller_register(): void
{
    verify_csrf();
    $name = input_text($_POST, 'name');
    $email = strtolower(input_text($_POST, 'email', false));
    $phone = input_text($_POST, 'phone', false);
    $password = input_text($_POST, 'password', false);
    $confirmation = input_text($_POST, 'password_confirmation', false);
    $errors = [];
    if (!valid_person_name($name)) $errors['name'] = 'Họ tên cần từ 2 đến 100 ký tự, gồm chữ cái, dấu cách hoặc gạch nối.';
    if (!valid_email($email)) $errors['email'] = 'Nhập địa chỉ email hợp lệ và không có khoảng trắng.';
    if ($phone !== '' && !valid_phone($phone)) $errors['phone'] = 'Số điện thoại phải có 10 chữ số, bắt đầu bằng 03, 05, 07, 08 hoặc 09.';
    if ($errors) {
        form_remember_errors($errors);
        flash('error', reset($errors));
        redirect('/register');
    }
    if (($passwordError = new_password_error($password)) !== null) {
        form_error('password', $passwordError);
        redirect('/register');
    }
    if (!hash_equals($password, $confirmation)) {
        form_error('password_confirmation', 'Mật khẩu xác nhận không khớp.');
        redirect('/register');
    }
    try {
        $db = db_connection();
        $db->beginTransaction();
        $existingPending = registration_otp_find_by_email_for_update($db, $email);
        if (user_email_exists($db, $email)) {
            throw new FormInputException('email', 'Email này đã được đăng ký.');
        }
        $registration = auth_controller_pending_registration();
        if ($registration !== null && $registration['email'] === $email
            && auth_controller_matches_pending_registration($existingPending, $registration)) {
            $db->commit();
            redirect('/register/verify');
        }
        $otp = (string) random_int(100000, 999999);
        $passwordHash = password_hash($password, PASSWORD_ARGON2ID);
        if ($existingPending !== null) {
            registration_otp_issue_resend($db, $existingPending, $otp);
            $pendingId = (int) $existingPending['id'];
            registration_otp_update_pending_details($db, $pendingId, $name, $phone ?: null, $passwordHash);
        } else {
            $pendingId = registration_otp_create_pending($db, $name, $email, $phone ?: null, $passwordHash, $otp);
        }
        otp_mailer_send_registration_otp($email, $name, $otp);
        registration_otp_record_send($db, $pendingId);
        $db->commit();
        $_SESSION[AUTH_CONTROLLER_PENDING_REGISTRATION] = [
            'email' => $email,
            'fingerprint' => hash('sha256', $passwordHash),
        ];
        unset($_SESSION['pending_registration_email']);
    } catch (Throwable $e) {
        if (isset($db) && $db instanceof PDO && $db->inTransaction()) $db->rollBack();
        error_log(sprintf('Registration failed [%s].', get_class($e)));
        form_error($e instanceof FormInputException ? $e->field : 'email',
            $e instanceof DomainException ? $e->getMessage() : 'Không thể gửi mã xác minh. Vui lòng thử lại.');
        redirect('/register');
    }
    flash('success', 'Mã xác minh đã được gửi đến email của bạn.');
    redirect('/register/verify');
}

function auth_controller_resend_registration_otp(): void
{
    verify_csrf();
    $registration = auth_controller_pending_registration();
    if ($registration === null) redirect('/register');
    try {
        $db = db_connection();
        $otp = (string) random_int(100000, 999999);
        $db->beginTransaction();
        $record = registration_otp_find_by_email_for_update($db, $registration['email']);
        if (!auth_controller_matches_pending_registration($record, $registration)) {
            $db->rollBack();
            auth_controller_discard_pending_registration();
        }
        registration_otp_issue_resend($db, $record, $otp);
        otp_mailer_send_registration_otp($registration['email'], (string) $record['full_name'], $otp);
        registration_otp_record_send($db, (int) $record['id']);
        $db->commit();
    } catch (Throwable $e) {
        if (isset($db) && $db instanceof PDO && $db->inTransaction()) $db->rollBack();
        error_log(sprintf('OTP resend failed [%s].', get_class($e)));
        flash('error', $e instanceof DomainException ? $e->getMessage() : 'Không thể gửi lại mã xác minh. Vui lòng thử lại.');
        redirect('/register/verify');
    }
    flash('success', 'Mã xác minh mới đã được gửi.');
    redirect('/register/verify');
}

function auth_controller_verify_registration(): void
{
    verify_csrf();
    $registration = auth_controller_pending_registration();
    if ($registration === null) redirect('/register');
    $email = $registration['email'];
    $otp = input_text($_POST, 'otp', false);
    if (!preg_match('/^[0-9]{6}$/D', $otp)) {
        form_error('otp', 'Mã xác minh không hợp lệ.');
        redirect('/register/verify');
    }
    $db = null;
    try {
        $db = db_connection();
        $db->beginTransaction();
        $record = registration_otp_find_by_email_for_update($db, $email);
        if (!auth_controller_matches_pending_registration($record, $registration)) {
            $db->rollBack();
            auth_controller_discard_pending_registration();
        }
        if (registration_otp_is_expired($db, (int) $record['id'])) throw new DomainException('Mã đã hết hạn. Vui lòng gửi lại mã mới.');
        if ((int) $record['attempts'] >= 5) throw new DomainException('Bạn đã nhập sai quá 5 lần. Vui lòng gửi lại mã mới.');
        if (!password_verify($otp, (string) $record['otp_hash'])) {
            registration_otp_record_failed_attempt($db, (int) $record['id']);
            $db->commit();
            $attemptsRemaining = max(0, 5 - ((int) $record['attempts'] + 1));
            form_error('otp', $attemptsRemaining === 0
                ? 'Bạn đã nhập sai OTP quá 5 lần. Vui lòng yêu cầu mã mới.'
                : 'Mã OTP không đúng. Bạn còn ' . $attemptsRemaining . '/5 lần nhập.');
            redirect('/register/verify');
        }
        if (user_email_exists($db, $email)) throw new DomainException('Email này đã được đăng ký.');
        user_create_from_password_hash($db, (string) $record['full_name'], $email, (string) $record['password_hash'], $record['phone'] === null ? null : (string) $record['phone']);
        registration_otp_mark_used($db, (int) $record['id']);
        $db->commit();
    } catch (Throwable $e) {
        if ($db instanceof PDO && $db->inTransaction()) $db->rollBack();
        error_log(sprintf('OTP verification failed [%s].', get_class($e)));
        flash('error', $e instanceof DomainException ? $e->getMessage() : 'Không thể xác minh mã. Vui lòng thử lại.');
        redirect('/register/verify');
    }
    unset($_SESSION[AUTH_CONTROLLER_PENDING_REGISTRATION]);
    regenerate_csrf_token();
    $confirmationSent = otp_mailer_send_registration_completed($email, (string) $record['full_name']);
    if (!$confirmationSent) {
        flash('error', 'Tài khoản đã đăng ký thành công nhưng email xác nhận chưa gửi được. Vui lòng kiểm tra hộp thư Spam hoặc thử lại sau.');
    }
    flash('success', 'Đăng ký thành công. Vui lòng đăng nhập.');
    if (!$confirmationSent) flash('error', 'Registration succeeded, but the confirmation email could not be sent. Check Spam or try again later.');
    redirect('/login');
}

function auth_controller_pending_registration(): ?array
{
    $registration = $_SESSION[AUTH_CONTROLLER_PENDING_REGISTRATION] ?? null;
    return is_array($registration)
        && is_string($registration['email'] ?? null)
        && is_string($registration['fingerprint'] ?? null) ? $registration : null;
}

function auth_controller_matches_pending_registration(?array $record, array $registration): bool
{
    return $record !== null && $record['used_at'] === null
        && hash_equals($registration['fingerprint'], hash('sha256', $record['password_hash']));
}

function auth_controller_discard_pending_registration(): never
{
    unset($_SESSION[AUTH_CONTROLLER_PENDING_REGISTRATION]);
    flash('error', 'Phiên xác minh đã thay đổi. Vui lòng nhập lại thông tin đăng ký để nhận mã mới.');
    redirect('/register');
}

function auth_controller_logout(): void
{
    verify_csrf();
    $target = FLYHIGH_PORTAL === 'admin' ? '/admin/login' : '/';
    destroy_session();
    redirect($target);
}
