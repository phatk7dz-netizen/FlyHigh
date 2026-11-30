<?php
declare(strict_types=1);
final class AdminController { public function index(): void { RoleMiddleware::handle('admin'); view('admin/dashboard'); } }
