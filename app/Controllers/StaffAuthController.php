<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/User.php';

function staff_auth_controller_show_login(): void
{
    $user = auth_middleware_current_user();
    if ($user && in_array(strtolower((string) $user['role']), ['staff', 'employee'], true)) {
        redirect('/staff/dashboard');
    }

    $email = (string) ($_SESSION['_old_staff_email'] ?? '');
    unset($_SESSION['_old_staff_email']);
    view('staff/login', ['email' => $email]);
}

function staff_auth_controller_login(): void
{
    verify_csrf();
    $email = input_text($_POST, 'email', false);
    $password = input_text($_POST, 'password', false);
    $_SESSION['_old_staff_email'] = $email;

    if (!valid_email($email)) {
        form_error('email', 'Nhập địa chỉ email hợp lệ và không có khoảng trắng.');
        redirect('/staff/login');
    }
    if ($password === '') {
        form_error('password', 'Vui lòng nhập mật khẩu.');
        redirect('/staff/login');
    }

    try {
        $user = user_find_active_by_email(db_connection(), $email);
    } catch (Throwable $exception) {
        error_log(sprintf('Staff login failed [%s]: %s', get_class($exception), $exception->getMessage()));
        flash('error', 'Không thể kết nối cơ sở dữ liệu. Vui lòng thử lại sau.');
        redirect('/staff/login');
    }

    if (!$user || !password_verify($password, (string) $user['password'])) {
        form_error('password', 'Email hoặc mật khẩu không chính xác.');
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

function staff_auth_controller_logout(): void
{
    verify_csrf();
    destroy_session();
    redirect('/staff/login');
}
