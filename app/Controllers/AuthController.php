<?php
declare(strict_types=1);
require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/../Models/RegistrationOtp.php';
require_once __DIR__ . '/../Services/OtpMailer.php';
final class AuthController
{
    public function showLogin(): void { view('auth/login'); }
    public function showRegister(): void { view('auth/register'); }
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
        if (!$user || !is_string($user['password']) || !password_verify($password, $user['password'])) {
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
        if ($name === '' || strlen($name) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190 || strlen($password) < 8 || strlen($phone) > 30) {
            flash('error', 'Thông tin đăng ký không hợp lệ. Mật khẩu cần ít nhất 8 ký tự.');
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
