<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/User.php';

final class StaffAuthController
{
    public function showLogin(): void
    {
        $user = AuthMiddleware::currentUser();
        if ($user && in_array(strtolower((string) $user['role']), ['staff', 'employee'], true)) {
            redirect('/staff/dashboard');
        }

        $email = (string) ($_SESSION['_old_staff_email'] ?? '');
        unset($_SESSION['_old_staff_email']);
        view('staff/login', ['email' => $email]);
    }

    public function login(): void
    {
        verify_csrf();
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $_SESSION['_old_staff_email'] = $email;

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            flash('error', 'Email hoặc mật khẩu không hợp lệ.');
            redirect('/staff/login');
        }

        try {
            $user = (new User(Database::connection()))->findActiveByEmail($email);
        } catch (Throwable $exception) {
            error_log(sprintf('Staff login failed [%s]: %s', get_class($exception), $exception->getMessage()));
            flash('error', 'Không thể kết nối cơ sở dữ liệu. Vui lòng thử lại sau.');
            redirect('/staff/login');
        }

        if (!$user || !password_verify($password, (string) $user['password'])) {
            flash('error', 'Email hoặc mật khẩu không chính xác.');
            redirect('/staff/login');
        }

        $role = strtolower((string) $user['role']);
        if (!in_array($role, ['staff', 'employee'], true)) {
            flash('error', 'Tài khoản này không có quyền truy cập khu vực nhân viên.');
            redirect('/staff/login');
        }

        session_regenerate_id(true);
        regenerate_csrf_token();
        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'name' => (string) $user['full_name'],
            'role' => $role,
        ];
        $returnPath = $_SESSION['staff_login_return'] ?? null;
        unset($_SESSION['staff_login_return']);
        unset($_SESSION['_old_staff_email']);
        if (is_string($returnPath) && preg_match('~^/staff/bookings(?:/[1-9][0-9]*)?$~D', $returnPath)) {
            redirect($returnPath);
        }
        redirect('/staff/dashboard');
    }

    public function logout(): void
    {
        verify_csrf();
        destroy_session();
        redirect('/staff/login');
    }
}
