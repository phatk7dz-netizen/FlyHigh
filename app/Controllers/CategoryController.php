<?php
declare(strict_types=1);

final class CategoryController extends ModuleController
{
    protected function module(): string { return 'categories'; }
    public function index(): void { $this->adminIndex(); }
    public function record(): void { $this->adminRecord(); }
    public function save(): void { $this->adminSave(); }
    public function delete(): void { $this->adminDelete(); }
    public function redirectToAdmin(): never { redirect('/admin/categories'); }
}
