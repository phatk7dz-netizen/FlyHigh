<?php
declare(strict_types=1);
require_once __DIR__ . '/../Models/User.php';

final class AuthMiddleware
{
    public static function currentUser(): ?array
    {
        $id = filter_var($_SESSION['user']['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false || $id === null) return null;

        try {
            $user = (new User(Database::connection()))->findActiveById((int) $id);
        } catch (Throwable) {
            return null;
        }

        $role = strtolower((string) ($user['role'] ?? ''));
        $allowed = match (FLYHIGH_PORTAL) {
            'admin' => $role === 'admin',
            'staff' => in_array($role, ['staff', 'employee'], true),
            default => $role === 'customer',
        };
        if (!$user || !$allowed) {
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
    public static function handle(): void
    {
        if (self::currentUser() === null) {
            destroy_session();
            redirect('/login');
        }
    }
}
