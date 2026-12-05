<?php
declare(strict_types=1);
ob_start();

$sessionPath = getenv('PASSWORD_RESET_TEST_SESSION_PATH') ?: '';
$dbName = getenv('DB_NAME') ?: '';
if ($sessionPath === '' || !is_dir($sessionPath) || !is_writable($sessionPath) || !session_save_path($sessionPath)
    || !preg_match('/^flyhigh_password_reset_test_mig_[a-z0-9_]+$/i', $dbName)) {
    fwrite(STDERR, "Refusing to run without a disposable password reset test database and session directory.\n");
    exit(2);
}

require dirname(__DIR__) . '/vendor/autoload.php';
\Dotenv\Dotenv::createUnsafeImmutable(dirname(__DIR__))->safeLoad();
require dirname(__DIR__) . '/config/database.php';
require dirname(__DIR__) . '/app/Models/User.php';
require dirname(__DIR__) . '/app/Models/PasswordResetOtp.php';
require dirname(__DIR__) . '/app/Services/GoogleOAuthService.php';
require dirname(__DIR__) . '/app/Controllers/GoogleAuthController.php';

$db = Database::connection();
$assertions = 0;
$prefix = 'reset-' . bin2hex(random_bytes(5));
$expect = static function (bool $condition, string $description) use (&$assertions): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $description);
    $assertions++;
    echo 'PASS: ' . $description . PHP_EOL;
};

$newUser = static function (string $tag, ?string $password = 'OldPass123', bool $verified = true) use ($db, $prefix): array {
    $email = $prefix . '-' . $tag . '@example.test';
    $googleId = $password === null ? 'google-' . bin2hex(random_bytes(8)) : null;
    $role = $db->query("SELECT id FROM roles WHERE name = 'customer' LIMIT 1")->fetchColumn();
    $q = $db->prepare(
        'INSERT INTO users (role_id, full_name, email, password, google_id, status, email_verified_at)
         VALUES (:role_id, :name, :email, :password, :google_id, \'active\', ' . ($verified ? 'NOW()' : 'NULL') . ')'
    );
    $q->execute([
        'role_id' => $role,
        'name' => 'Reset Test ' . $tag,
        'email' => $email,
        'password' => $password === null ? null : password_hash($password, PASSWORD_DEFAULT),
        'google_id' => $googleId,
    ]);
    return ['id' => (int) $db->lastInsertId(), 'email' => $email, 'google_id' => $googleId];
};

$sessionSeed = static function (string $sessionId, array $values): void {
    session_id($sessionId);
    session_start();
    $_SESSION = $values;
    session_write_close();
    session_id('');
};
$sessionRead = static function (string $sessionId): array {
    session_id($sessionId);
    session_start();
    $values = $_SESSION;
    session_write_close();
    session_id('');
    return $values;
};
$http = static function (string $method, string $path, string $sessionId, array $data = []): array {
    $ch = curl_init('http://127.0.0.1:' . getenv('PASSWORD_RESET_TEST_HTTP_PORT') . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_COOKIE => session_name() . '=' . $sessionId,
        CURLOPT_CUSTOMREQUEST => $method,
    ]);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
    }
    $response = curl_exec($ch);
    if ($response === false) {
        $error = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException('HTTP integration request failed: ' . $error);
    }
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $headers = substr($response, 0, $headerSize);
    preg_match('/^Location:\s*(.+)$/im', $headers, $location);
    preg_match('/^Set-Cookie:\s*' . preg_quote(session_name(), '/') . '=([^;]+)/im', $headers, $cookie);
    return [
        'status' => $status,
        'location' => trim($location[1] ?? ''),
        'cookie' => trim($cookie[1] ?? $sessionId),
        'headers' => $headers,
        'body' => substr($response, $headerSize),
    ];
};

$seedChallenge = static function (
    int $userId,
    string $otp = '654321',
    int $expiryOffset = 300,
    int $cooldownOffset = 60,
    int $attempts = 0,
    bool $used = false
) use ($db): void {
    $q = $db->prepare(
        'INSERT INTO password_reset_otps
            (user_id, otp_hash, expires_at, resend_available_at, attempts, otp_used_at)
         VALUES (:user_id, :otp_hash, DATE_ADD(NOW(), INTERVAL ' . (int) $expiryOffset . ' SECOND),
                 DATE_ADD(NOW(), INTERVAL ' . (int) $cooldownOffset . ' SECOND), :attempts, '
            . ($used ? 'NOW()' : 'NULL') . ')
         ON DUPLICATE KEY UPDATE otp_hash = VALUES(otp_hash),
             expires_at = VALUES(expires_at), resend_available_at = VALUES(resend_available_at),
             attempts = VALUES(attempts), otp_used_at = VALUES(otp_used_at),
             reset_token_hash = NULL, reset_session_hash = NULL, reset_expires_at = NULL, completed_at = NULL'
    );
    $q->execute(['user_id' => $userId, 'otp_hash' => password_hash($otp, PASSWORD_DEFAULT), 'attempts' => $attempts]);
};

try {
    $primary = $newUser('primary');
    $unverified = $newUser('unverified', 'OldPass123', false);
    $googleOnly = $newUser('google', null, true);
    $wrongLimit = $newUser('wrong-limit');
    $emailLimit = $newUser('email-limit');
    $ipLimit = $newUser('ip-limit');
    $cooldown = $newUser('cooldown');
    $legacyRegistration = $db->prepare(
        'INSERT INTO registration_otps (full_name, email, password_hash, otp_hash, expires_at, resend_available_at, used_at)
         VALUES (:name, :email, :password_hash, :otp_hash, DATE_ADD(NOW(), INTERVAL 5 MINUTE), NOW(), NOW())'
    );
    $legacyRegistration->execute([
        'name' => 'Registration OTP',
        'email' => $primary['email'],
        'password_hash' => password_hash('OldPass123', PASSWORD_DEFAULT),
        'otp_hash' => password_hash('123456', PASSWORD_DEFAULT),
    ]);

    $db->beginTransaction();
    $resetLookup = new PasswordResetOtp($db);
    $verifiedEligible = $resetLookup->findEligibleUserForUpdate($primary['email']);
    $unverifiedEligible = $resetLookup->findEligibleUserForUpdate($unverified['email']);
    $googleEligible = $resetLookup->findEligibleUserForUpdate($googleOnly['email']);
    $db->commit();
    $expect($verifiedEligible !== null && $unverifiedEligible === null, 'Only verified accounts are eligible for reset OTP');
    $expect($googleEligible !== null && (int) $googleEligible['id'] === $googleOnly['id'], 'Verified Google-only account with google_id is eligible while password is NULL');

    $loginPage = $http('GET', '/login', 'reset-login-page');
    $forgotPage = $http('GET', '/forgot-password', 'reset-forgot-page');
    $expect($loginPage['status'] === 200 && str_contains($loginPage['body'], 'Quên mật khẩu?'), 'Login page links to forgot password');
    $expect($forgotPage['status'] === 200 && str_contains($forgotPage['body'], 'name="email"'), 'Forgot password page renders an email form');

    $genericMessage = 'Yêu cầu đã được tiếp nhận. Nếu địa chỉ đủ điều kiện, mã xác minh có thể được gửi.';
    foreach ([
        ['missing@example.test', 'unknown'],
        [$unverified['email'], 'unverified'],
        [$googleOnly['email'], 'Google-only'],
        [$primary['email'], 'verified password account'],
    ] as [$email, $kind]) {
        $session = 'prtest' . bin2hex(random_bytes(8));
        $csrf = bin2hex(random_bytes(32));
        $sessionSeed($session, ['_csrf' => $csrf]);
        $response = $http('POST', '/forgot-password', $session, ['_csrf' => $csrf, 'email' => $email]);
        $page = $http('GET', '/forgot-password/verify', $response['cookie']);
        $expect($response['status'] === 302 && str_ends_with($response['location'], '/forgot-password/verify'), ucfirst($kind) . ' request follows the same generic flow');
        $expect(str_contains($page['body'], $genericMessage), ucfirst($kind) . ' receives the same non-enumerating notice');
        $expect(!str_contains($page['body'], 'đã được gửi đến'), ucfirst($kind) . ' is not told that an OTP was delivered');
        $expect(str_contains($page['body'], 'auth-message-info') && !str_contains($page['body'], 'auth-message-success'), ucfirst($kind) . ' does not see a false success state');
    }
    $expect((int) $db->query('SELECT COUNT(*) FROM password_reset_otps')->fetchColumn() === 0, 'No OTP row is issued when SMTP delivery is unavailable');
    $expect((int) $db->query('SELECT COUNT(*) FROM password_reset_otp_send_logs')->fetchColumn() === 0, 'Failed SMTP delivery is not recorded as a successful send');

    $directSession = 'prtest' . bin2hex(random_bytes(8));
    $direct = $http('GET', '/forgot-password/reset', $directSession);
    $expect($direct['status'] === 302 && str_ends_with($direct['location'], '/forgot-password'), 'Direct reset URL is denied without verified OTP authorization');

    $reset = new PasswordResetOtp($db);
    $quotaIp = '198.51.100.17';
    $db->beginTransaction();
    for ($i = 0; $i < 5; $i++) $reset->recordSend($emailLimit['id'], '198.51.100.' . (20 + $i));
    $db->commit();
    $db->beginTransaction();
    $emailBlocked = !$reset->prepareOtp($emailLimit['id'], '123456', $quotaIp);
    $db->commit();
    $expect($emailBlocked, 'Per-account limit blocks the sixth send in a rolling 15-minute window');

    $db->beginTransaction();
    for ($i = 0; $i < 5; $i++) $reset->recordSend($wrongLimit['id'], $quotaIp);
    $db->commit();
    $db->beginTransaction();
    $ipBlocked = !$reset->prepareOtp($ipLimit['id'], '123456', $quotaIp);
    $db->commit();
    $expect($ipBlocked, 'Per-IP limit blocks sends to multiple accounts in a rolling 15-minute window');

    $seedChallenge($cooldown['id'], '111111', 300, 60);
    $db->beginTransaction();
    $cooldownBlocked = !$reset->prepareOtp($cooldown['id'], '222222', '203.0.113.9');
    $db->commit();
    $expect($cooldownBlocked, 'Resend is blocked during the 60-second cooldown');
    $db->prepare('UPDATE password_reset_otps SET resend_available_at = DATE_SUB(NOW(), INTERVAL 1 SECOND) WHERE user_id = :id')->execute(['id' => $cooldown['id']]);
    $db->beginTransaction();
    $resendAllowed = $reset->prepareOtp($cooldown['id'], '222222', '203.0.113.9');
    $db->commit();
    $cooldownRecord = $reset->findByUserId($cooldown['id']);
    $expect($resendAllowed && password_verify('222222', $cooldownRecord['otp_hash']), 'OTP can be replaced after the cooldown and the replacement is hashed');

    $seedChallenge($cooldown['id'], '111111', 300, -1);
    $beforeFailedResend = $reset->findByUserId($cooldown['id']);
    $resendSession = 'prtest' . bin2hex(random_bytes(8));
    $resendCsrf = bin2hex(random_bytes(32));
    $sessionSeed($resendSession, ['_csrf' => $resendCsrf, '_password_reset_email' => $cooldown['email']]);
    $resendResponse = $http('POST', '/forgot-password/resend-otp', $resendSession, ['_csrf' => $resendCsrf]);
    $afterFailedResend = $reset->findByUserId($cooldown['id']);
    $expect($resendResponse['status'] === 302 && str_ends_with($resendResponse['location'], '/forgot-password/verify'), 'Resend route returns the same generic response when SMTP is unavailable');
    $expect($beforeFailedResend['otp_hash'] === $afterFailedResend['otp_hash'], 'Failed SMTP resend does not replace the active OTP or count a send');

    $seedChallenge($wrongLimit['id'], '654321');
    $wrongSession = 'prtest' . bin2hex(random_bytes(8));
    $wrongCsrf = bin2hex(random_bytes(32));
    $sessionSeed($wrongSession, ['_csrf' => $wrongCsrf, '_password_reset_email' => $wrongLimit['email']]);
    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $response = $http('POST', '/forgot-password/verify', $wrongSession, ['_csrf' => $wrongCsrf, 'otp' => '000000']);
        $expect($response['status'] === 302, 'Wrong OTP attempt ' . $attempt . ' is rejected');
    }
    $wrongState = $reset->findByUserId($wrongLimit['id']);
    $expect((int) $wrongState['attempts'] === 5, 'Five wrong attempts exhaust the OTP challenge');
    $lockedCorrect = $http('POST', '/forgot-password/verify', $wrongSession, ['_csrf' => $wrongCsrf, 'otp' => '654321']);
    $expect(str_ends_with($lockedCorrect['location'], '/forgot-password/verify'), 'Correct OTP is rejected after five wrong attempts');

    $seedChallenge($primary['id'], '654321');
    $wrongPurposeSession = 'prtest' . bin2hex(random_bytes(8));
    $wrongPurposeCsrf = bin2hex(random_bytes(32));
    $sessionSeed($wrongPurposeSession, ['_csrf' => $wrongPurposeCsrf, '_password_reset_email' => $primary['email']]);
    $wrongPurpose = $http('POST', '/forgot-password/verify', $wrongPurposeSession, ['_csrf' => $wrongPurposeCsrf, 'otp' => '123456']);
    $expect(str_ends_with($wrongPurpose['location'], '/forgot-password/verify'), 'Registration OTP cannot verify a password reset');

    $seedChallenge($cooldown['id'], '333333', -1, 0);
    $expiredSession = 'prtest' . bin2hex(random_bytes(8));
    $expiredCsrf = bin2hex(random_bytes(32));
    $sessionSeed($expiredSession, ['_csrf' => $expiredCsrf, '_password_reset_email' => $cooldown['email']]);
    $expired = $http('POST', '/forgot-password/verify', $expiredSession, ['_csrf' => $expiredCsrf, 'otp' => '333333']);
    $expect(str_ends_with($expired['location'], '/forgot-password/verify'), 'Expired OTP is rejected');

    $seedChallenge($cooldown['id'], '444444', 300, 0, 0, true);
    $usedSession = 'prtest' . bin2hex(random_bytes(8));
    $usedCsrf = bin2hex(random_bytes(32));
    $sessionSeed($usedSession, ['_csrf' => $usedCsrf, '_password_reset_email' => $cooldown['email']]);
    $used = $http('POST', '/forgot-password/verify', $usedSession, ['_csrf' => $usedCsrf, 'otp' => '444444']);
    $expect(str_ends_with($used['location'], '/forgot-password/verify'), 'Previously used OTP is rejected');

    $seedChallenge($primary['id'], '654321');
    $verifySession = 'prtest' . bin2hex(random_bytes(8));
    $verifyCsrf = bin2hex(random_bytes(32));
    $sessionSeed($verifySession, ['_csrf' => $verifyCsrf, '_password_reset_email' => $primary['email']]);
    $verified = $http('POST', '/forgot-password/verify', $verifySession, ['_csrf' => $verifyCsrf, 'otp' => '654321']);
    $authorizedSession = $verified['cookie'];
    $authState = $sessionRead($authorizedSession);
    $authorization = $authState['_password_reset_authorization'] ?? null;
    $storedToken = $reset->findByUserId($primary['id']);
    $expect($verified['status'] === 302 && str_ends_with($verified['location'], '/forgot-password/reset'), 'Correct OTP opens the new-password step');
    $expect(is_array($authorization) && is_string($authorization['token'] ?? null), 'Successful OTP creates a high-entropy session authorization token');
    $expect($storedToken['otp_used_at'] !== null && $storedToken['reset_token_hash'] !== $authorization['token'], 'Verified OTP is consumed and only the reset-token hash is stored');

    $copiedSession = 'prtest' . bin2hex(random_bytes(8));
    $sessionSeed($copiedSession, $authState);
    $copiedAccess = $http('GET', '/forgot-password/reset', $copiedSession);
    $expect($copiedAccess['status'] === 302 && str_ends_with($copiedAccess['location'], '/forgot-password'), 'Reset authorization cannot be copied to a different session');

    $resetPage = $http('GET', '/forgot-password/reset', $authorizedSession);
    $expect($resetPage['status'] === 200 && str_contains($resetPage['body'], 'password_confirmation'), 'Authorized session can load the password form');
    $mismatch = $http('POST', '/forgot-password/reset', $authorizedSession, [
        '_csrf' => $authState['_csrf'], 'password' => 'NewPass123', 'password_confirmation' => 'OtherPass123',
    ]);
    $expect(str_ends_with($mismatch['location'], '/forgot-password/reset'), 'Mismatched password confirmation is rejected');

    $savedPassword = $db->prepare('SELECT password FROM users WHERE id = :id');
    $savedPassword->execute(['id' => $primary['id']]);
    $expect(password_verify('OldPass123', (string) $savedPassword->fetchColumn()), 'Password stays unchanged after confirmation mismatch');

    $updated = $http('POST', '/forgot-password/reset', $authorizedSession, [
        '_csrf' => $authState['_csrf'], 'password' => 'NewPass123', 'password_confirmation' => 'NewPass123',
    ]);
    $expect($updated['status'] === 302 && str_ends_with($updated['location'], '/login'), 'Successful reset returns to the login page');
    $successPage = $http('GET', '/login', $updated['cookie']);
    $expect(str_contains($successPage['body'], 'Mật khẩu đã được đặt lại thành công'), 'Login page confirms password reset completion');

    $savedPassword->execute(['id' => $primary['id']]);
    $newHash = (string) $savedPassword->fetchColumn();
    $expect(password_verify('NewPass123', $newHash) && !password_verify('OldPass123', $newHash), 'Database stores the new password hash and rejects the old password');
    $completedRow = $reset->findByUserId($primary['id']);
    $expect($completedRow['completed_at'] !== null && $completedRow['reset_token_hash'] === null, 'Completed reset consumes and clears its authorization token');

    $oldLoginSession = 'prtest' . bin2hex(random_bytes(8));
    $oldLoginCsrf = bin2hex(random_bytes(32));
    $sessionSeed($oldLoginSession, ['_csrf' => $oldLoginCsrf]);
    $oldLogin = $http('POST', '/login', $oldLoginSession, ['_csrf' => $oldLoginCsrf, 'email' => $primary['email'], 'password' => 'OldPass123']);
    $expect(str_ends_with($oldLogin['location'], '/login'), 'Login with the old password fails');

    $newLoginSession = 'prtest' . bin2hex(random_bytes(8));
    $newLoginCsrf = bin2hex(random_bytes(32));
    $sessionSeed($newLoginSession, ['_csrf' => $newLoginCsrf]);
    $newLogin = $http('POST', '/login', $newLoginSession, ['_csrf' => $newLoginCsrf, 'email' => $primary['email'], 'password' => 'NewPass123']);
    $expect($newLogin['status'] === 302 && str_ends_with($newLogin['location'], '/tours'), 'Login with the new password succeeds');

    $seedChallenge($googleOnly['id'], '862451');
    $googleResetSession = 'prtest' . bin2hex(random_bytes(8));
    $googleResetCsrf = bin2hex(random_bytes(32));
    $sessionSeed($googleResetSession, ['_csrf' => $googleResetCsrf, '_password_reset_email' => $googleOnly['email']]);
    $googleOtp = $http('POST', '/forgot-password/verify', $googleResetSession, ['_csrf' => $googleResetCsrf, 'otp' => '862451']);
    $googleAuthorizedSession = $googleOtp['cookie'];
    $googleAuthState = $sessionRead($googleAuthorizedSession);
    $expect($googleOtp['status'] === 302 && str_ends_with($googleOtp['location'], '/forgot-password/reset'), 'Correct reset OTP authorizes a Google-only account to set a password');
    $googlePasswordReset = $http('POST', '/forgot-password/reset', $googleAuthorizedSession, [
        '_csrf' => $googleAuthState['_csrf'], 'password' => 'GooglePass123', 'password_confirmation' => 'GooglePass123',
    ]);
    $googleAccountQ = $db->prepare('SELECT id, email, password, google_id FROM users WHERE id = :id');
    $googleAccountQ->execute(['id' => $googleOnly['id']]);
    $googleAccountAfterReset = $googleAccountQ->fetch();
    $expect($googlePasswordReset['status'] === 302 && str_ends_with($googlePasswordReset['location'], '/login'), 'Google-only password setup completes through the regular reset flow');
    $expect((int) $googleAccountAfterReset['id'] === $googleOnly['id']
        && $googleAccountAfterReset['email'] === $googleOnly['email']
        && $googleAccountAfterReset['google_id'] === $googleOnly['google_id']
        && password_verify('GooglePass123', $googleAccountAfterReset['password']), 'Password is added without changing the Google account id, email or google_id');

    $googlePasswordLoginSession = 'prtest' . bin2hex(random_bytes(8));
    $googlePasswordLoginCsrf = bin2hex(random_bytes(32));
    $sessionSeed($googlePasswordLoginSession, ['_csrf' => $googlePasswordLoginCsrf]);
    $googlePasswordLogin = $http('POST', '/login', $googlePasswordLoginSession, [
        '_csrf' => $googlePasswordLoginCsrf, 'email' => $googleOnly['email'], 'password' => 'GooglePass123',
    ]);
    $expect($googlePasswordLogin['status'] === 302 && str_ends_with($googlePasswordLogin['location'], '/tours'), 'Google-only account can sign in with its newly added password');

    $oauthResolve = new ReflectionMethod(GoogleAuthController::class, 'findOrCreateGoogleUser');
    $oauthResolve->setAccessible(true);
    $googleOAuthUser = $oauthResolve->invoke(new GoogleAuthController(), [
        'sub' => $googleOnly['google_id'], 'email' => $googleOnly['email'], 'name' => 'Reset Test google',
        'avatar_url' => null, 'email_verified' => true,
    ]);
    $expect((int) $googleOAuthUser['id'] === $googleOnly['id'] && $googleOAuthUser['google_id'] === $googleOnly['google_id'], 'Google OAuth identity still resolves to the same account after adding a password');

    $reused = $http('GET', '/forgot-password/reset', $updated['cookie']);
    $expect($reused['status'] === 302 && str_ends_with($reused['location'], '/forgot-password'), 'A reset token cannot be reused after successful password change');

    $csrfSession = 'prtest' . bin2hex(random_bytes(8));
    $csrfDenied = $http('POST', '/forgot-password', $csrfSession, ['email' => $primary['email']]);
    $expect($csrfDenied['status'] === 403, 'Forgot password submission requires the existing CSRF token');

    $assertions++;
    echo 'PASS: password reset integration assertions=' . $assertions . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
