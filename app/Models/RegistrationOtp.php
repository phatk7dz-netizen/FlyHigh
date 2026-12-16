<?php
declare(strict_types=1);

function registration_otp_create_pending(PDO $db, string $name, string $email, ?string $phone, string $passwordHash, string $otp): int
{
    registration_otp_require_transaction($db);
    $q = $db->prepare('INSERT INTO registration_otps (full_name, email, phone, password_hash, otp_hash, expires_at, resend_available_at) VALUES (:name, :email, :phone, :password_hash, :otp_hash, DATE_ADD(NOW(), INTERVAL 5 MINUTE), DATE_ADD(NOW(), INTERVAL 60 SECOND))');
    $q->execute([
        'name' => $name,
        'email' => $email,
        'phone' => $phone,
        'password_hash' => $passwordHash,
        'otp_hash' => password_hash($otp, PASSWORD_DEFAULT),
    ]);
    return (int) $db->lastInsertId();
}

/** The caller must hold the row lock obtained from findByEmailForUpdate(). */

function registration_otp_issue_resend(PDO $db, array $record, string $otp): void
{
    registration_otp_require_transaction($db);
    if ($record['used_at'] !== null) {
        throw new DomainException('Không còn quy trình đăng ký đang chờ xác minh. Vui lòng đăng ký lại.');
    }

    $prune = $db->prepare('DELETE FROM registration_otp_send_logs WHERE registration_otp_id = :id AND sent_at <= DATE_SUB(NOW(), INTERVAL 15 MINUTE)');
    $prune->execute(['id' => (int) $record['id']]);
    $wait = registration_otp_resend_wait_details($db, (int) $record['id']);
    if ($wait['seconds'] > 0) {
        if ($wait['rate_limited']) {
            throw new DomainException('Bạn đã gửi tối đa 5 mã trong 15 phút. Vui lòng thử lại sau ' . $wait['seconds'] . ' giây.');
        }
        throw new DomainException('Vui lòng chờ ' . $wait['seconds'] . ' giây trước khi gửi lại mã.');
    }

    $q = $db->prepare('UPDATE registration_otps SET otp_hash = :otp_hash, expires_at = DATE_ADD(NOW(), INTERVAL 5 MINUTE), resend_available_at = DATE_ADD(NOW(), INTERVAL 60 SECOND), attempts = 0 WHERE id = :id AND used_at IS NULL');
    $q->execute(['otp_hash' => password_hash($otp, PASSWORD_DEFAULT), 'id' => (int) $record['id']]);
    if ($q->rowCount() !== 1) {
        throw new DomainException('Không thể cấp mã mới. Vui lòng thử lại.');
    }
}

function registration_otp_update_pending_details(PDO $db, int $id, string $name, ?string $phone, string $passwordHash): void
{
    registration_otp_require_transaction($db);
    $query = $db->prepare('UPDATE registration_otps SET full_name = ?, phone = ?, password_hash = ? WHERE id = ? AND used_at IS NULL');
    $query->execute([$name, $phone, $passwordHash, $id]);
}

/** Record only after SMTP accepted the message; caller commits this with the OTP update. */

function registration_otp_record_send(PDO $db, int $id): void
{
    registration_otp_require_transaction($db);
    $q = $db->prepare('INSERT INTO registration_otp_send_logs (registration_otp_id, sent_at) VALUES (:id, NOW())');
    $q->execute(['id' => $id]);
}

function registration_otp_find_by_email(PDO $db, string $email): ?array
{
    $q = $db->prepare('SELECT * FROM registration_otps WHERE email = :email LIMIT 1');
    $q->execute(['email' => $email]);
    return $q->fetch() ?: null;
}

function registration_otp_find_by_email_for_update(PDO $db, string $email): ?array
{
    $q = $db->prepare('SELECT * FROM registration_otps WHERE email = :email LIMIT 1 FOR UPDATE');
    $q->execute(['email' => $email]);
    return $q->fetch() ?: null;
}

function registration_otp_record_failed_attempt(PDO $db, int $id): void
{
    $q = $db->prepare('UPDATE registration_otps SET attempts = LEAST(attempts + 1, 5) WHERE id = :id AND used_at IS NULL');
    $q->execute(['id' => $id]);
}

function registration_otp_mark_used(PDO $db, int $id): void
{
    $q = $db->prepare('UPDATE registration_otps SET used_at = NOW() WHERE id = :id');
    $q->execute(['id' => $id]);
}

function registration_otp_is_expired(PDO $db, int $id): bool
{
    $q = $db->prepare('SELECT expires_at <= NOW() FROM registration_otps WHERE id = :id');
    $q->execute(['id' => $id]);
    return (bool) $q->fetchColumn();
}

function registration_otp_resend_wait_seconds(PDO $db, int $id): int
{
    return registration_otp_resend_wait_details($db, $id)['seconds'];
}

function registration_otp_resend_wait_details(PDO $db, int $id): array
{
    $q = $db->prepare(
        'SELECT GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), r.resend_available_at)) AS cooldown_seconds,
                COUNT(s.id) AS recent_sends,
                CASE WHEN COUNT(s.id) >= 5
                     THEN GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(MIN(s.sent_at), INTERVAL 15 MINUTE)))
                     ELSE 0 END AS quota_seconds
         FROM registration_otps r
         LEFT JOIN registration_otp_send_logs s
           ON s.registration_otp_id = r.id AND s.sent_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)
         WHERE r.id = :id
         GROUP BY r.id, r.resend_available_at'
    );
    $q->execute(['id' => $id]);
    $row = $q->fetch();
    if (!$row) return ['seconds' => 0, 'rate_limited' => false];

    $quotaSeconds = (int) $row['quota_seconds'];
    return [
        'seconds' => max((int) $row['cooldown_seconds'], $quotaSeconds),
        'rate_limited' => (int) $row['recent_sends'] >= 5 && $quotaSeconds > 0,
    ];
}

function registration_otp_require_transaction(PDO $db): void
{
    if (!$db->inTransaction()) {
        throw new LogicException('Registration OTP writes require an active transaction.');
    }
}
