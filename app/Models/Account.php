<?php
declare(strict_types=1);

function account_find(PDO $db, int $id): ?array
{
    $query = $db->prepare('SELECT full_name, email, phone, address, birth_date, gender, google_id FROM users WHERE id = ?');
    $query->execute([$id]);
    return $query->fetch() ?: null;
}

function account_update(PDO $db, int $id, string $name, string $phone, string $address, ?string $birthDate, ?string $gender): void
{
    $query = $db->prepare('UPDATE users SET full_name = ?, phone = ?, address = ?, birth_date = ?, gender = ? WHERE id = ?');
    $query->execute([$name, $phone, $address, $birthDate, $gender, $id]);
}
