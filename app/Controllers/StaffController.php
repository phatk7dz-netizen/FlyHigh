<?php
declare(strict_types=1);

final class StaffController
{
    public function index(): void { RoleMiddleware::handle('staff', 'employee'); view('staff/dashboard'); }
}
