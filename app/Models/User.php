<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/database.php';

final class User
{
    private PDO $db;
    public function __construct(PDO $db) { $this->db = $db; }
    public function findByEmail(string $email): ?array
    {
        $q = $this->db->prepare('SELECT u.*, r.name AS role FROM users u LEFT JOIN roles r ON r.id = u.role_id WHERE u.email = :email AND u.status = \'active\' LIMIT 1');
        $q->execute(['email' => $email]);
        return $q->fetch() ?: null;
    }
    public function create(string $name, string $email, string $password): bool
    {
        $role = $this->db->query("SELECT id FROM roles WHERE name IN ('customer','Customer') ORDER BY id LIMIT 1")->fetchColumn();
        if (!$role) throw new RuntimeException('Chưa cấu hình role customer trong database.');
        $q = $this->db->prepare('INSERT INTO users (role_id, full_name, email, password, status) VALUES (:role_id, :name, :email, :password, \'active\')');
        return $q->execute(['role_id' => $role, 'name' => $name, 'email' => $email, 'password' => password_hash($password, PASSWORD_DEFAULT)]);
    }
}
