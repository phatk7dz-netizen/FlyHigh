<?php
declare(strict_types=1);
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/../Models/RegistrationOtp.php';
require_once __DIR__ . '/../Models/PasswordResetOtp.php';
require_once __DIR__ . '/../Services/OtpMailer.php';
final class AuthController
{
    public function showLogin(): void { view('auth/login'); }
    public function showRegister(): void { view('auth/register'); }
    public function showForgotPassword(): void { view('auth/forgot-password'); }

    public function requestPasswordReset(): void
    {
        verify_csrf();
        $startedAt = microtime(true);
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $db = null;
        $lockName = null;
        try {
            $db = Database::connection();
            $ipAddress = $this->requestIpAddress();
            $lockName = $this->acquirePasswordResetIpLock($db, $ipAddress);
            if ($lockName !== null && filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($email) <= 190) {
                $this->issuePasswordResetOtp($db, $email, $ipAddress);
            }
        } catch (Throwable $e) {
            if ($db instanceof PDO && $db->inTransaction()) $db->rollBack();
            error_log(sprintf('[FlyHigh password reset] Request failed [%s].', get_class($e)));
        } finally {
            if ($db instanceof PDO && $lockName !== null) $this->releasePasswordResetIpLock($db, $lockName);
        }

        session_regenerate_id(true);
        regenerate_csrf_token();
        unset($_SESSION['_password_reset_authorization']);
        $_SESSION['_password_reset_email'] = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
        $_SESSION['_password_reset_next_send_at'] = time() + 60;
        $this->waitForGenericResetResponse($startedAt);
        flash('info', 'Yêu cầu đã được tiếp nhận. Nếu địa chỉ đủ điều kiện, mã xác minh có thể được gửi. Nếu bạn chưa nhận được mã, hãy thử gửi lại sau khi hết thời gian chờ. Nếu thường đăng nhập bằng Google, bạn cũng có thể chọn Google tại trang đăng nhập.');
        redirect('/forgot-password/verify');
    }

    public function showPasswordResetOtp(): void
    {
        $email = $_SESSION['_password_reset_email'] ?? null;
        if (!is_string($email)) redirect('/forgot-password');
        $resendAfter = max(0, (int) ($_SESSION['_password_reset_next_send_at'] ?? 0) - time());
        view('auth/forgot-password-verify', ['email' => $email, 'resendAfter' => $resendAfter]);
    }

    public function resendPasswordResetOtp(): void
    {
        verify_csrf();
        $startedAt = microtime(true);
        $email = $_SESSION['_password_reset_email'] ?? '';
        $db = null;
        $lockName = null;
        try {
            if (is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($email) <= 190) {
                $db = Database::connection();
                $ipAddress = $this->requestIpAddress();
                $lockName = $this->acquirePasswordResetIpLock($db, $ipAddress);
                if ($lockName !== null) $this->issuePasswordResetOtp($db, $email, $ipAddress);
            }
        } catch (Throwable $e) {
            if ($db instanceof PDO && $db->inTransaction()) $db->rollBack();
            error_log(sprintf('[FlyHigh password reset] Resend failed [%s].', get_class($e)));
        } finally {
            if ($db instanceof PDO && $lockName !== null) $this->releasePasswordResetIpLock($db, $lockName);
        }

        $_SESSION['_password_reset_next_send_at'] = time() + 60;
        $this->waitForGenericResetResponse($startedAt);
        flash('info', 'Yêu cầu đã được tiếp nhận. Nếu địa chỉ đủ điều kiện, mã xác minh có thể được gửi. Nếu bạn chưa nhận được mã, hãy thử gửi lại sau khi hết thời gian chờ. Nếu thường đăng nhập bằng Google, bạn cũng có thể chọn Google tại trang đăng nhập.');
        redirect('/forgot-password/verify');
    }

    public function verifyPasswordResetOtp(): void
    {
        verify_csrf();
        $email = $_SESSION['_password_reset_email'] ?? null;
        $otp = trim((string) ($_POST['otp'] ?? ''));
        if (!is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^\d{6}$/', $otp)) {
            flash('error', 'Mã OTP không hợp lệ hoặc đã hết hạn. Vui lòng thử lại hoặc yêu cầu mã mới.');
            redirect('/forgot-password/verify');
        }

        $db = null;
        $result = 'unavailable';
        $token = bin2hex(random_bytes(32));
        try {
            $db = Database::connection();
            $db->beginTransaction();
            $reset = new PasswordResetOtp($db);
            $user = $reset->findEligibleUserForUpdate($email);
            if ($user !== null) {
                $result = $reset->verifyOtpForReset((int) $user['id'], $otp);
                if ($result === 'matched') {
                    session_regenerate_id(true);
                    $result = $reset->issueResetAuthorization(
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

        flash('error', 'Mã OTP không hợp lệ hoặc đã hết hạn. Vui lòng thử lại hoặc yêu cầu mã mới.');
        redirect('/forgot-password/verify');
    }

    public function showNewPasswordForm(): void
    {
        $authorization = $this->passwordResetAuthorization();
        if ($authorization === null || !$this->isPasswordResetAuthorizationValid($authorization)) {
            $this->clearPasswordResetSession();
            flash('error', 'Quy trình đặt lại mật khẩu đã hết hạn. Vui lòng bắt đầu lại.');
            redirect('/forgot-password');
        }
        view('auth/reset-password');
    }

    public function updatePasswordFromReset(): void
    {
        verify_csrf();
        $authorization = $this->passwordResetAuthorization();
        if ($authorization === null || !$this->isPasswordResetAuthorizationValid($authorization)) {
            $this->clearPasswordResetSession();
            flash('error', 'Quy trình đặt lại mật khẩu đã hết hạn. Vui lòng bắt đầu lại.');
            redirect('/forgot-password');
        }

        $password = (string) ($_POST['password'] ?? '');
        $confirmation = (string) ($_POST['password_confirmation'] ?? '');
        if (strlen($password) < 8) {
            flash('error', 'Mật khẩu cần có ít nhất 8 ký tự.');
            redirect('/forgot-password/reset');
        }
        if (!hash_equals($password, $confirmation)) {
            flash('error', 'Mật khẩu xác nhận không khớp.');
            redirect('/forgot-password/reset');
        }

        $db = null;
        $completed = false;
        try {
            $db = Database::connection();
            $db->beginTransaction();
            $completed = (new PasswordResetOtp($db))->completePasswordReset(
                (int) $authorization['user_id'],
                password_hash($password, PASSWORD_DEFAULT),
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
            $this->clearPasswordResetSession();
            flash('error', 'Quy trình đặt lại mật khẩu đã hết hạn hoặc đã được sử dụng. Vui lòng bắt đầu lại.');
            redirect('/forgot-password');
        }

        $this->clearPasswordResetSession();
        unset($_SESSION['user']);
        session_regenerate_id(true);
        regenerate_csrf_token();
        flash('success', 'Mật khẩu đã được đặt lại thành công. Vui lòng đăng nhập bằng mật khẩu mới.');
        redirect('/login');
    }

    private function issuePasswordResetOtp(PDO $db, string $email, string $ipAddress): void
    {
        $db->beginTransaction();
        try {
            $reset = new PasswordResetOtp($db);
            $user = $reset->findEligibleUserForUpdate($email);
            if ($user === null) {
                $db->commit();
                return;
            }

            $otp = (string) random_int(100000, 999999);
            if (!$reset->prepareOtp((int) $user['id'], $otp, $ipAddress)) {
                $db->commit();
                return;
            }
            (new OtpMailer())->sendPasswordResetOtp((string) $user['email'], (string) $user['full_name'], $otp);
            $reset->recordSend((int) $user['id'], $ipAddress);
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    private function acquirePasswordResetIpLock(PDO $db, string $ipAddress): ?string
    {
        $lockName = 'flyhigh_password_reset_' . substr(hash('sha256', (string) inet_pton($ipAddress)), 0, 36);
        $q = $db->prepare('SELECT GET_LOCK(:lock_name, 5)');
        $q->execute(['lock_name' => $lockName]);
        if ((int) $q->fetchColumn() !== 1) throw new RuntimeException('Could not acquire password reset rate limit lock.');
        return $lockName;
    }

    private function releasePasswordResetIpLock(PDO $db, string $lockName): void
    {
        try {
            $q = $db->prepare('SELECT RELEASE_LOCK(:lock_name)');
            $q->execute(['lock_name' => $lockName]);
        } catch (Throwable $e) {
            error_log(sprintf('[FlyHigh password reset] Rate limit lock release failed [%s].', get_class($e)));
        }
    }

    private function requestIpAddress(): string
    {
        $ipAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        return filter_var($ipAddress, FILTER_VALIDATE_IP) ? $ipAddress : '0.0.0.0';
    }

    private function waitForGenericResetResponse(float $startedAt): void
    {
        // Make no-account and eligible-account requests share a minimum response time.
        $remainingMicroseconds = (int) max(0, (2.0 - (microtime(true) - $startedAt)) * 1_000_000);
        if ($remainingMicroseconds > 0) usleep($remainingMicroseconds);
    }

    private function passwordResetAuthorization(): ?array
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

    private function isPasswordResetAuthorizationValid(array $authorization): bool
    {
        try {
            return (new PasswordResetOtp(Database::connection()))->isAuthorizationValid(
                (int) $authorization['user_id'],
                (string) $authorization['token'],
                session_id()
            );
        } catch (Throwable $e) {
            error_log(sprintf('[FlyHigh password reset] Authorization lookup failed [%s].', get_class($e)));
            return false;
        }
    }

    private function clearPasswordResetSession(): void
    {
        unset(
            $_SESSION['_password_reset_email'],
            $_SESSION['_password_reset_next_send_at'],
            $_SESSION['_password_reset_authorization']
        );
    }

    public function showVerifyRegistration(): void
    {
        $email = $_SESSION['pending_registration_email'] ?? null;
        if (!is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) redirect('/register');
        try {
            $pending = new RegistrationOtp(Database::connection());
            $record = $pending->findByEmail($email);
            if (!$record || $record['used_at'] !== null) {
                unset($_SESSION['pending_registration_email']);
                redirect('/register');
            }
            $attempts = (int) $record['attempts'];
            view('auth/verify-otp', [
                'email' => $email,
                'attemptsRemaining' => max(0, 5 - $attempts),
                'resendAfter' => $pending->resendWaitSeconds((int) $record['id']),
                'isExpired' => $pending->isExpired((int) $record['id']),
                'isLocked' => $attempts >= 5,
            ]);
        } catch (Throwable $e) {
            error_log(sprintf('OTP status lookup failed [%s].', get_class($e)));
            flash('error', 'Không thể tải trạng thái xác minh. Vui lòng thử lại.');
            redirect('/register');
        }
    }
    public function login(): void
    {
        verify_csrf();
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            flash('error', 'Email hoặc mật khẩu không đúng.');
            redirect('/login');
        }
        try {
            $user = (new User(Database::connection()))->findActiveByEmail($email);
        } catch (Throwable) {
            $user = null;
        }
        if (!$user || empty($user['email_verified_at'])
            || !is_string($user['password']) || !password_verify($password, $user['password'])) {
            flash('error', 'Email hoặc mật khẩu không đúng.');
            redirect('/login');
        }
        session_regenerate_id(true);
        regenerate_csrf_token();
        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'name' => (string) $user['full_name'],
            'role' => strtolower((string) $user['role']),
        ];
        redirect(role_home_path($_SESSION['user']['role']));
    }
    public function register(): void
    {
        verify_csrf();
        $sessionEmail = $_SESSION['pending_registration_email'] ?? null;
        if (is_string($sessionEmail) && filter_var($sessionEmail, FILTER_VALIDATE_EMAIL)) {
            try {
                $sessionPending = (new RegistrationOtp(Database::connection()))->findByEmail($sessionEmail);
                if ($sessionPending && $sessionPending['used_at'] === null) {
                    flash('error', 'Bạn đang có đăng ký chờ xác minh. Hãy hoàn tất xác minh email hiện tại trước.');
                    redirect('/register/verify');
                }
            } catch (Throwable $e) {
                error_log(sprintf('Pending registration lookup failed [%s].', get_class($e)));
                flash('error', 'Không thể kiểm tra đăng ký đang chờ. Vui lòng thử lại.');
                redirect('/register/verify');
            }
        }
        unset($_SESSION['pending_registration_email']);

        $name = trim((string) ($_POST['name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirmation = (string) ($_POST['password_confirmation'] ?? '');
        if ($name === '' || strlen($name) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190 || strlen($password) < 8 || strlen($phone) > 30) {
            flash('error', 'Thông tin đăng ký không hợp lệ. Mật khẩu cần ít nhất 8 ký tự.');
            redirect('/register');
        }
        if (!hash_equals($password, $confirmation)) {
            flash('error', 'Mật khẩu xác nhận không khớp.');
            redirect('/register');
        }
        try {
            $db = Database::connection();
            $users = new User($db);
            $pending = new RegistrationOtp($db);
            $existingPending = $pending->findByEmail($email);
            if ($existingPending && $existingPending['used_at'] === null) {
                $_SESSION['pending_registration_email'] = $email;
                flash('error', 'Email này đã có đăng ký chờ xác minh. Hãy tiếp tục quy trình hiện tại.');
                redirect('/register/verify');
            }
            if ($users->emailExists($email)) {
                flash('error', 'Email này đã được đăng ký.');
                redirect('/register');
            }
            if ($existingPending) {
                throw new DomainException('Không thể bắt đầu đăng ký mới cho email này. Vui lòng liên hệ hỗ trợ.');
            }
            $otp = (string) random_int(100000, 999999);
            $db->beginTransaction();
            $pendingId = $pending->createPending($name, $email, $phone === '' ? null : $phone, password_hash($password, PASSWORD_DEFAULT), $otp);
            (new OtpMailer())->sendRegistrationOtp($email, $name, $otp);
            $pending->recordSend($pendingId);
            $db->commit();
            $_SESSION['pending_registration_email'] = $email;
        } catch (Throwable $e) {
            if (isset($db) && $db instanceof PDO && $db->inTransaction()) $db->rollBack();
            error_log(sprintf('Registration failed [%s].', get_class($e)));
            flash('error', $e instanceof DomainException ? $e->getMessage() : 'Không thể gửi mã xác minh. Vui lòng thử lại.');
            redirect('/register');
        }
        flash('success', 'Mã xác minh đã được gửi đến email của bạn.');
        redirect('/register/verify');
    }
    public function resendRegistrationOtp(): void
    {
        verify_csrf();
        $email = $_SESSION['pending_registration_email'] ?? null;
        if (!is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) redirect('/register');
        try {
            $db = Database::connection();
            $pending = new RegistrationOtp($db);
            $otp = (string) random_int(100000, 999999);
            $db->beginTransaction();
            $record = $pending->issueResend($email, $otp);
            (new OtpMailer())->sendRegistrationOtp($email, (string) $record['full_name'], $otp);
            $pending->recordSend((int) $record['id']);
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
    public function verifyRegistration(): void
    {
        verify_csrf();
        $email = $_SESSION['pending_registration_email'] ?? null;
        $otp = trim((string) ($_POST['otp'] ?? ''));
        if (!is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL) || !preg_match('/^\\d{6}$/', $otp)) {
            flash('error', 'Mã xác minh không hợp lệ.');
            redirect('/register/verify');
        }
        $db = null;
        try {
            $db = Database::connection();
            $db->beginTransaction();
            $pending = new RegistrationOtp($db);
            $record = $pending->findByEmailForUpdate($email);
            if (!$record || $record['used_at'] !== null) throw new DomainException('Không còn quy trình đăng ký đang chờ xác minh.');
            if ($pending->isExpired((int) $record['id'])) throw new DomainException('Mã đã hết hạn. Vui lòng gửi lại mã mới.');
            if ((int) $record['attempts'] >= 5) throw new DomainException('Bạn đã nhập sai quá 5 lần. Vui lòng gửi lại mã mới.');
            if (!password_verify($otp, (string) $record['otp_hash'])) {
                $pending->recordFailedAttempt((int) $record['id']);
                $db->commit();
                $attemptsRemaining = max(0, 5 - ((int) $record['attempts'] + 1));
                flash('error', $attemptsRemaining === 0
                    ? 'Bạn đã nhập sai OTP quá 5 lần. Vui lòng yêu cầu mã mới.'
                    : 'Mã OTP không đúng. Bạn còn ' . $attemptsRemaining . '/5 lần nhập.');
                redirect('/register/verify');
            }
            $users = new User($db);
            if ($users->emailExists($email)) throw new DomainException('Email này đã được đăng ký.');
            $users->createFromPasswordHash((string) $record['full_name'], $email, (string) $record['password_hash'], $record['phone'] === null ? null : (string) $record['phone']);
            $pending->markUsed((int) $record['id']);
            $db->commit();
        } catch (Throwable $e) {
            if ($db instanceof PDO && $db->inTransaction()) $db->rollBack();
            error_log(sprintf('OTP verification failed [%s].', get_class($e)));
            flash('error', $e instanceof DomainException ? $e->getMessage() : 'Không thể xác minh mã. Vui lòng thử lại.');
            redirect('/register/verify');
        }
        unset($_SESSION['pending_registration_email']);
        regenerate_csrf_token();
        flash('success', 'Đăng ký thành công. Vui lòng đăng nhập.');
        redirect('/login');
    }
    public function logout(): void
    {
        verify_csrf();
        destroy_session();
        redirect('/');
    }
}
