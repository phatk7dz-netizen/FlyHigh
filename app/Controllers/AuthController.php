<?php
declare(strict_types=1);
require_once __DIR__ . '/../Models/User.php';

final class AuthController
{
    public function showLogin(): void { $this->view('auth/login'); }
    public function showRegister(): void { $this->view('auth/register'); }
    public function login(): void
    {
        $user = (new User(Database::connection()))->findByEmail(trim((string)($_POST['email'] ?? '')));
        if (!$user || !password_verify((string)($_POST['password'] ?? ''), (string)$user['password'])) { $this->redirect('/login?error=invalid'); }
        session_regenerate_id(true); $_SESSION['user'] = ['id' => $user['id'], 'name' => $user['name'], 'role' => $user['role'] ?? 'customer'];
        $this->redirect(($_SESSION['user']['role'] === 'admin') ? '/admin/dashboard' : '/tours');
    }
    public function register(): void
    {
        $name = trim((string)($_POST['name'] ?? '')); $email = trim((string)($_POST['email'] ?? '')); $password = (string)($_POST['password'] ?? '');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) $this->redirect('/register?error=invalid');
        (new User(Database::connection()))->create($name, $email, $password); $this->redirect('/login?registered=1');
    }
    public function logout(): void { $_SESSION = []; session_destroy(); $this->redirect('/'); }
    private function view(string $view): void { require __DIR__ . '/../Views/' . $view . '.php'; }
    private function redirect(string $url): never { header('Location: ' . $url); exit; }
}
