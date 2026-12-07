<?php
final class RoleMiddleware
{
    public static function handle(string ...$roles): void
    {
        if (empty($_SESSION['user']) || !in_array($_SESSION['user']['role'] ?? '', $roles, true)) {
            http_response_code(403);
            $pageTitle = 'Không có quyền truy cập';
            require __DIR__ . '/../Views/layouts/header.php';
            echo '<section class="section container"><h1>Không có quyền truy cập</h1><p>Tài khoản của bạn không được phép mở trang này.</p></section>';
            require __DIR__ . '/../Views/layouts/footer.php';
            exit;
        }
    }
}
