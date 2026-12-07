<?php
declare(strict_types=1);

final class Account
{
    public function __construct(private PDO $db) {}

    public function find(int $id): ?array
    {
        $query = $this->db->prepare('SELECT full_name, email, phone, birth_date, gender, address FROM users WHERE id = ?');
        $query->execute([$id]);
        return $query->fetch() ?: null;
    }

    public function update(int $id, string $name, string $phone, string $address, ?string $birthDate = null, ?string $gender = null): void
    {
        $query = $this->db->prepare('UPDATE users SET full_name = ?, phone = ?, address = ?, birth_date = ?, gender = ? WHERE id = ?');
        $query->execute([$name, $phone, $address, $birthDate ?: null, $gender ?: null, $id]);
    }
}
