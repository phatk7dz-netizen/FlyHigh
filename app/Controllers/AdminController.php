<?php
final class AdminController
{
    public function index(): void { if (($_SESSION['user']['role'] ?? '') !== 'admin') { http_response_code(403); exit('Bạn không có quyền truy cập'); } require __DIR__ . '/../Views/admin/dashboard.php'; }
}
