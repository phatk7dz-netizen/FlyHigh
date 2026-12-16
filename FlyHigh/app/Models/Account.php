<?php
declare(strict_types=1);

final class Account
{
    public function __construct(private PDO $db) {}

    public function find(int $id): ?array
    {
        $googleColumn = $this->db->prepare(
            "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'google_id'"
        );
        $googleColumn->execute();
        $hasGoogleColumn = (int) $googleColumn->fetchColumn() === 1;
        $query = $this->db->prepare(
            'SELECT full_name, email, phone, birth_date, gender, address'
            . ($hasGoogleColumn ? ', google_id' : ', NULL AS google_id')
            . ' FROM users WHERE id = ?'
        );
        $query->execute([$id]);
        $account = $query->fetch() ?: null;
        if ($account !== null) $account['google_oauth_available'] = $hasGoogleColumn;
        return $account;
    }

    public function update(int $id, string $name, string $phone, string $address, ?string $birthDate = null, ?string $gender = null): void
    {
        $query = $this->db->prepare('UPDATE users SET full_name = ?, phone = ?, address = ?, birth_date = ?, gender = ? WHERE id = ?');
        $query->execute([$name, $phone, $address, $birthDate ?: null, $gender ?: null, $id]);
    }
}
