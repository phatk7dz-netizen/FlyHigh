<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/Models/Database.php';

$action = (string) ($argv[1] ?? '');
$email = base64_decode((string) ($argv[2] ?? ''), true);
if (!is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)
    || !preg_match('/^(?:no-smtp|smtp-fail|otp-success|otp-expired|otp-locked|otp-limit|otp-browser)-[a-z0-9-]+@flyhigh\.invalid$/i', $email)) {
    fwrite(STDOUT, 'INVALID_TEST_ARGUMENT');
    exit(2);
}

try {
    $db = Database::connection();
    if ($action === 'cleanup') {
        $db->beginTransaction();
        $db->prepare('DELETE FROM registration_otps WHERE email = ?')->execute([$email]);
        $db->prepare('DELETE FROM users WHERE email = ?')->execute([$email]);
        $db->commit();
        fwrite(STDOUT, 'CLEAN');
        exit(0);
    }

    if ($action === 'expire' || $action === 'release-cooldown') {
        $sql = $action === 'expire'
            ? 'UPDATE registration_otps SET expires_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND) WHERE email = ?'
            : 'UPDATE registration_otps SET resend_available_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND) WHERE email = ?';
        $db->prepare($sql)->execute([$email]);
        if ($action === 'release-cooldown') {
            $db->prepare(
                'UPDATE registration_otp_send_logs SET sent_at = DATE_SUB(sent_at, INTERVAL 2 SECOND) '
                . 'WHERE registration_otp_id = (SELECT id FROM registration_otps WHERE email = ? LIMIT 1)'
            )->execute([$email]);
        }
        fwrite(STDOUT, 'UPDATED');
        exit(0);
    }

    if ($action !== 'inspect') {
        fwrite(STDOUT, 'INVALID_TEST_ACTION');
        exit(2);
    }

    $userQuery = $db->prepare('SELECT status, email_verified_at FROM users WHERE email = ? LIMIT 1');
    $userQuery->execute([$email]);
    $user = $userQuery->fetch() ?: null;
    $pendingQuery = $db->prepare(
        'SELECT otp_hash, password_hash, expires_at, attempts FROM registration_otps WHERE email = ? LIMIT 1'
    );
    $pendingQuery->execute([$email]);
    $pending = $pendingQuery->fetch() ?: null;
    $candidate = trim((string) stream_get_contents(STDIN));

    $result = [
        'user_exists' => is_array($user),
        'user_active' => is_array($user) && $user['status'] === 'active',
        'email_verified' => is_array($user) && $user['email_verified_at'] !== null,
        'pending_exists' => is_array($pending),
        'pending_password_hashed' => is_array($pending)
            && password_get_info((string) $pending['password_hash'])['algo'] !== null,
        'otp_matches' => is_array($pending) && $candidate !== ''
            && password_verify($candidate, (string) $pending['otp_hash']),
        'otp_expired' => is_array($pending)
            && strtotime((string) $pending['expires_at'] . ' UTC') <= time(),
        'attempts' => is_array($pending) ? (int) $pending['attempts'] : null,
    ];
    fwrite(STDOUT, json_encode($result, JSON_THROW_ON_ERROR));
} catch (Throwable) {
    fwrite(STDOUT, 'DB_TEST_HELPER_FAILED');
    exit(1);
}
