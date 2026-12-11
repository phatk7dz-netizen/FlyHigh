<?php
declare(strict_types=1);

final class StaffMiddleware
{
    public static function handle(?string $loginReturnPath = null): array
    {
        if (!headers_sent()) {
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('Expires: 0');
        }

        $user = AuthMiddleware::currentUser();
        $role = strtolower((string) ($user['role'] ?? ''));
        if ($loginReturnPath !== null && $user === null) {
            unset($_SESSION['user']);
            $_SESSION['staff_login_return'] = $loginReturnPath;
            redirect('/staff/login');
        }
        if ($user === null) {
            destroy_session();
            redirect('/staff/login');
        }

        if (!in_array($role, ['staff', 'employee'], true)) {
            http_response_code(403);
            require __DIR__ . '/../Views/errors/403.php';
            exit;
        }

        return $user;
    }
}
