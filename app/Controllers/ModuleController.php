<?php
declare(strict_types=1);
abstract class ModuleController
{
    public function index(): void { AuthMiddleware::handle(); view('modules/placeholder', ['module' => static::class]); }
}
