<?php
declare(strict_types=1);

function role_middleware_handle(string ...$roles): void
{
    $user = auth_middleware_current_user();
    if ($user === null) {
        destroy_session();
        redirect($roles === ['admin'] ? '/admin/login' : '/login');
    }

    $role = strtolower((string) $user['role']);
    if (!in_array($role, $roles, true)) {
        http_response_code(403); require __DIR__ . '/../Views/errors/403.php'; exit;
    }
}
