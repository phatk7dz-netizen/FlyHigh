<?php
declare(strict_types=1);

final class RegistrationOtp
{
    public function __construct(private PDO $db) {}

    public function issue(string $name, string $email, ?string $phone, string $passwordHash, string $otp): void
    {
        $existing = $this->findByEmail($email);
        if ($existing) {
            $cooldown = $this->db->prepare('SELECT resend_available_at > NOW() FROM registration_otps WHERE id = :id');
            $cooldown->execute(['id' => $existing['id']]);
            if ((bool) $cooldown->fetchColumn()) throw new DomainException('Vui lòng chờ trước khi gửi lại mã.');
        }

        $params = [
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'password_hash' => $passwordHash,
            'otp_hash' => password_hash($otp, PASSWORD_DEFAULT),
        ];
        if ($existing) {
            $q = $this->db->prepare('UPDATE registration_otps SET full_name = :name, phone = :phone, password_hash = :password_hash, otp_hash = :otp_hash, expires_at = DATE_ADD(NOW(), INTERVAL 5 MINUTE), resend_available_at = DATE_ADD(NOW(), INTERVAL 60 SECOND), attempts = 0, used_at = NULL WHERE email = :email');
        } else {
            $q = $this->db->prepare('INSERT INTO registration_otps (full_name, email, phone, password_hash, otp_hash, expires_at, resend_available_at) VALUES (:name, :email, :phone, :password_hash, :otp_hash, DATE_ADD(NOW(), INTERVAL 5 MINUTE), DATE_ADD(NOW(), INTERVAL 60 SECOND))');
        }
        $q->execute($params);
    }

    public function findByEmail(string $email): ?array
    {
        $q = $this->db->prepare('SELECT * FROM registration_otps WHERE email = :email LIMIT 1');
        $q->execute(['email' => $email]);
        return $q->fetch() ?: null;
    }

    public function findByEmailForUpdate(string $email): ?array
    {
        $q = $this->db->prepare('SELECT * FROM registration_otps WHERE email = :email LIMIT 1 FOR UPDATE');
        $q->execute(['email' => $email]);
        return $q->fetch() ?: null;
    }

    public function recordFailedAttempt(int $id): void
    {
        $q = $this->db->prepare('UPDATE registration_otps SET attempts = attempts + 1 WHERE id = :id');
        $q->execute(['id' => $id]);
    }

    public function markUsed(int $id): void
    {
        $q = $this->db->prepare('UPDATE registration_otps SET used_at = NOW() WHERE id = :id');
        $q->execute(['id' => $id]);
    }

    public function isExpired(int $id): bool
    {
        $q = $this->db->prepare('SELECT expires_at <= NOW() FROM registration_otps WHERE id = :id');
        $q->execute(['id' => $id]);
        return (bool) $q->fetchColumn();
    }

    public function remove(string $email): void
    {
        $q = $this->db->prepare('DELETE FROM registration_otps WHERE email = :email');
        $q->execute(['email' => $email]);
    }
}
