<?php
declare(strict_types=1);
require_once __DIR__ . '/../Models/User.php';

final class AuthController
{
    public function showLogin(): void { view('auth/login'); }
    public function showRegister(): void { view('auth/register'); }

    public function login(): void
    {
        verify_csrf();
        $user = (new User(Database::connection()))->findByEmail(input_text($_POST, 'email'));
        if (!$user || !password_verify(input_text($_POST, 'password', false), $user['password'])) {
            flash('error', 'Email hoặc mật khẩu không đúng.');
            redirect('/login?error=invalid');
        }
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => $user['id'], 'name' => $user['full_name'] ?? $user['name'] ?? '',
            'role' => strtolower((string)($user['role'] ?? 'customer')),
        ];
        $departure = $_SESSION['checkout_departure'] ?? '';
        unset($_SESSION['checkout_departure']);
        if (ctype_digit($departure)) {
            redirect('/departures/' . $departure . '/book');
        }
        $destination = match ($_SESSION['user']['role']) {
            'admin' => '/admin/dashboard',
            'staff', 'employee' => '/staff/dashboard',
            default => '/client/dashboard',
        };
        redirect($destination);
    }

    public function register(): void
    {
        verify_csrf();
        $name = input_text($_POST, 'name');
        $email = input_text($_POST, 'email');
        $password = input_text($_POST, 'password', false);
        if ($name === '' || !text_fits($name, 150) || !text_fits($email, 190)
            || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8 || strlen($password) > 72
            || str_contains($password, "\0")) {
            flash('error', 'Vui lòng kiểm tra họ tên, email và mật khẩu (từ 8 đến 72 byte).');
            redirect('/register?error=invalid');
        }
        try {
            (new User(Database::connection()))->create($name, $email, $password);
        } catch (PDOException $exception) {
            if ((int)($exception->errorInfo[1] ?? 0) !== 1062) {
                throw $exception;
            }
            flash('error', 'Email này đã được đăng ký.');
            redirect('/register?error=email_exists');
        }
        flash('success', 'Đã tạo tài khoản. Hãy đăng nhập để tiếp tục.');
        redirect('/login?registered=1');
    }

    public function logout(): void
    {
        verify_csrf();
        $_SESSION = [];
        session_destroy();
        redirect('/');
    }
}
