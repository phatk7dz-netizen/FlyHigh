<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/database.php';

function user_find_active_by_email(PDO $db, string $email): ?array
{
    $q = $db->prepare('SELECT u.*, r.name AS role FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE u.email = :email AND u.status = \'active\' LIMIT 1');
    $q->execute(['email' => $email]);
    return $q->fetch() ?: null;
}

function user_find_by_email(PDO $db, string $email): ?array
{
    $q = $db->prepare('SELECT u.*, r.name AS role FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE u.email = :email LIMIT 1');
    $q->execute(['email' => $email]);
    return $q->fetch() ?: null;
}

function user_find_by_google_id(PDO $db, string $googleId): ?array
{
    $q = $db->prepare('SELECT u.*, r.name AS role FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE u.google_id = :google_id LIMIT 1');
    $q->execute(['google_id' => $googleId]);
    return $q->fetch() ?: null;
}

function user_find_for_google_link(PDO $db, int $id): ?array
{
    $q = $db->prepare('SELECT id, full_name, email, status, google_id, avatar_url FROM users WHERE id = :id LIMIT 1');
    $q->execute(['id' => $id]);
    return $q->fetch() ?: null;
}

function user_find_active_by_id(PDO $db, int $id): ?array
{
    $q = $db->prepare('SELECT u.id, u.full_name, u.email, u.status, r.name AS role FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE u.id = :id AND u.status = \'active\' LIMIT 1');
    $q->execute(['id' => $id]);
    return $q->fetch() ?: null;
}

function user_email_exists(PDO $db, string $email): bool
{
    $q = $db->prepare('SELECT 1 FROM users WHERE email = :email LIMIT 1');
    $q->execute(['email' => $email]);
    return (bool) $q->fetchColumn();
}

function user_create_from_password_hash(PDO $db, string $name, string $email, string $passwordHash, ?string $phone = null): bool
{
    $roleQuery = $db->prepare('SELECT id FROM roles WHERE name = :name LIMIT 1');
    $roleQuery->execute(['name' => 'customer']);
    $role = $roleQuery->fetchColumn();
    if (!$role) throw new RuntimeException('Chưa cấu hình role customer trong database.');
    $q = $db->prepare('INSERT INTO users (role_id, full_name, email, password, phone, status, email_verified_at) VALUES (:role_id, :name, :email, :password, :phone, \'active\', NOW())');
    return $q->execute(['role_id' => $role, 'name' => $name, 'email' => $email, 'password' => $passwordHash, 'phone' => $phone]);
}

function user_create_google_customer(PDO $db, string $name, string $email, string $googleId, ?string $avatarUrl, bool $emailVerified): bool
{
    if (!$emailVerified) throw new DomainException('Google email must be verified before account creation.');

    $roleQuery = $db->prepare('SELECT id FROM roles WHERE name = :name LIMIT 1');
    $roleQuery->execute(['name' => 'customer']);
    $role = $roleQuery->fetchColumn();
    if (!$role) throw new RuntimeException('Customer role is missing from the database.');

    $q = $db->prepare('INSERT INTO users (role_id, full_name, email, password, google_id, avatar_url, status, email_verified_at) VALUES (:role_id, :name, :email, NULL, :google_id, :avatar_url, \'active\', CASE WHEN :email_verified = 1 THEN NOW() ELSE NULL END)');
    return $q->execute([
        'role_id' => $role,
        'name' => $name,
        'email' => $email,
        'google_id' => $googleId,
        'avatar_url' => $avatarUrl,
        'email_verified' => 1,
    ]);
}

function user_link_google_id(PDO $db, int $userId, string $googleId, ?string $avatarUrl): bool
{
    $q = $db->prepare('UPDATE users SET google_id = :google_id, avatar_url = :avatar_url, updated_at = NOW() WHERE id = :id AND status = \'active\' AND google_id IS NULL');
    $q->execute(['google_id' => $googleId, 'avatar_url' => $avatarUrl, 'id' => $userId]);
    return $q->rowCount() === 1;
}
