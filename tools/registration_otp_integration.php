<?php
declare(strict_types=1);
ob_start();

$sessionPath = getenv('OTP_TEST_SESSION_PATH') ?: '';
if ($sessionPath === '' || !is_dir($sessionPath) || !is_writable($sessionPath) || !session_save_path($sessionPath)) {
    fwrite(STDERR, "Refusing to run: isolated writable OTP test session directory is required.\n");
    exit(2);
}

$dbName = getenv('DB_NAME') ?: '';
if (!preg_match('/^flyhigh_otp_test_[a-z0-9_]+$/i', $dbName)) {
    fwrite(STDERR, "Refusing to run: DB_NAME must be a disposable flyhigh_otp_test_* database.\n");
    exit(2);
}

require dirname(__DIR__) . '/vendor/autoload.php';
\Dotenv\Dotenv::createUnsafeImmutable(dirname(__DIR__))->safeLoad();
require dirname(__DIR__) . '/config/database.php';
require dirname(__DIR__) . '/app/Models/RegistrationOtp.php';

$db = Database::connection();
$pending = new RegistrationOtp($db);
$prefix = 'otp-' . bin2hex(random_bytes(4));
$assertions = 0;

$expect = static function (bool $condition, string $description) use (&$assertions): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $description);
    $assertions++;
    echo 'PASS: ' . $description . PHP_EOL;
};

$seedPending = static function (
    string $email,
    string $code = '123456',
    int $attempts = 0,
    int $expiryOffset = 300,
    int $cooldownOffset = 60,
    bool $used = false,
    int $sendCount = 1,
    string $password = 'TestPass123'
) use ($db, $pending): int {
    $db->beginTransaction();
    try {
        $id = $pending->createPending('OTP Test', $email, null, password_hash($password, PASSWORD_DEFAULT), $code);
        $update = $db->prepare(
            'UPDATE registration_otps SET attempts = :attempts,
             expires_at = DATE_ADD(NOW(), INTERVAL ' . (int) $expiryOffset . ' SECOND),
             resend_available_at = DATE_ADD(NOW(), INTERVAL ' . (int) $cooldownOffset . ' SECOND),
             used_at = ' . ($used ? 'NOW()' : 'NULL') . ' WHERE id = :id'
        );
        $update->execute(['attempts' => $attempts, 'id' => $id]);
        for ($i = 0; $i < $sendCount; $i++) {
            $secondsAgo = $i + 1;
            $log = $db->prepare('INSERT INTO registration_otp_send_logs (registration_otp_id, sent_at) VALUES (:id, DATE_SUB(NOW(), INTERVAL ' . $secondsAgo . ' SECOND))');
            $log->execute(['id' => $id]);
        }
        $db->commit();
        return $id;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
};

$sessionSeed = static function (string $sessionId, string $csrf, ?string $email = null): void {
    session_id($sessionId);
    session_start();
    $_SESSION = ['_csrf' => $csrf];
    if ($email !== null) $_SESSION['pending_registration_email'] = $email;
    session_write_close();
    session_id('');
};

$sessionRead = static function (string $sessionId): array {
    session_id($sessionId);
    session_start();
    $state = $_SESSION;
    session_write_close();
    session_id('');
    return $state;
};

$http = static function (string $method, string $path, string $sessionId, array $data = []): array {
    $ch = curl_init('http://127.0.0.1:' . getenv('OTP_TEST_HTTP_PORT') . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 8,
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
        throw new RuntimeException('HTTP test request failed: ' . $error);
    }
    $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $headers = substr($response, 0, $headerSize);
    preg_match('/^Location:\s*(.+)$/im', $headers, $matches);
    return ['status' => $status, 'location' => trim($matches[1] ?? ''), 'body' => substr($response, $headerSize), 'headers' => $headers];
};

$userCount = static function (string $email) use ($db): int {
    $q = $db->prepare('SELECT COUNT(*) FROM users WHERE email = :email');
    $q->execute(['email' => $email]);
    return (int) $q->fetchColumn();
};

$workerProcesses = [];
try {
    $legacySeedCount = (int) $db->query("SELECT COUNT(*) FROM registration_otp_send_logs WHERE registration_otp_id IN (SELECT id FROM registration_otps WHERE email = 'legacy-migration@example.com')")->fetchColumn();
    $expect($legacySeedCount === 5, 'Migration preserves legacy OTP data and conservatively seeds the five possible recent send slots');

    $port = (int) (getenv('OTP_TEST_HTTP_PORT') ?: 0);
    $socket = $port > 0 ? @fsockopen('127.0.0.1', $port, $socketErrno, $socketErrstr, 1) : false;
    if (!$socket) throw new RuntimeException('Local PHP test server is unavailable.');
    fclose($socket);
    $expect(true, 'PHP front controller starts for route integration checks');

    $loginPage = $http('GET', '/login', 'otp-no-session-login');
    $registerPage = $http('GET', '/register', 'otp-no-session-register');
    $expect($loginPage['status'] === 200 && $registerPage['status'] === 200, 'Login and registration GET routes remain available');
    $expect(str_contains($registerPage['body'], 'name="password_confirmation"'), 'Registration form includes password confirmation');

    $mismatchEmail = $prefix . '-password-mismatch@example.com';
    $mismatchSession = 'otptest' . bin2hex(random_bytes(8));
    $mismatchCsrf = bin2hex(random_bytes(16));
    $sessionSeed($mismatchSession, $mismatchCsrf);
    $mismatchResponse = $http('POST', '/register', $mismatchSession, [
        '_csrf' => $mismatchCsrf,
        'name' => 'OTP Test',
        'email' => $mismatchEmail,
        'phone' => '',
        'password' => 'TestPass123',
        'password_confirmation' => 'OtherPass123',
    ]);
    $mismatchPage = $http('GET', '/register', $mismatchSession);
    $pendingCountQuery = $db->prepare('SELECT COUNT(*) FROM registration_otps WHERE email = :email');
    $pendingCountQuery->execute(['email' => $mismatchEmail]);
    $expect($mismatchResponse['status'] === 302 && str_ends_with($mismatchResponse['location'], '/register')
        && str_contains($mismatchPage['body'], 'Mật khẩu xác nhận không khớp.')
        && (int) $pendingCountQuery->fetchColumn() === 0, 'Registration rejects mismatched passwords before creating an OTP request');

    $missingSession = $http('GET', '/register/verify', 'otp-missing-session');
    $expect($missingSession['status'] === 302 && str_ends_with($missingSession['location'], '/register'), 'Verification URL without a pending session redirects to registration');

    $wrongEmail = $prefix . '-wrong@example.com';
    $wrongId = $seedPending($wrongEmail, '123456');
    $otpStoredQ = $db->prepare('SELECT otp_hash, TIMESTAMPDIFF(SECOND, NOW(), expires_at) AS ttl FROM registration_otps WHERE id = :id');
    $otpStoredQ->execute(['id' => $wrongId]);
    $otpStored = $otpStoredQ->fetch();
    $expect($otpStored && $otpStored['otp_hash'] !== '123456' && password_verify('123456', $otpStored['otp_hash']), 'OTP is stored as a password hash');
    $expect((int) $otpStored['ttl'] >= 295 && (int) $otpStored['ttl'] <= 300, 'New OTP expires after five minutes');
    $wrongSession = 'otptest' . bin2hex(random_bytes(8));
    $wrongCsrf = bin2hex(random_bytes(16));
    $sessionSeed($wrongSession, $wrongCsrf, $wrongEmail);
    $wrongPage = $http('GET', '/register/verify', $wrongSession);
    $expect($wrongPage['status'] === 200 && str_contains($wrongPage['body'], '5/5'), 'OTP page displays server-derived 5/5 attempts remaining');
    $expect(str_contains($wrongPage['body'], 'data-resend-seconds=') && str_contains($wrongPage['body'], 'disabled'), 'OTP page renders server-derived resend countdown and disabled button');
    preg_match('/data-resend-seconds="(\d+)"/', $wrongPage['body'], $firstDelayMatch);
    usleep(1100000);
    $reloadedWrongPage = $http('GET', '/register/verify', $wrongSession);
    preg_match('/data-resend-seconds="(\d+)"/', $reloadedWrongPage['body'], $reloadedDelayMatch);
    $expect(isset($firstDelayMatch[1], $reloadedDelayMatch[1]) && (int) $reloadedDelayMatch[1] <= (int) $firstDelayMatch[1], 'Reloading the OTP page uses the persisted resend time instead of resetting the timer');
    $invalidFormat = $http('POST', '/register/verify', $wrongSession, ['_csrf' => $wrongCsrf, 'otp' => '12ab34']);
    $invalidFormatPage = $http('GET', '/register/verify', $wrongSession);
    $expect($invalidFormat['status'] === 302 && str_contains($invalidFormatPage['body'], '5/5'), 'Backend rejects non-digit OTP input without consuming an attempt');
    for ($i = 1; $i <= 5; $i++) {
        $wrongResponse = $http('POST', '/register/verify', $wrongSession, ['_csrf' => $wrongCsrf, 'otp' => '000000']);
        $expect($wrongResponse['status'] === 302, 'Wrong OTP attempt ' . $i . ' is processed by the backend');
        if ($i === 1) {
            $afterFirstWrong = $http('GET', '/register/verify', $wrongSession);
            $expect(str_contains($afterFirstWrong['body'], '4/5') && str_contains($afterFirstWrong['body'], 'Bạn còn 4/5 lần nhập'), 'First wrong OTP updates the displayed remaining count');
        }
    }
    $lockedPage = $http('GET', '/register/verify', $wrongSession);
    $expect(str_contains($lockedPage['body'], '0/5') && str_contains($lockedPage['body'], 'Bạn đã nhập sai OTP quá 5 lần'), 'OTP is locked after five failures and displays 0/5');
    $lockedCorrect = $http('POST', '/register/verify', $wrongSession, ['_csrf' => $wrongCsrf, 'otp' => '123456']);
    $expect($lockedCorrect['status'] === 302 && $userCount($wrongEmail) === 0, 'Correct OTP cannot bypass the five-attempt lock');

    $successEmail = $prefix . '-success@example.com';
    $successId = $seedPending($successEmail, '654321');
    $expect($userCount($successEmail) === 0, 'No FlyHigh user exists before OTP verification');
    $successSession = 'otptest' . bin2hex(random_bytes(8));
    $successCsrf = bin2hex(random_bytes(16));
    $sessionSeed($successSession, $successCsrf, $successEmail);
    $successResponse = $http('POST', '/register/verify', $successSession, ['_csrf' => $successCsrf, 'otp' => '654321']);
    $userQ = $db->prepare('SELECT id, email_verified_at FROM users WHERE email = :email');
    $userQ->execute(['email' => $successEmail]);
    $createdUser = $userQ->fetch();
    $usedQ = $db->prepare('SELECT used_at FROM registration_otps WHERE id = :id');
    $usedQ->execute(['id' => $successId]);
    $expect($successResponse['status'] === 302 && str_ends_with($successResponse['location'], '/login') && $createdUser && $createdUser['email_verified_at'] !== null, 'Correct OTP creates a customer and marks email verified');
    $expect($usedQ->fetchColumn() !== null, 'Successful OTP is marked used');
    $http('POST', '/register/verify', $successSession, ['_csrf' => $successCsrf, 'otp' => '654321']);
    $expect($userCount($successEmail) === 1, 'A used OTP cannot create a second account');

    $loginCsrf = bin2hex(random_bytes(16));
    $loginSession = 'otptest' . bin2hex(random_bytes(8));
    $sessionSeed($loginSession, $loginCsrf);
    $loginResponse = $http('POST', '/login', $loginSession, ['_csrf' => $loginCsrf, 'email' => $successEmail, 'password' => 'TestPass123']);
    $expect($loginResponse['status'] === 302 && str_ends_with($loginResponse['location'], '/tours'), 'Email/password login still works after OTP registration');
    preg_match('/Set-Cookie:\s*' . preg_quote(session_name(), '/') . '=([^;]+)/i', $loginResponse['headers'], $cookieMatch);
    $loggedInSession = $cookieMatch[1] ?? '';
    $loggedInState = $loggedInSession !== '' ? $sessionRead($loggedInSession) : [];
    $logoutResponse = $loggedInSession !== ''
        ? $http('POST', '/logout', $loggedInSession, ['_csrf' => (string) ($loggedInState['_csrf'] ?? '')])
        : ['status' => 0, 'location' => ''];
    $expect($logoutResponse['status'] === 302 && str_ends_with($logoutResponse['location'], '/'), 'Logout route still destroys the session');

    $expiredEmail = $prefix . '-expired@example.com';
    $seedPending($expiredEmail, '222222', 0, -1, 0);
    $expiredSession = 'otptest' . bin2hex(random_bytes(8));
    $expiredCsrf = bin2hex(random_bytes(16));
    $sessionSeed($expiredSession, $expiredCsrf, $expiredEmail);
    $expiredPage = $http('GET', '/register/verify', $expiredSession);
    $expect(str_contains($expiredPage['body'], 'Mã OTP đã hết hạn') && !str_contains($expiredPage['body'], 'name="otp"'), 'Expired OTP is checked on page load and verification input is hidden');
    $http('POST', '/register/verify', $expiredSession, ['_csrf' => $expiredCsrf, 'otp' => '222222']);
    $expect($userCount($expiredEmail) === 0, 'Expired OTP cannot create an account');

    $usedEmail = $prefix . '-used@example.com';
    $seedPending($usedEmail, '333333', 0, 300, 0, true);
    $usedSession = 'otptest' . bin2hex(random_bytes(8));
    $sessionSeed($usedSession, bin2hex(random_bytes(16)), $usedEmail);
    $usedPage = $http('GET', '/register/verify', $usedSession);
    $expect($usedPage['status'] === 302 && str_ends_with($usedPage['location'], '/register'), 'Used OTP is rejected when opening the verification page');

    $resendEmail = $prefix . '-resend@example.com';
    $resendId = $seedPending($resendEmail, '444444');
    $resendSession = 'otptest' . bin2hex(random_bytes(8));
    $resendCsrf = bin2hex(random_bytes(16));
    $sessionSeed($resendSession, $resendCsrf, $resendEmail);
    $beforeResendHashQ = $db->prepare('SELECT otp_hash FROM registration_otps WHERE id = :id');
    $beforeResendHashQ->execute(['id' => $resendId]);
    $beforeResendHash = $beforeResendHashQ->fetchColumn();
    $earlyResend = $http('POST', '/register/resend-otp', $resendSession, ['_csrf' => $resendCsrf]);
    $afterResendHashQ = $db->prepare('SELECT otp_hash FROM registration_otps WHERE id = :id');
    $afterResendHashQ->execute(['id' => $resendId]);
    $expect($earlyResend['status'] === 302 && $beforeResendHash === $afterResendHashQ->fetchColumn(), 'Backend rejects resend before 60 seconds without changing the OTP');

    $changedEmail = $prefix . '-changed@example.com';
    $fixedEmail = $prefix . '-fixed@example.com';
    $seedPending($fixedEmail, '555555');
    $fixedSession = 'otptest' . bin2hex(random_bytes(8));
    $fixedCsrf = bin2hex(random_bytes(16));
    $sessionSeed($fixedSession, $fixedCsrf, $fixedEmail);
    $changedResponse = $http('POST', '/register', $fixedSession, [
        '_csrf' => $fixedCsrf,
        'name' => 'Changed Name',
        'email' => $changedEmail,
        'phone' => '',
        'password' => 'AnotherPass123',
    ]);
    $fixedRowQ = $db->prepare('SELECT full_name FROM registration_otps WHERE email = :email');
    $fixedRowQ->execute(['email' => $fixedEmail]);
    $expect($changedResponse['status'] === 302 && str_ends_with($changedResponse['location'], '/register/verify') && $userCount($changedEmail) === 0 && $fixedRowQ->fetchColumn() === 'OTP Test', 'Pending session cannot switch email or overwrite its registration details');

    $replaceEmail = $prefix . '-replace@example.com';
    $replaceId = $seedPending($replaceEmail, '111111', 2, 300, -1);
    $db->beginTransaction();
    try {
        $newRecord = $pending->issueResend($replaceEmail, '999999');
        $pending->recordSend((int) $newRecord['id']);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    $replacementQ = $db->prepare('SELECT otp_hash, attempts FROM registration_otps WHERE id = :id');
    $replacementQ->execute(['id' => $replaceId]);
    $replacement = $replacementQ->fetch();
    $expect(!password_verify('111111', $replacement['otp_hash']) && password_verify('999999', $replacement['otp_hash']) && (int) $replacement['attempts'] === 0, 'Resending invalidates the old code and resets failed attempts');

    $quotaEmail = $prefix . '-quota@example.com';
    $seedPending($quotaEmail, '888888', 0, 300, -1, false, 5);
    $db->beginTransaction();
    try {
        $pending->issueResend($quotaEmail, '777777');
        $db->rollBack();
        $quotaRejected = false;
    } catch (DomainException $e) {
        if ($db->inTransaction()) $db->rollBack();
        $quotaRejected = str_contains($e->getMessage(), '5 mã trong 15 phút');
    }
    $expect($quotaRejected, 'Backend enforces at most five sends in the rolling 15-minute window');

    $windowEmail = $prefix . '-window@example.com';
    $windowId = $seedPending($windowEmail, '666666', 0, 300, -1, false, 0);
    for ($i = 0; $i < 5; $i++) {
        $secondsAgo = 901 + $i;
        $q = $db->prepare('INSERT INTO registration_otp_send_logs (registration_otp_id, sent_at) VALUES (:id, DATE_SUB(NOW(), INTERVAL ' . $secondsAgo . ' SECOND))');
        $q->execute(['id' => $windowId]);
    }
    $db->beginTransaction();
    try {
        $pending->issueResend($windowEmail, '777777');
        $pending->recordSend($windowId);
        $db->commit();
        $windowAvailable = true;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        $windowAvailable = false;
    }
    $expect($windowAvailable, 'A send is allowed after old events leave the 15-minute window');

    $concurrentEmail = $prefix . '-concurrent@example.com';
    $concurrentId = $seedPending($concurrentEmail, '121212', 0, 300, -1, false, 4);
    for ($i = 0; $i < 8; $i++) {
        $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open([PHP_BINARY, __DIR__ . '/registration_otp_concurrency_worker.php', $concurrentEmail], $spec, $pipes, dirname(__DIR__));
        if (!is_resource($process)) throw new RuntimeException('Failed to start concurrency worker.');
        fclose($pipes[0]);
        $workerProcesses[] = ['process' => $process, 'pipes' => $pipes];
    }
    $workerResults = [];
    foreach ($workerProcesses as $worker) {
        $stdout = stream_get_contents($worker['pipes'][1]);
        $stderr = stream_get_contents($worker['pipes'][2]);
        fclose($worker['pipes'][1]);
        fclose($worker['pipes'][2]);
        $exit = proc_close($worker['process']);
        if ($exit !== 0) throw new RuntimeException('Concurrency worker failed: ' . trim($stderr));
        $workerResults[] = trim($stdout);
    }
    $workerProcesses = [];
    $successes = count(array_filter($workerResults, static fn(string $result): bool => $result === 'sent'));
    $sendCountQ = $db->prepare('SELECT COUNT(*) FROM registration_otp_send_logs WHERE registration_otp_id = :id AND sent_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)');
    $sendCountQ->execute(['id' => $concurrentId]);
    $expect($successes === 1 && (int) $sendCountQ->fetchColumn() === 5, 'Concurrent requests serialize and do not exceed the five-send cap');

    $expect(str_contains(file_get_contents(dirname(__DIR__) . '/public/assets/js/app.js'), "replace(/\\D/g,'').slice(0,6)"), 'Frontend restricts OTP input to six digits and supports paste filtering');
    $expect($assertions >= 20, 'Integration suite completed all expected assertions');
    echo 'PASS: total assertions=' . $assertions . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . PHP_EOL);
    exit(1);
} finally {
    foreach ($workerProcesses as $worker) {
        @proc_terminate($worker['process']);
        foreach ([$worker['pipes'][1] ?? null, $worker['pipes'][2] ?? null] as $pipe) if (is_resource($pipe)) fclose($pipe);
        @proc_close($worker['process']);
    }
}
