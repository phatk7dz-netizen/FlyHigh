<?php
declare(strict_types=1);
require_once __DIR__ . '/../Models/User.php';

function auth_middleware_current_user(): ?array
{
    $id = filter_var($_SESSION['user']['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false || $id === null) return null;

    try {
        $user = user_find_active_by_id(db_connection(), (int) $id);
    } catch (Throwable) {
        return null;
    }

    $role = strtolower((string) ($user['role'] ?? ''));
    $allowedRoles = [
        'admin' => ['admin'],
        'staff' => ['staff', 'employee'],
        'customer' => ['customer'],
    ];
    if (!$user || !in_array($role, $allowedRoles[FLYHIGH_PORTAL] ?? ['customer'], true)) {
        unset($_SESSION['user']);
        return null;
    }
    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'name' => (string) $user['full_name'],
        'role' => $role,
    ];
    return $user;
}

function auth_middleware_handle(): void
{
    if (auth_middleware_current_user() === null) {
        destroy_session();
        redirect('/login');
    }
}
