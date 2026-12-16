<?php
declare(strict_types=1);

require_once __DIR__ . '/User.php';

final class RegistrationOtp
{
    private const MAX_ATTEMPTS = 5;
    private const MAX_SENDS_PER_HOUR = 5;
    private const RESEND_DELAY_SECONDS = 60;
    private const OTP_LIFETIME_MINUTES = 10;

    public function __construct(private PDO $db) {}

    /** Reserve an email send without replacing an already usable OTP. */
    public function reserveNew(string $name, string $email, ?string $phone, string $passwordHash): array
    {
        $email = strtolower(trim($email));
        $this->db->beginTransaction();
        try {
            $find = $this->db->prepare(
                'SELECT id, resend_available_at, used_at FROM registration_otps WHERE email = ? FOR UPDATE'
            );
            $find->execute([$email]);
            $pending = $find->fetch();

            if (is_array($pending)) {
                $id = (int) $pending['id'];
                if ($pending['used_at'] !== null) throw new DomainException('otp_expired');
                $this->assertCanSend($id, (string) $pending['resend_available_at']);
                $this->db->prepare(
                    'UPDATE registration_otps SET resend_available_at = '
                    . 'DATE_ADD(UTC_TIMESTAMP(), INTERVAL ' . self::RESEND_DELAY_SECONDS . ' SECOND) WHERE id = ?'
                )->execute([$id]);
            } else {
                $placeholderHash = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
                if (!is_string($placeholderHash)) throw new RuntimeException('otp_hash_failed');
                $insert = $this->db->prepare(
                    'INSERT INTO registration_otps '
                    . '(full_name, email, phone, password_hash, otp_hash, expires_at, resend_available_at, attempts) '
                    . 'VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(), '
                    . 'DATE_ADD(UTC_TIMESTAMP(), INTERVAL ' . self::RESEND_DELAY_SECONDS . ' SECOND), '
                    . self::MAX_ATTEMPTS . ')'
                );
                $insert->execute([$name, $email, $phone, $passwordHash, $placeholderHash]);
                $id = (int) $this->db->lastInsertId();
            }

            $this->logSendAttempt($id);
            $reservedAt = $this->reservationTimestamp($id);
            $this->db->commit();
            return ['id' => $id, 'reserved_at' => $reservedAt];
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }

    /** Reserve a resend while leaving the previous OTP valid until delivery succeeds. */
    public function reserveResend(int $id): array
    {
        $this->db->beginTransaction();
        try {
            $find = $this->db->prepare('SELECT * FROM registration_otps WHERE id = ? FOR UPDATE');
            $find->execute([$id]);
            $pending = $find->fetch();
            if (!is_array($pending) || $pending['used_at'] !== null) throw new DomainException('otp_expired');

            $this->assertCanSend($id, (string) $pending['resend_available_at']);
            $this->db->prepare(
                'UPDATE registration_otps SET resend_available_at = '
                . 'DATE_ADD(UTC_TIMESTAMP(), INTERVAL ' . self::RESEND_DELAY_SECONDS . ' SECOND) WHERE id = ?'
            )->execute([$id]);
            $this->logSendAttempt($id);
            $reservedAt = $this->reservationTimestamp($id);
            $this->db->commit();

            $pending['resend_available_at'] = $reservedAt;
            $pending['reserved_at'] = $reservedAt;
            return $pending;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }

    public function activateNew(
        int $id,
        string $reservedAt,
        string $name,
        string $email,
        ?string $phone,
        string $passwordHash,
        string $otpHash,
    ): bool {
        return $this->activate($id, $reservedAt, $otpHash, [
            'name' => $name,
            'email' => strtolower(trim($email)),
            'phone' => $phone,
            'password_hash' => $passwordHash,
        ]);
    }

    public function activateResend(int $id, string $reservedAt, string $otpHash): bool
    {
        return $this->activate($id, $reservedAt, $otpHash, null);
    }

    public function pending(int $id): ?array
    {
        $query = $this->db->prepare(
            'SELECT id, email, expires_at, resend_available_at, attempts, used_at '
            . 'FROM registration_otps WHERE id = ? LIMIT 1'
        );
        $query->execute([$id]);
        return $query->fetch() ?: null;
    }

    public function findByEmail(string $email): ?array
    {
        $query = $this->db->prepare(
            'SELECT id, email, used_at, expires_at FROM registration_otps WHERE email = ? LIMIT 1'
        );
        $query->execute([strtolower(trim($email))]);
        return $query->fetch() ?: null;
    }

    /** @return string success|invalid|locked|expired|email_exists */
    public function verifyAndCreate(int $id, string $otp): string
    {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare('SELECT * FROM registration_otps WHERE id = ? FOR UPDATE');
            $query->execute([$id]);
            $pending = $query->fetch();
            if (!is_array($pending) || $pending['used_at'] !== null
                || $this->timestamp((string) $pending['expires_at']) <= time()
                || (int) $pending['attempts'] >= self::MAX_ATTEMPTS) {
                $this->db->commit();
                return 'expired';
            }

            if (!password_verify($otp, (string) $pending['otp_hash'])) {
                $attempts = (int) $pending['attempts'] + 1;
                $wrong = $this->db->prepare(
                    'UPDATE registration_otps SET attempts = ?, '
                    . 'expires_at = IF(? >= ?, UTC_TIMESTAMP(), expires_at) WHERE id = ?'
                );
                $wrong->execute([$attempts, $attempts, self::MAX_ATTEMPTS, $id]);
                $this->db->commit();
                return $attempts >= self::MAX_ATTEMPTS ? 'locked' : 'invalid';
            }

            try {
                User::registerVerified(
                    (string) $pending['full_name'],
                    (string) $pending['email'],
                    (string) $pending['password_hash'],
                );
            } catch (PDOException $exception) {
                if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) throw $exception;
                $this->db->prepare('DELETE FROM registration_otps WHERE id = ?')->execute([$id]);
                $this->db->commit();
                return 'email_exists';
            }

            $this->db->prepare('DELETE FROM registration_otps WHERE id = ?')->execute([$id]);
            $this->db->commit();
            return 'success';
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }

    private function activate(int $id, string $reservedAt, string $otpHash, ?array $registration): bool
    {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare(
                'SELECT resend_available_at, used_at FROM registration_otps WHERE id = ? FOR UPDATE'
            );
            $query->execute([$id]);
            $row = $query->fetch();
            if (!is_array($row) || $row['used_at'] !== null
                || (string) $row['resend_available_at'] !== $reservedAt) {
                $this->db->rollBack();
                return false;
            }

            if ($registration !== null) {
                $update = $this->db->prepare(
                    'UPDATE registration_otps SET full_name = ?, email = ?, phone = ?, password_hash = ?, '
                    . 'otp_hash = ?, expires_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL '
                    . self::OTP_LIFETIME_MINUTES . ' MINUTE), attempts = 0, used_at = NULL WHERE id = ?'
                );
                $update->execute([
                    $registration['name'], $registration['email'], $registration['phone'],
                    $registration['password_hash'], $otpHash, $id,
                ]);
            } else {
                $update = $this->db->prepare(
                    'UPDATE registration_otps SET otp_hash = ?, '
                    . 'expires_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL '
                    . self::OTP_LIFETIME_MINUTES . ' MINUTE), attempts = 0, used_at = NULL WHERE id = ?'
                );
                $update->execute([$otpHash, $id]);
            }

            $this->db->commit();
            return $update->rowCount() === 1;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }

    private function assertCanSend(int $id, string $resendAvailableAt): void
    {
        if ($this->timestamp($resendAvailableAt) > time()) throw new DomainException('otp_cooldown');
        $query = $this->db->prepare(
            'SELECT COUNT(*) FROM registration_otp_send_logs '
            . 'WHERE registration_otp_id = ? AND sent_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR)'
        );
        $query->execute([$id]);
        if ((int) $query->fetchColumn() >= self::MAX_SENDS_PER_HOUR) {
            throw new DomainException('otp_send_limit');
        }
    }

    private function logSendAttempt(int $id): void
    {
        $query = $this->db->prepare(
            'INSERT INTO registration_otp_send_logs (registration_otp_id, sent_at) VALUES (?, UTC_TIMESTAMP())'
        );
        $query->execute([$id]);
    }

    private function reservationTimestamp(int $id): string
    {
        $query = $this->db->prepare('SELECT resend_available_at FROM registration_otps WHERE id = ?');
        $query->execute([$id]);
        $value = $query->fetchColumn();
        if (!is_string($value)) throw new RuntimeException('otp_reservation_missing');
        return $value;
    }

    private function timestamp(string $value): int
    {
        $parsed = strtotime($value . ' UTC');
        return $parsed === false ? 0 : $parsed;
    }
}
