<?php
declare(strict_types=1);

function password_reset_otp_find_eligible_user_for_update(PDO $db, string $email): ?array
{
    $q = $db->prepare(
        "SELECT u.id, u.full_name, u.email FROM users u
         WHERE u.email = :email AND u.status = 'active'
           AND u.role_id IN (SELECT id FROM roles WHERE name = 'customer')
           AND u.email_verified_at IS NOT NULL
           AND ((u.password IS NOT NULL AND u.password <> '')
                OR (u.google_id IS NOT NULL AND u.google_id <> ''))
         LIMIT 1 FOR UPDATE"
    );
    $q->execute(['email' => $email]);
    return $q->fetch() ?: null;
}

/**
 * Prepare a new six-digit challenge. Returns false for cooldown/quota limits.
 * Caller sends the email and records the send before committing the transaction.
 */

function password_reset_otp_prepare_otp(PDO $db, int $userId, string $otp, string $ipAddress): bool
{
    password_reset_otp_require_transaction($db);
    $db->exec('DELETE FROM password_reset_otp_send_logs WHERE sent_at <= DATE_SUB(NOW(), INTERVAL 15 MINUTE)');
    $current = password_reset_otp_find_by_user_id_for_update($db, $userId);
    if ($current && (bool) $current['cooldown_active']) return false;

    $limits = password_reset_otp_send_counts($db, $userId, $ipAddress);
    if ($limits['user'] >= 5 || $limits['ip'] >= 5) return false;

    $q = $db->prepare(
        'INSERT INTO password_reset_otps
            (user_id, otp_hash, expires_at, resend_available_at, attempts,
             otp_used_at, reset_token_hash, reset_session_hash, reset_expires_at, completed_at)
         VALUES (:user_id, :otp_hash, DATE_ADD(NOW(), INTERVAL 5 MINUTE),
                 DATE_ADD(NOW(), INTERVAL 60 SECOND), 0, NULL, NULL, NULL, NULL, NULL)
         ON DUPLICATE KEY UPDATE
            otp_hash = VALUES(otp_hash),
            expires_at = VALUES(expires_at),
            resend_available_at = VALUES(resend_available_at),
            attempts = 0,
            otp_used_at = NULL,
            reset_token_hash = NULL,
            reset_session_hash = NULL,
            reset_expires_at = NULL,
            completed_at = NULL'
    );
    $q->execute(['user_id' => $userId, 'otp_hash' => password_hash($otp, PASSWORD_DEFAULT)]);
    return true;
}

function password_reset_otp_record_send(PDO $db, int $userId, string $ipAddress): void
{
    password_reset_otp_require_transaction($db);
    $q = $db->prepare(
        'INSERT INTO password_reset_otp_send_logs (user_id, ip_address, sent_at)
         VALUES (:user_id, INET6_ATON(:ip_address), NOW())'
    );
    $q->execute(['user_id' => $userId, 'ip_address' => $ipAddress]);
}

function password_reset_otp_find_by_user_id_for_update(PDO $db, int $userId): ?array
{
    password_reset_otp_require_transaction($db);
    $q = $db->prepare(
        'SELECT *, resend_available_at > NOW() AS cooldown_active,
                expires_at <= NOW() AS otp_expired,
                reset_expires_at > NOW() AS reset_token_active
         FROM password_reset_otps WHERE user_id = :user_id LIMIT 1 FOR UPDATE'
    );
    $q->execute(['user_id' => $userId]);
    return $q->fetch() ?: null;
}

function password_reset_otp_record_failed_attempt(PDO $db, int $userId): void
{
    password_reset_otp_require_transaction($db);
    $q = $db->prepare(
        'UPDATE password_reset_otps SET attempts = LEAST(attempts + 1, 5)
         WHERE user_id = :user_id AND otp_used_at IS NULL AND completed_at IS NULL'
    );
    $q->execute(['user_id' => $userId]);
}

function password_reset_otp_verify_otp_for_reset(PDO $db, int $userId, string $otp): string
{
    password_reset_otp_require_transaction($db);
    $record = password_reset_otp_find_by_user_id_for_update($db, $userId);
    if (!$record || $record['completed_at'] !== null || $record['otp_used_at'] !== null) return 'unavailable';
    if ((bool) $record['otp_expired']) return 'expired';
    if ((int) $record['attempts'] >= 5) return 'locked';

    if (!password_verify($otp, (string) $record['otp_hash'])) {
        password_reset_otp_record_failed_attempt($db, $userId);
        return 'invalid';
    }

    return 'matched';
}

function password_reset_otp_issue_reset_authorization(PDO $db, int $userId, string $tokenHash, string $sessionHash): bool
{
    password_reset_otp_require_transaction($db);
    $q = $db->prepare(
        'UPDATE password_reset_otps
         SET otp_used_at = NOW(), reset_token_hash = :token_hash,
             reset_session_hash = :session_hash,
             reset_expires_at = DATE_ADD(NOW(), INTERVAL 10 MINUTE)
         WHERE user_id = :user_id AND otp_used_at IS NULL AND completed_at IS NULL
           AND attempts < 5 AND expires_at > NOW()'
    );
    $q->execute(['token_hash' => $tokenHash, 'session_hash' => $sessionHash, 'user_id' => $userId]);
    return $q->rowCount() === 1;
}

function password_reset_otp_is_authorization_valid(PDO $db, int $userId, string $token, string $sessionId): bool
{
    $q = $db->prepare(
        'SELECT reset_token_hash, reset_session_hash, reset_expires_at > NOW() AS active,
                completed_at
         FROM password_reset_otps WHERE user_id = :user_id LIMIT 1'
    );
    $q->execute(['user_id' => $userId]);
    $record = $q->fetch();
    if (!$record || $record['completed_at'] !== null || !(bool) $record['active']) return false;
    return is_string($record['reset_token_hash'])
        && is_string($record['reset_session_hash'])
        && hash_equals($record['reset_token_hash'], hash('sha256', $token))
        && hash_equals($record['reset_session_hash'], hash('sha256', $sessionId));
}

function password_reset_otp_complete_password_reset(PDO $db,
    int $userId,
    string $passwordHash,
    string $token,
    string $sessionId
): bool {
    password_reset_otp_require_transaction($db);
    $record = password_reset_otp_find_by_user_id_for_update($db, $userId);
    if (!$record || $record['completed_at'] !== null || !(bool) $record['reset_token_active']) return false;
    if (!is_string($record['reset_token_hash']) || !is_string($record['reset_session_hash'])) return false;
    if (!hash_equals($record['reset_token_hash'], hash('sha256', $token))
        || !hash_equals($record['reset_session_hash'], hash('sha256', $sessionId))) return false;

    $user = $db->prepare(
        "UPDATE users SET password = :password, updated_at = NOW()
         WHERE id = :user_id AND status = 'active' AND email_verified_at IS NOT NULL
           AND role_id IN (SELECT id FROM roles WHERE name = 'customer')
           AND ((password IS NOT NULL AND password <> '')
                OR (google_id IS NOT NULL AND google_id <> ''))"
    );
    $user->execute(['password' => $passwordHash, 'user_id' => $userId]);
    if ($user->rowCount() !== 1) return false;

    $finish = $db->prepare(
        'UPDATE password_reset_otps
         SET completed_at = NOW(), reset_token_hash = NULL,
             reset_session_hash = NULL, reset_expires_at = NULL
         WHERE user_id = :user_id AND completed_at IS NULL'
    );
    $finish->execute(['user_id' => $userId]);
    return $finish->rowCount() === 1;
}

function password_reset_otp_send_counts(PDO $db, int $userId, string $ipAddress): array
{
    $q = $db->prepare(
        'SELECT
            (SELECT COUNT(*) FROM password_reset_otp_send_logs
             WHERE user_id = :user_id AND sent_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)) AS user_count,
            (SELECT COUNT(*) FROM password_reset_otp_send_logs
             WHERE ip_address = INET6_ATON(:ip_address)
               AND sent_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)) AS ip_count'
    );
    $q->execute(['user_id' => $userId, 'ip_address' => $ipAddress]);
    $counts = $q->fetch() ?: ['user_count' => 0, 'ip_count' => 0];
    return ['user' => (int) $counts['user_count'], 'ip' => (int) $counts['ip_count']];
}

function password_reset_otp_require_transaction(PDO $db): void
{
    if (!$db->inTransaction()) {
        throw new LogicException('Password reset OTP writes require an active transaction.');
    }
}
