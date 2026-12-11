<?php
declare(strict_types=1);

final class RoleMiddleware
{
    public static function handle(string ...$roles): void
    {
        $user = AuthMiddleware::currentUser();
        if ($user === null) {
            destroy_session();
            redirect($roles === ['admin'] ? '/admin/login' : '/login');
        }

        $role = strtolower((string) $user['role']);
        if (!in_array($role, $roles, true)) {
            http_response_code(403); require __DIR__ . '/../Views/errors/403.php'; exit;
        }
    }
}
