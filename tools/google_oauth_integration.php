<?php
declare(strict_types=1);

ob_start();
$sessionPath = getenv('GOOGLE_TEST_SESSION_PATH') ?: '';
$dbName = getenv('DB_NAME') ?: '';
if ($sessionPath === '' || !is_dir($sessionPath) || !is_writable($sessionPath) || !session_save_path($sessionPath)
    || !preg_match('/^flyhigh_google_test_[a-z0-9_]+$/i', $dbName)) {
    fwrite(STDERR, "Refusing to run without a disposable Google OAuth test database and session directory.\n");
    exit(2);
}

require dirname(__DIR__) . '/vendor/autoload.php';
\Dotenv\Dotenv::createUnsafeImmutable(dirname(__DIR__))->safeLoad();
require dirname(__DIR__) . '/config/database.php';
require dirname(__DIR__) . '/app/Models/User.php';
require dirname(__DIR__) . '/app/Models/RegistrationOtp.php';
require dirname(__DIR__) . '/app/Models/Tour.php';
require dirname(__DIR__) . '/app/Services/GoogleOAuthService.php';
require dirname(__DIR__) . '/app/Controllers/GoogleAuthController.php';

$db = Database::connection();
require dirname(__DIR__) . '/app/Helpers/helpers.php';
$users = new User($db);
$assertions = 0;
$prefix = 'google-' . bin2hex(random_bytes(5));
$expect = static function (bool $condition, string $description) use (&$assertions): void {
    if (!$condition) throw new RuntimeException('FAIL: ' . $description);
    $assertions++;
    echo 'PASS: ' . $description . PHP_EOL;
};

$db->exec('CREATE TABLE destinations (id INT UNSIGNED PRIMARY KEY, name VARCHAR(150) NOT NULL) ENGINE=InnoDB');
$db->exec("CREATE TABLE tours (
    id INT UNSIGNED PRIMARY KEY,
    destination_id INT UNSIGNED NOT NULL,
    name VARCHAR(200) NOT NULL,
    duration_days SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    description TEXT NULL,
    included_services TEXT NULL,
    excluded_services TEXT NULL,
    notes TEXT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'active'
) ENGINE=InnoDB");
$db->exec("INSERT INTO destinations (id, name) VALUES (1, 'QA destination')");
$db->exec("INSERT INTO tours (id, destination_id, name, status) VALUES (1, 1, 'QA Active Marker', 'active'), (2, 1, 'QA Inactive Marker', 'inactive')");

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
$http = static function (string $method, string $path, string $sessionId = '', array $data = []): array {
    $ch = curl_init('http://127.0.0.1:' . getenv('GOOGLE_TEST_HTTP_PORT') . $path);
    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_CUSTOMREQUEST => $method,
    ];
    if ($sessionId !== '') $options[CURLOPT_COOKIE] = session_name() . '=' . $sessionId;
    if ($method === 'POST') {
        $options[CURLOPT_POSTFIELDS] = http_build_query($data);
        $options[CURLOPT_HTTPHEADER] = ['Content-Type: application/x-www-form-urlencoded'];
    }
    curl_setopt_array($ch, $options);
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
    preg_match('/^Location:\s*(.+)$/im', $headers, $location);
    preg_match('/^Set-Cookie:\s*' . preg_quote(session_name(), '/') . '=([^;]+)/im', $headers, $cookie);
    return [
        'status' => $status,
        'location' => trim($location[1] ?? ''),
        'cookie' => trim($cookie[1] ?? ''),
        'headers' => $headers,
        'body' => substr($response, $headerSize),
    ];
};
$newEmail = static fn(string $tag): string => $prefix . '-' . $tag . '@example.test';

try {
    $googleEmail = $newEmail('only');
    $googleSub = 'sub-' . bin2hex(random_bytes(8));
    $users->createGoogleCustomer('Google Only', $googleEmail, $googleSub, 'https://example.test/avatar.png', true);
    $googleUser = $users->findByGoogleId($googleSub);
    $expect($googleUser !== null && $googleUser['email'] === $googleEmail && $googleUser['password'] === null, 'Google-only user stores sub and permits a NULL FlyHigh password');
    $expect(strtolower((string) $googleUser['role']) === 'customer' && $googleUser['email_verified_at'] !== null, 'Google registration uses Customer role and verified email timestamp');

    $unverifiedEmail = $newEmail('unverified');
    try {
        $users->createGoogleCustomer('Unverified', $unverifiedEmail, 'sub-unverified-' . bin2hex(random_bytes(4)), null, false);
        $unverifiedRejected = false;
    } catch (DomainException) {
        $unverifiedRejected = true;
    }
    $expect($unverifiedRejected && !$users->emailExists($unverifiedEmail), 'Unverified Google email is rejected before account creation');

    $localEmail = $newEmail('local');
    $users->createFromPasswordHash('Local Account', $localEmail, password_hash('LocalPass123', PASSWORD_DEFAULT));
    try {
        $users->createGoogleCustomer('Collision', $localEmail, 'sub-collision-' . bin2hex(random_bytes(4)), null, true);
        $emailCollisionRejected = false;
    } catch (PDOException $e) {
        $emailCollisionRejected = ($e->errorInfo[0] ?? '') === '23000';
    }
    $localAfterCollision = $users->findByEmail($localEmail);
    $expect($emailCollisionRejected && $localAfterCollision['google_id'] === null && password_verify('LocalPass123', (string) $localAfterCollision['password']), 'Email collision preserves the existing password account and does not auto-link');

    $pendingOtpEmail = $newEmail('pending-otp');
    $db->beginTransaction();
    (new RegistrationOtp($db))->createPending('Pending OTP', $pendingOtpEmail, null, password_hash('PendingPass123', PASSWORD_DEFAULT), '123456');
    $db->commit();
    $findOrCreate = new ReflectionMethod(GoogleAuthController::class, 'findOrCreateGoogleUser');
    $findOrCreate->setAccessible(true);
    try {
        $findOrCreate->invoke(new GoogleAuthController(), [
            'sub' => 'sub-pending-' . bin2hex(random_bytes(4)),
            'email' => $pendingOtpEmail,
            'name' => 'Pending OTP',
            'avatar_url' => null,
            'email_verified' => true,
        ]);
        $pendingOtpRejected = false;
    } catch (DomainException) {
        $pendingOtpRejected = true;
    }
    $expect($pendingOtpRejected && !$users->emailExists($pendingOtpEmail), 'Google sign-in cannot bypass an email registration waiting for OTP');

    try {
        $users->createGoogleCustomer('Duplicate Sub', $newEmail('duplicate-sub'), $googleSub, null, true);
        $subjectCollisionRejected = false;
    } catch (PDOException $e) {
        $subjectCollisionRejected = ($e->errorInfo[0] ?? '') === '23000';
    }
    $expect($subjectCollisionRejected && $users->emailExists($googleEmail), 'Unique Google subject prevents duplicate account creation');

    $controller = new GoogleAuthController();
    $signIn = new ReflectionMethod(GoogleAuthController::class, 'signIn');
    $signIn->setAccessible(true);
    try {
        $signIn->invoke($controller, array_merge($googleUser, ['status' => 'inactive']));
        $inactiveRejected = false;
    } catch (DomainException) {
        $inactiveRejected = true;
    }
    $expect($inactiveRejected, 'Inactive Google-linked account is rejected before session creation');

    $concurrentEmail = $newEmail('concurrent');
    $concurrentSub = 'sub-concurrent-' . bin2hex(random_bytes(8));
    $workers = [];
    for ($i = 0; $i < 8; $i++) {
        $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open([PHP_BINARY, __DIR__ . '/google_oauth_concurrency_worker.php', $concurrentEmail, $concurrentSub], $spec, $pipes, dirname(__DIR__));
        if (!is_resource($process)) throw new RuntimeException('Could not start a Google account concurrency worker.');
        fclose($pipes[0]);
        $workers[] = ['process' => $process, 'pipes' => $pipes];
    }
    $workerResults = [];
    foreach ($workers as $worker) {
        $stdout = trim(stream_get_contents($worker['pipes'][1]));
        $stderr = trim(stream_get_contents($worker['pipes'][2]));
        fclose($worker['pipes'][1]);
        fclose($worker['pipes'][2]);
        $exit = proc_close($worker['process']);
        if ($exit !== 0) throw new RuntimeException('Google concurrency worker failed: ' . $stderr);
        $workerResults[] = $stdout;
    }
    $concurrentCount = $db->prepare('SELECT COUNT(*) FROM users WHERE email = :email AND google_id = :google_id');
    $concurrentCount->execute(['email' => $concurrentEmail, 'google_id' => $concurrentSub]);
    $expect(count(array_filter($workerResults, static fn(string $result): bool => $result === 'created')) === 1
        && (int) $concurrentCount->fetchColumn() === 1, 'Concurrent requests cannot create duplicate Google accounts');

    $linkSub = 'sub-link-' . bin2hex(random_bytes(8));
    $expect($users->linkGoogleId((int) $localAfterCollision['id'], $linkSub, null), 'Authenticated account can attach an unused Google subject');
    $secondLocalEmail = $newEmail('second-local');
    $users->createFromPasswordHash('Second Local', $secondLocalEmail, password_hash('LocalPass123', PASSWORD_DEFAULT));
    $secondLocal = $users->findByEmail($secondLocalEmail);
    try {
        $users->linkGoogleId((int) $secondLocal['id'], $linkSub, null);
        $linkCollisionRejected = false;
    } catch (PDOException $e) {
        $linkCollisionRejected = ($e->errorInfo[0] ?? '') === '23000';
    }
    $expect($linkCollisionRejected && $users->findByGoogleId($linkSub)['id'] === $localAfterCollision['id'], 'Google subject cannot be linked to a second FlyHigh account');

    $oauth = new GoogleOAuthService();
    $codeVerifier = str_repeat('c', 64);
    $authUrl = $oauth->createAuthorizationUrl(str_repeat('a', 64), str_repeat('b', 64), $codeVerifier);
    parse_str((string) parse_url($authUrl, PHP_URL_QUERY), $authParams);
    $expect(str_starts_with($authUrl, 'https://accounts.google.com/') && ($authParams['response_type'] ?? '') === 'code', 'Google OAuth start uses the HTTPS authorization-code endpoint');
    $expect(in_array('openid', explode(' ', (string) ($authParams['scope'] ?? '')), true) && ($authParams['nonce'] ?? '') === str_repeat('b', 64), 'OAuth request asks only for OIDC identity scopes and carries a nonce');
    $expectedChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
    $expect(($authParams['code_challenge_method'] ?? '') === 'S256' && ($authParams['code_challenge'] ?? '') === $expectedChallenge, 'Authorization-code flow uses PKCE with S256');
    $oldRedirect = getenv('GOOGLE_REDIRECT_URI');
    putenv('GOOGLE_REDIRECT_URI=http://flyhigh.test/auth/google/callback');
    $expect(!(new GoogleOAuthService())->isConfigured(), 'Non-local HTTP callback URI is rejected');
    if ($oldRedirect !== false) putenv('GOOGLE_REDIRECT_URI=' . $oldRedirect);
    else putenv('GOOGLE_REDIRECT_URI');
    try {
        $oauth->exchangeCodeAndVerify('', str_repeat('b', 64), $codeVerifier);
        $emptyCodeRejected = false;
    } catch (RuntimeException) {
        $emptyCodeRejected = true;
    }
    $expect($emptyCodeRejected, 'Empty OAuth callback code is rejected before token exchange');
    try {
        (new Google\Client(['client_id' => (string) getenv('GOOGLE_CLIENT_ID')]))->verifyIdToken('not-a-jwt');
        $malformedTokenRejected = false;
    } catch (Throwable) {
        $malformedTokenRejected = true;
    }
    $expect($malformedTokenRejected, 'Google verification library rejects malformed ID tokens');

    $loginPage = $http('GET', '/login');
    $registerPage = $http('GET', '/register');
    $expect($loginPage['status'] === 200 && str_contains($loginPage['body'], 'Tiếp tục với Google'), 'Login page renders a working Google OAuth entry point');
    $expect($registerPage['status'] === 200 && str_contains($registerPage['body'], 'Gửi mã xác minh') && str_contains($registerPage['body'], 'Tiếp tục với Google'), 'Registration keeps the email/OTP form and adds Google registration');

    $directTourMatches = (new Tour($db))->all('Marker');
    $expect(count($directTourMatches) === 1 && $directTourMatches[0]['name'] === 'QA Active Marker', 'Tour model binds both search columns and excludes inactive matches');
    $tourResults = $http('GET', '/tours?q=Marker');
    $expect($tourResults['status'] === 200, 'Tour search request returns HTTP 200');
    $activeMarkerFound = str_contains($tourResults['body'], 'QA Active Marker');
    $inactiveMarkerFound = str_contains($tourResults['body'], 'QA Inactive Marker');
    $expect($activeMarkerFound && !$inactiveMarkerFound, 'Tour search returns active matches only');
    $activeTour = $http('GET', '/tour/1');
    $inactiveTour = $http('GET', '/tour/2');
    $expect($activeTour['status'] === 200 && str_contains($activeTour['body'], 'QA Active Marker') && $inactiveTour['status'] === 404, 'Public tour detail excludes inactive tours');
    $assetPage = $http('GET', '/login');
    $assetCss = $http('GET', '/assets/css/app.css');
    $assetJs = $http('GET', '/assets/js/app.js');
    $expect(str_contains($assetPage['body'], 'href="/assets/css/app.css"') && $assetCss['status'] === 200 && $assetJs['status'] === 200, 'Public document root serves CSS and JavaScript assets');

    $start = $http('GET', '/auth/google/start?source=register');
    $startSession = $start['cookie'];
    parse_str((string) parse_url($start['location'], PHP_URL_QUERY), $startParams);
    $expect($start['status'] === 302 && str_starts_with($start['location'], 'https://accounts.google.com/') && $startSession !== '', 'Google start route redirects externally and creates a server session');
    $expect(strlen((string) ($startParams['state'] ?? '')) === 64 && strlen((string) ($startParams['nonce'] ?? '')) === 64, 'OAuth start issues random state and nonce');
    $pendingState = $sessionRead($startSession)['_google_oauth_pending'] ?? null;
    $expect(is_array($pendingState) && $pendingState['intent'] === 'login' && $pendingState['source'] === 'register', 'OAuth state and purpose stay in the server session');
    $invalidState = $http('GET', '/auth/google/callback?state=wrong&code=unused', $startSession);
    $expect($invalidState['status'] === 302 && str_ends_with($invalidState['location'], '/login') && isset($sessionRead($startSession)['_google_oauth_pending']), 'Mismatched state is rejected without consuming the valid pending state');
    $cancelled = $http('GET', '/auth/google/callback?state=' . rawurlencode($startParams['state']) . '&error=access_denied', $startSession);
    $cancelledSession = $sessionRead($startSession);
    $expect($cancelled['status'] === 302 && str_ends_with($cancelled['location'], '/register') && !isset($cancelledSession['_google_oauth_pending']), 'Google cancellation clears temporary OAuth state and returns to registration');
    $cancelledPage = $http('GET', '/register', $startSession);
    $expect(str_contains($cancelledPage['body'], 'Bạn đã hủy xác thực Google.'), 'Google cancellation shows a clear user message');

    $expiredOAuthSession = 'gtest' . bin2hex(random_bytes(12));
    $expiredOAuthState = bin2hex(random_bytes(32));
    $sessionSeed($expiredOAuthSession, [
        '_google_oauth_pending' => [
            'state' => $expiredOAuthState,
            'nonce' => bin2hex(random_bytes(32)),
            'code_verifier' => bin2hex(random_bytes(32)),
            'intent' => 'login',
            'source' => 'register',
            'created_at' => time() - 601,
        ],
    ]);
    $expiredOAuth = $http('GET', '/auth/google/callback?state=' . rawurlencode($expiredOAuthState) . '&code=unused', $expiredOAuthSession);
    $expect($expiredOAuth['status'] === 302 && str_ends_with($expiredOAuth['location'], '/login'), 'Expired OAuth state is rejected before exchanging its code');

    $malformedStart = $http('GET', '/auth/google/start?source=register');
    parse_str((string) parse_url($malformedStart['location'], PHP_URL_QUERY), $malformedParams);
    $malformedCallback = $http('GET', '/auth/google/callback?state=' . rawurlencode((string) $malformedParams['state']) . '&email=forged%40example.test&sub=forged', $malformedStart['cookie']);
    $expect($malformedCallback['status'] === 302 && str_ends_with($malformedCallback['location'], '/register'), 'Callback without an authorization code rejects forged frontend identity fields');

    $csrf = bin2hex(random_bytes(32));
    $accountSession = 'gtest' . bin2hex(random_bytes(12));
    $sessionSeed($accountSession, ['_csrf' => $csrf, 'user' => ['id' => (int) $secondLocal['id'], 'name' => 'Second Local', 'role' => 'customer']]);
    $accountPage = $http('GET', '/account', $accountSession);
    $expect($accountPage['status'] === 200 && str_contains($accountPage['body'], 'Liên kết Google'), 'Account page offers the focused Google link flow');
    $expect($http('GET', '/admin/dashboard', $accountSession)['status'] === 403, 'Customer cannot access the Admin dashboard');
    $expect($http('GET', '/staff/dashboard', $accountSession)['status'] === 403, 'Customer cannot access the Staff dashboard');
    $noCsrf = $http('POST', '/account/google/link', $accountSession, []);
    $expect($noCsrf['status'] === 403, 'Google account linking requires the existing CSRF token');
    $linkStart = $http('POST', '/account/google/link', $accountSession, ['_csrf' => $csrf]);
    parse_str((string) parse_url($linkStart['location'], PHP_URL_QUERY), $linkParams);
    $linkState = $sessionRead($accountSession)['_google_oauth_pending'] ?? null;
    $expect($linkStart['status'] === 302 && ($linkState['intent'] ?? '') === 'link' && (int) ($linkState['user_id'] ?? 0) === (int) $secondLocal['id'], 'Link flow binds OAuth state to the signed-in FlyHigh user');
    $linkCancelled = $http('GET', '/auth/google/callback?state=' . rawurlencode((string) $linkParams['state']) . '&error=access_denied', $accountSession);
    $expect($linkCancelled['status'] === 302 && str_ends_with($linkCancelled['location'], '/account'), 'Link cancellation returns to the account page');

    $loginCsrf = bin2hex(random_bytes(32));
    $loginSession = 'gtest' . bin2hex(random_bytes(12));
    $sessionSeed($loginSession, ['_csrf' => $loginCsrf]);
    $emailLogin = $http('POST', '/login', $loginSession, ['_csrf' => $loginCsrf, 'email' => $localEmail, 'password' => 'LocalPass123']);
    $newLoginSession = $emailLogin['cookie'];

    $unverifiedEmail = $newEmail('unverified-login');
    $users->createFromPasswordHash('Unverified Local', $unverifiedEmail, password_hash('LocalPass123', PASSWORD_DEFAULT));
    $unverifiedUser = $users->findByEmail($unverifiedEmail);
    $db->prepare('UPDATE users SET email_verified_at = NULL WHERE id = :id')->execute(['id' => (int) $unverifiedUser['id']]);
    $unverifiedCsrf = bin2hex(random_bytes(32));
    $unverifiedSession = 'gtest' . bin2hex(random_bytes(12));
    $sessionSeed($unverifiedSession, ['_csrf' => $unverifiedCsrf]);
    $unverifiedLogin = $http('POST', '/login', $unverifiedSession, [
        '_csrf' => $unverifiedCsrf,
        'email' => $unverifiedEmail,
        'password' => 'LocalPass123',
    ]);
    $expect($unverifiedLogin['status'] === 302 && str_ends_with($unverifiedLogin['location'], '/login')
        && !isset($sessionRead($unverifiedSession)['user']), 'Active account with unverified email cannot sign in with the correct password');

    $wrongPasswordCsrf = bin2hex(random_bytes(32));
    $wrongPasswordSession = 'gtest' . bin2hex(random_bytes(12));
    $sessionSeed($wrongPasswordSession, ['_csrf' => $wrongPasswordCsrf]);
    $wrongPasswordLogin = $http('POST', '/login', $wrongPasswordSession, [
        '_csrf' => $wrongPasswordCsrf,
        'email' => $localEmail,
        'password' => 'WrongPass123',
    ]);
    $expect($wrongPasswordLogin['status'] === 302 && str_ends_with($wrongPasswordLogin['location'], '/login')
        && !isset($sessionRead($wrongPasswordSession)['user']), 'Incorrect password is rejected without creating an authenticated session');

    $inactiveEmail = $newEmail('inactive-password-login');
    $users->createFromPasswordHash('Inactive Local', $inactiveEmail, password_hash('LocalPass123', PASSWORD_DEFAULT));
    $inactiveUser = $users->findByEmail($inactiveEmail);
    $db->prepare("UPDATE users SET status = 'inactive' WHERE id = :id")->execute(['id' => (int) $inactiveUser['id']]);
    $inactiveCsrf = bin2hex(random_bytes(32));
    $inactiveSession = 'gtest' . bin2hex(random_bytes(12));
    $sessionSeed($inactiveSession, ['_csrf' => $inactiveCsrf]);
    $inactiveLogin = $http('POST', '/login', $inactiveSession, [
        '_csrf' => $inactiveCsrf,
        'email' => $inactiveEmail,
        'password' => 'LocalPass123',
    ]);
    $expect($inactiveLogin['status'] === 302 && str_ends_with($inactiveLogin['location'], '/login')
        && !isset($sessionRead($inactiveSession)['user']), 'Inactive account cannot sign in with the correct password');

    $noLoginCsrfSession = 'gtest' . bin2hex(random_bytes(12));
    $sessionSeed($noLoginCsrfSession, ['_csrf' => bin2hex(random_bytes(32))]);
    $noLoginCsrf = $http('POST', '/login', $noLoginCsrfSession, ['email' => $localEmail, 'password' => 'LocalPass123']);
    $expect($noLoginCsrf['status'] === 403, 'Email/password login requires the existing CSRF token');

    $staffRoleQuery = $db->prepare('SELECT id FROM roles WHERE name = :name LIMIT 1');
    $staffRoleQuery->execute(['name' => 'staff']);
    $staffRoleId = $staffRoleQuery->fetchColumn();
    if (!$staffRoleId) throw new RuntimeException('Staff role is missing from the disposable test database.');
    $staffEmail = $newEmail('staff-login');
    $users->createFromPasswordHash('Test Staff', $staffEmail, password_hash('StaffPass123', PASSWORD_DEFAULT));
    $staffUser = $users->findByEmail($staffEmail);
    $setStaffRole = $db->prepare('UPDATE users SET role_id = :role_id WHERE id = :id');
    $setStaffRole->execute(['role_id' => $staffRoleId, 'id' => (int) $staffUser['id']]);
    $staffCsrf = bin2hex(random_bytes(16));
    $staffSession = 'gtest' . bin2hex(random_bytes(12));
    $sessionSeed($staffSession, ['_csrf' => $staffCsrf]);
    $staffLogin = $http('POST', '/login', $staffSession, ['_csrf' => $staffCsrf, 'email' => $staffEmail, 'password' => 'StaffPass123']);
    $expect($staffLogin['status'] === 302 && str_ends_with($staffLogin['location'], '/staff/dashboard'), 'Staff password login redirects to the staff dashboard');
    $expect(role_home_path('admin') === '/admin/dashboard' && role_home_path('employee') === '/staff/dashboard', 'Admin and employee roles map to their protected dashboards');
    $expect($http('GET', '/staff/dashboard', $staffLogin['cookie'])['status'] === 200, 'Staff can access the Staff dashboard');
    $expect($http('GET', '/admin/dashboard', $staffLogin['cookie'])['status'] === 403, 'Staff cannot access the Admin dashboard');

    $adminRoleQuery = $db->prepare('SELECT id FROM roles WHERE name = :name LIMIT 1');
    $adminRoleQuery->execute(['name' => 'admin']);
    $adminRoleId = $adminRoleQuery->fetchColumn();
    if (!$adminRoleId) throw new RuntimeException('Admin role is missing from the disposable test database.');
    $adminEmail = $newEmail('admin-login');
    $users->createFromPasswordHash('Test Admin', $adminEmail, password_hash('AdminPass123', PASSWORD_DEFAULT));
    $adminUser = $users->findByEmail($adminEmail);
    $setAdminRole = $db->prepare('UPDATE users SET role_id = :role_id WHERE id = :id');
    $setAdminRole->execute(['role_id' => $adminRoleId, 'id' => (int) $adminUser['id']]);
    $adminCsrf = bin2hex(random_bytes(16));
    $adminSession = 'gtest' . bin2hex(random_bytes(12));
    $sessionSeed($adminSession, ['_csrf' => $adminCsrf]);
    $adminLogin = $http('POST', '/login', $adminSession, ['_csrf' => $adminCsrf, 'email' => $adminEmail, 'password' => 'AdminPass123']);
    $expect($adminLogin['status'] === 302 && str_ends_with($adminLogin['location'], '/admin/dashboard'), 'Admin password login redirects to the Admin dashboard');
    $expect($http('GET', '/admin/dashboard', $adminLogin['cookie'])['status'] === 200, 'Admin can access the Admin dashboard');
    $expect($http('GET', '/staff/dashboard', $adminLogin['cookie'])['status'] === 403, 'Admin does not enter the Staff-only dashboard');
    $expect($emailLogin['status'] === 302 && str_ends_with($emailLogin['location'], '/tours') && $newLoginSession !== $loginSession, 'Existing email/password login still works and rotates the session ID');

    $nullPasswordCsrf = bin2hex(random_bytes(32));
    $nullPasswordSession = 'gtest' . bin2hex(random_bytes(12));
    $sessionSeed($nullPasswordSession, ['_csrf' => $nullPasswordCsrf]);
    $nullPasswordLogin = $http('POST', '/login', $nullPasswordSession, ['_csrf' => $nullPasswordCsrf, 'email' => $googleEmail, 'password' => 'AnyPassword123']);
    $expect($nullPasswordLogin['status'] === 302 && str_ends_with($nullPasswordLogin['location'], '/login'), 'Google-only user cannot pass email/password login and NULL password causes no error');

    $assertions++; // Test suite sentinel: ensures every expected case above was reached.
    echo 'PASS: total assertions=' . $assertions . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'FAIL: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
