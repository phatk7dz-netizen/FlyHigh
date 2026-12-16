<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/Models/Database.php';

$action = (string) ($argv[1] ?? '');
$email = base64_decode((string) ($argv[2] ?? ''), true);
if (!is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)
    || !preg_match('/^password-reset-[a-z0-9-]+@flyhigh\.invalid$/i', $email)) {
    fwrite(STDOUT, 'INVALID_TEST_ARGUMENT');
    exit(2);
}

try {
    $db = Database::connection();
    if (in_array($action, ['create', 'create-unverified'], true)) {
        $password = (string) stream_get_contents(STDIN);
        if (strlen($password) < 8 || strlen($password) > 72) exit(2);
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        if (!is_string($passwordHash)) exit(1);
        $status = $action === 'create-unverified' ? 'pending' : 'active';
        $verifiedAt = $action === 'create-unverified' ? null : gmdate('Y-m-d H:i:s');
        $query = $db->prepare(
            "INSERT INTO users (role_id, full_name, email, password, status, email_verified_at) "
            . 'SELECT id, ?, ?, ?, ?, ? FROM roles WHERE name = ?'
        );
        $query->execute(['Password reset test', $email, $passwordHash, $status, $verifiedAt, 'customer']);
        fwrite(STDOUT, $query->rowCount() === 1 ? 'CREATED' : 'CREATE_FAILED');
        exit($query->rowCount() === 1 ? 0 : 1);
    }

    if ($action === 'cleanup') {
        $db->beginTransaction();
        $db->prepare('DELETE FROM users WHERE email = ?')->execute([$email]);
        $db->commit();
        fwrite(STDOUT, 'CLEAN');
        exit(0);
    }

    if ($action === 'release-session-cooldown') {
        $sessionId = (string) ($argv[3] ?? '');
        $sessionDirectory = getenv('FLYHIGH_TEST_SESSION_DIR') ?: '';
        if (!preg_match('/^[a-zA-Z0-9,-]{16,128}$/D', $sessionId) || $sessionDirectory === '') exit(2);
        session_save_path($sessionDirectory);
        session_name('flyhigh_session');
        session_id($sessionId);
        if (!session_start()) exit(1);
        if (!is_array($_SESSION['password_reset_flow'] ?? null)) {
            session_write_close();
            fwrite(STDOUT, 'SESSION_NOT_FOUND');
            exit(1);
        }
        $_SESSION['password_reset_flow']['resend_available_at'] = time() - 1;
        session_write_close();
        $db->prepare(
            'UPDATE password_reset_otps SET resend_available_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND) '
            . 'WHERE user_id = (SELECT id FROM users WHERE email = ? LIMIT 1)'
        )->execute([$email]);
        $db->prepare(
            'UPDATE password_reset_otp_send_logs SET sent_at = DATE_SUB(sent_at, INTERVAL 2 SECOND) '
            . 'WHERE user_id = (SELECT id FROM users WHERE email = ? LIMIT 1)'
        )->execute([$email]);
        fwrite(STDOUT, 'UPDATED');
        exit(0);
    }

    if (in_array($action, ['expire-otp', 'release-cooldown', 'expire-reset'], true)) {
        $queries = [
            'expire-otp' => 'UPDATE password_reset_otps SET expires_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND) WHERE user_id = (SELECT id FROM users WHERE email = ? LIMIT 1)',
            'release-cooldown' => 'UPDATE password_reset_otps SET resend_available_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND) WHERE user_id = (SELECT id FROM users WHERE email = ? LIMIT 1)',
            'expire-reset' => 'UPDATE password_reset_otps SET reset_expires_at = DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND) WHERE user_id = (SELECT id FROM users WHERE email = ? LIMIT 1)',
        ];
        $db->prepare($queries[$action])->execute([$email]);
        if ($action === 'release-cooldown') {
            $db->prepare(
                'UPDATE password_reset_otp_send_logs SET sent_at = DATE_SUB(sent_at, INTERVAL 2 SECOND) '
                . 'WHERE user_id = (SELECT id FROM users WHERE email = ? LIMIT 1)'
            )->execute([$email]);
        }
        fwrite(STDOUT, 'UPDATED');
        exit(0);
    }

    if ($action === 'inspect') {
        $candidate = trim((string) stream_get_contents(STDIN));
        $userQuery = $db->prepare('SELECT status, email_verified_at, password FROM users WHERE email = ? LIMIT 1');
        $userQuery->execute([$email]);
        $user = $userQuery->fetch() ?: null;
        $resetQuery = $db->prepare(
            'SELECT otp_hash, expires_at, attempts, otp_used_at, reset_token_hash, reset_session_hash, '
            . 'reset_expires_at, completed_at FROM password_reset_otps '
            . 'WHERE user_id = (SELECT id FROM users WHERE email = ? LIMIT 1) LIMIT 1'
        );
        $resetQuery->execute([$email]);
        $reset = $resetQuery->fetch() ?: null;
        $result = [
            'user_exists' => is_array($user),
            'user_active' => is_array($user) && $user['status'] === 'active',
            'email_verified' => is_array($user) && $user['email_verified_at'] !== null,
            'password_is_hashed' => is_array($user) && is_string($user['password'])
                && password_get_info((string) $user['password'])['algo'] !== null,
            'password_matches' => is_array($user) && $candidate !== ''
                && password_verify($candidate, (string) $user['password']),
            'reset_row_exists' => is_array($reset),
            'otp_matches' => is_array($reset) && $candidate !== ''
                && preg_match('/^[0-9]{6}$/D', $candidate) === 1
                && password_verify($candidate, (string) $reset['otp_hash']),
            'otp_expired' => is_array($reset)
                && strtotime((string) $reset['expires_at'] . ' UTC') <= time(),
            'attempts' => is_array($reset) ? (int) $reset['attempts'] : null,
            'otp_used' => is_array($reset) && $reset['otp_used_at'] !== null,
            'reset_token_stored_as_hash' => is_array($reset)
                && is_string($reset['reset_token_hash']) && preg_match('/^[a-f0-9]{64}$/D', $reset['reset_token_hash']) === 1,
            'reset_session_hash_stored' => is_array($reset)
                && is_string($reset['reset_session_hash']) && preg_match('/^[a-f0-9]{64}$/D', $reset['reset_session_hash']) === 1,
            'reset_completed' => is_array($reset) && $reset['completed_at'] !== null,
            'reset_expired' => is_array($reset) && $reset['reset_expires_at'] !== null
                && strtotime((string) $reset['reset_expires_at'] . ' UTC') <= time(),
        ];
        fwrite(STDOUT, json_encode($result, JSON_THROW_ON_ERROR));
        exit(0);
    }

    fwrite(STDOUT, 'INVALID_TEST_ACTION');
    exit(2);
} catch (Throwable) {
    fwrite(STDOUT, 'DB_TEST_HELPER_FAILED');
    exit(1);
}
