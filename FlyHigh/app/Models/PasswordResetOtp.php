<?php
declare(strict_types=1);

final class PasswordResetOtp
{
    private const MAX_ATTEMPTS = 5;
    private const MAX_SENDS_PER_HOUR = 5;
    private const MAX_SENDS_PER_IP_PER_HOUR = 30;
    private const RESEND_DELAY_SECONDS = 60;
    private const OTP_LIFETIME_MINUTES = 10;
    private const RESET_TOKEN_LIFETIME_MINUTES = 10;

    public function __construct(private PDO $db) {}

    /** Return only the delivery address for an active, verified password account. */
    public function eligibleAccount(int $userId): ?array
    {
        $query = $this->db->prepare(
            "SELECT id, email FROM users WHERE id = ? AND status = 'active' "
            . 'AND email_verified_at IS NOT NULL AND password IS NOT NULL AND password <> ? LIMIT 1'
        );
        $query->execute([$userId, '']);
        $row = $query->fetch();
        return is_array($row) ? ['id' => (int) $row['id'], 'email' => (string) $row['email']] : null;
    }

    /** Reserve an email attempt without replacing a still-usable OTP or reset token. */
    public function reserveSend(int $userId, string $remoteIp): array
    {
        $ipAddress = @inet_pton($remoteIp);
        if (!is_string($ipAddress) || strlen($ipAddress) > 16) {
            throw new DomainException('reset_rate_limited');
        }

        $placeholderHash = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
        if (!is_string($placeholderHash)) throw new RuntimeException('reset_otp_hash_failed');

        $this->db->beginTransaction();
        try {
            $insert = $this->db->prepare(
                'INSERT INTO password_reset_otps '
                . '(user_id, otp_hash, expires_at, resend_available_at, attempts, otp_used_at) '
                . 'VALUES (?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP(), ' . self::MAX_ATTEMPTS . ', UTC_TIMESTAMP()) '
                . 'ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)'
            );
            $insert->execute([$userId, $placeholderHash]);
            $id = (int) $this->db->lastInsertId();

            $find = $this->db->prepare(
                'SELECT id, resend_available_at, TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), resend_available_at) AS cooldown '
                . 'FROM password_reset_otps WHERE id = ? FOR UPDATE'
            );
            $find->execute([$id]);
            $row = $find->fetch();
            if (!is_array($row)) throw new RuntimeException('reset_otp_reservation_missing');
            if ((int) $row['cooldown'] > 0) throw new DomainException('reset_cooldown');

            $userCount = $this->db->prepare(
                'SELECT COUNT(*) FROM password_reset_otp_send_logs '
                . 'WHERE user_id = ? AND sent_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR)'
            );
            $userCount->execute([$userId]);
            if ((int) $userCount->fetchColumn() >= self::MAX_SENDS_PER_HOUR) {
                throw new DomainException('reset_rate_limited');
            }

            $ipCount = $this->db->prepare(
                'SELECT COUNT(*) FROM password_reset_otp_send_logs '
                . 'WHERE ip_address = ? AND sent_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 HOUR)'
            );
            $ipCount->execute([$ipAddress]);
            if ((int) $ipCount->fetchColumn() >= self::MAX_SENDS_PER_IP_PER_HOUR) {
                throw new DomainException('reset_rate_limited');
            }

            $this->db->prepare(
                'UPDATE password_reset_otps SET resend_available_at = '
                . 'DATE_ADD(UTC_TIMESTAMP(), INTERVAL ' . self::RESEND_DELAY_SECONDS . ' SECOND) WHERE id = ?'
            )->execute([$id]);
            $this->db->prepare(
                'INSERT INTO password_reset_otp_send_logs (user_id, ip_address, sent_at) '
                . 'VALUES (?, ?, UTC_TIMESTAMP())'
            )->execute([$userId, $ipAddress]);

            $timestamp = $this->db->prepare('SELECT resend_available_at FROM password_reset_otps WHERE id = ?');
            $timestamp->execute([$id]);
            $reservedAt = $timestamp->fetchColumn();
            if (!is_string($reservedAt)) throw new RuntimeException('reset_otp_reservation_missing');

            $this->db->commit();
            return ['id' => $id, 'reserved_at' => $reservedAt];
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }

    /** Activate a newly mailed OTP; this invalidates older OTP and reset tokens only after delivery. */
    public function activateOtp(int $userId, int $id, string $reservedAt, string $otpHash): bool
    {
        $this->db->beginTransaction();
        try {
            $find = $this->db->prepare(
                'SELECT resend_available_at FROM password_reset_otps WHERE id = ? AND user_id = ? FOR UPDATE'
            );
            $find->execute([$id, $userId]);
            $row = $find->fetch();
            if (!is_array($row) || (string) $row['resend_available_at'] !== $reservedAt) {
                $this->db->rollBack();
                return false;
            }

            $update = $this->db->prepare(
                'UPDATE password_reset_otps SET otp_hash = ?, '
                . 'expires_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL ' . self::OTP_LIFETIME_MINUTES . ' MINUTE), '
                . 'attempts = 0, otp_used_at = NULL, reset_token_hash = NULL, reset_session_hash = NULL, '
                . 'reset_expires_at = NULL, completed_at = NULL WHERE id = ? AND user_id = ?'
            );
            $update->execute([$otpHash, $id, $userId]);
            $this->db->commit();
            return $update->rowCount() === 1;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }

    /** @return string success|invalid|locked|expired */
    public function verifyAndIssueToken(
        int $userId,
        string $otp,
        string $tokenHash,
        string $sessionHash,
    ): string {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare(
                'SELECT r.id, r.otp_hash, r.expires_at, r.attempts, r.otp_used_at, r.completed_at, '
                . 'u.status, u.email_verified_at, u.password '
                . 'FROM password_reset_otps r JOIN users u ON u.id = r.user_id '
                . 'WHERE r.user_id = ? FOR UPDATE'
            );
            $query->execute([$userId]);
            $row = $query->fetch();
            if (!$this->eligibleRow($row) || $row['otp_used_at'] !== null || $row['completed_at'] !== null
                || $this->timestamp((string) $row['expires_at']) <= time()
                || (int) $row['attempts'] >= self::MAX_ATTEMPTS) {
                $this->db->commit();
                return 'expired';
            }

            if (!preg_match('/^[0-9]{6}$/D', $otp) || !password_verify($otp, (string) $row['otp_hash'])) {
                $attempts = (int) $row['attempts'] + 1;
                $wrong = $this->db->prepare(
                    'UPDATE password_reset_otps SET attempts = ?, '
                    . 'otp_used_at = IF(? >= ?, UTC_TIMESTAMP(), otp_used_at) WHERE id = ?'
                );
                $wrong->execute([$attempts, $attempts, self::MAX_ATTEMPTS, (int) $row['id']]);
                $this->db->commit();
                return $attempts >= self::MAX_ATTEMPTS ? 'locked' : 'invalid';
            }

            $update = $this->db->prepare(
                'UPDATE password_reset_otps SET otp_used_at = UTC_TIMESTAMP(), reset_token_hash = ?, '
                . 'reset_session_hash = ?, reset_expires_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL '
                . self::RESET_TOKEN_LIFETIME_MINUTES . ' MINUTE), completed_at = NULL WHERE id = ?'
            );
            $update->execute([$tokenHash, $sessionHash, (int) $row['id']]);
            $this->db->commit();
            return 'success';
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }

    public function validResetSession(int $userId, string $tokenHash, string $sessionHash): bool
    {
        $query = $this->db->prepare(
            'SELECT r.reset_token_hash, r.reset_session_hash, r.reset_expires_at, r.completed_at, '
            . 'u.status, u.email_verified_at, u.password '
            . 'FROM password_reset_otps r JOIN users u ON u.id = r.user_id WHERE r.user_id = ? LIMIT 1'
        );
        $query->execute([$userId]);
        $row = $query->fetch();
        return $this->validResetRow($row, $tokenHash, $sessionHash);
    }

    public function completeReset(int $userId, string $tokenHash, string $sessionHash, string $passwordHash): bool
    {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare(
                'SELECT r.reset_token_hash, r.reset_session_hash, r.reset_expires_at, r.completed_at, '
                . 'u.status, u.email_verified_at, u.password '
                . 'FROM password_reset_otps r JOIN users u ON u.id = r.user_id '
                . 'WHERE r.user_id = ? FOR UPDATE'
            );
            $query->execute([$userId]);
            $row = $query->fetch();
            if (!$this->validResetRow($row, $tokenHash, $sessionHash)) {
                $this->db->rollBack();
                return false;
            }

            $userUpdate = $this->db->prepare(
                "UPDATE users SET password = ? WHERE id = ? AND status = 'active' "
                . "AND email_verified_at IS NOT NULL AND password IS NOT NULL AND password <> ''"
            );
            $userUpdate->execute([$passwordHash, $userId]);
            if ($userUpdate->rowCount() !== 1) {
                $this->db->rollBack();
                return false;
            }

            $this->db->prepare(
                'UPDATE password_reset_otps SET reset_token_hash = NULL, reset_session_hash = NULL, '
                . 'reset_expires_at = NULL, completed_at = UTC_TIMESTAMP() WHERE user_id = ?'
            )->execute([$userId]);
            $this->db->commit();
            return true;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }

    private function eligibleRow(mixed $row): bool
    {
        return is_array($row) && $row['status'] === 'active'
            && $row['email_verified_at'] !== null && is_string($row['password'])
            && $row['password'] !== '';
    }

    private function validResetRow(mixed $row, string $tokenHash, string $sessionHash): bool
    {
        if (!$this->eligibleRow($row) || $row['completed_at'] !== null
            || !is_string($row['reset_token_hash']) || !is_string($row['reset_session_hash'])
            || !is_string($row['reset_expires_at'])
            || $this->timestamp($row['reset_expires_at']) <= time()) {
            return false;
        }

        return hash_equals($row['reset_token_hash'], $tokenHash)
            && hash_equals($row['reset_session_hash'], $sessionHash);
    }

    private function timestamp(string $value): int
    {
        $parsed = strtotime($value . ' UTC');
        return $parsed === false ? 0 : $parsed;
    }
}
