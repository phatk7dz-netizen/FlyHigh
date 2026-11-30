<?php
declare(strict_types=1);

final class RoleMiddleware
{
    public static function handle(string ...$roles): void
    {
        if (empty($_SESSION['user']) || !in_array($_SESSION['user']['role'] ?? '', $roles, true)) {
            http_response_code(403); require __DIR__ . '/../Views/errors/403.php'; exit;
        }
    }
}
