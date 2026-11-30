<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/database.php';

final class User
{
    private PDO $db;
    public function __construct(PDO $db) { $this->db = $db; }
    public function findActiveByEmail(string $email): ?array
    {
        $q = $this->db->prepare('SELECT u.*, r.name AS role FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE u.email = :email AND u.status = \'active\' LIMIT 1');
        $q->execute(['email' => $email]);
        return $q->fetch() ?: null;
    }
    public function findActiveById(int $id): ?array
    {
        $q = $this->db->prepare('SELECT u.id, u.full_name, u.email, u.status, r.name AS role FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE u.id = :id AND u.status = \'active\' LIMIT 1');
        $q->execute(['id' => $id]);
        return $q->fetch() ?: null;
    }
    public function emailExists(string $email): bool
    {
        $q = $this->db->prepare('SELECT 1 FROM users WHERE email = :email LIMIT 1');
        $q->execute(['email' => $email]);
        return (bool) $q->fetchColumn();
    }
    public function create(string $name, string $email, string $password): bool
    {
        return $this->createFromPasswordHash($name, $email, password_hash($password, PASSWORD_DEFAULT));
    }
    public function createFromPasswordHash(string $name, string $email, string $passwordHash, ?string $phone = null): bool
    {
        $roleQuery = $this->db->prepare('SELECT id FROM roles WHERE name = :name LIMIT 1');
        $roleQuery->execute(['name' => 'customer']);
        $role = $roleQuery->fetchColumn();
        if (!$role) throw new RuntimeException('Chưa cấu hình role customer trong database.');
        $q = $this->db->prepare('INSERT INTO users (role_id, full_name, email, password, phone, status, email_verified_at) VALUES (:role_id, :name, :email, :password, :phone, \'active\', NOW())');
        return $q->execute(['role_id' => $role, 'name' => $name, 'email' => $email, 'password' => $passwordHash, 'phone' => $phone]);
    }
}
