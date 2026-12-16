<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/Services/GoogleOAuthService.php';
require_once __DIR__ . '/../app/Controllers/GoogleAuthController.php';

if (!getenv('OPENSSL_CONF')) {
    $opensslConfig = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . 'extras' . DIRECTORY_SEPARATOR . 'ssl' . DIRECTORY_SEPARATOR . 'openssl.cnf';
    if (is_file($opensslConfig)) putenv('OPENSSL_CONF=' . $opensslConfig);
}

$passed = 0;
$failed = 0;
$assert = static function (bool $condition, string $name) use (&$passed, &$failed): void {
    if ($condition) {
        $passed++;
        echo "PASS {$name}\n";
    } else {
        $failed++;
        echo "FAIL {$name}\n";
    }
};
$encode = static fn (string $value): string => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');

$configuration = [
    'client_id' => 'mock-flyhigh-client-id',
    'client_secret' => 'mock-flyhigh-client-secret',
    'redirect_uri' => 'http://127.0.0.1:8000/auth/google/callback',
];
$state = bin2hex(random_bytes(32));
$nonce = bin2hex(random_bytes(32));
$verifier = bin2hex(random_bytes(32));

$assert(!(new GoogleOAuthService(['client_id' => '', 'client_secret' => '', 'redirect_uri' => '']))->isConfigured(), 'incomplete OAuth config is disabled');
$assert((new GoogleOAuthService($configuration))->isConfigured(), 'local callback URI accepted');
$invalidRedirect = $configuration;
$invalidRedirect['redirect_uri'] = 'http://example.com/auth/google/callback';
$assert(!(new GoogleOAuthService($invalidRedirect))->isConfigured(), 'insecure non-local HTTP callback rejected');

$url = (new GoogleOAuthService($configuration))->createAuthorizationUrl($state, $nonce, $verifier);
$query = [];
parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
$assert(($query['response_type'] ?? '') === 'code' && ($query['state'] ?? '') === $state
    && ($query['nonce'] ?? '') === $nonce && ($query['code_challenge_method'] ?? '') === 'S256'
    && isset($query['code_challenge']) && !isset($query['client_secret']), 'authorization URL includes OIDC state nonce and PKCE only');

$key = openssl_pkey_new();
if ($key === false) {
    echo "FAIL test RSA key generated; set OPENSSL_CONF before starting PHP CLI\n";
    exit(1);
}
$details = is_resource($key) || $key instanceof OpenSSLAsymmetricKey ? openssl_pkey_get_details($key) : false;
$assert(is_array($details) && isset($details['rsa']['n'], $details['rsa']['e']), 'test RSA key generated');
if (!is_array($details) || !isset($details['rsa']['n'], $details['rsa']['e'])) exit(1);
$jwk = [
    'kty' => 'RSA', 'kid' => 'mock-key-1', 'use' => 'sig', 'alg' => 'RS256',
    'n' => $encode($details['rsa']['n']), 'e' => $encode($details['rsa']['e']),
];
$sign = static function (array $claims, $privateKey) use ($encode): string {
    $header = $encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT', 'kid' => 'mock-key-1'], JSON_THROW_ON_ERROR));
    $payload = $encode(json_encode($claims, JSON_THROW_ON_ERROR));
    $input = $header . '.' . $payload;
    openssl_sign($input, $signature, $privateKey, OPENSSL_ALGO_SHA256);
    return $input . '.' . $encode($signature);
};
$validClaims = [
    'iss' => 'https://accounts.google.com',
    'aud' => $configuration['client_id'],
    'exp' => time() + 300,
    'iat' => time(),
    'nonce' => $nonce,
    'sub' => 'mock-google-subject-123',
    'email' => 'verified@example.invalid',
    'email_verified' => true,
    'name' => 'FlyHigh Test User',
    'picture' => 'https://example.invalid/avatar.jpg',
];
$makeService = static function (string $jwt, array $signingJwk) use ($configuration): GoogleOAuthService {
    $transport = static function (string $url, string $method, array $headers, ?string $body) use ($jwt, $signingJwk): array {
        if ($url === 'https://oauth2.googleapis.com/token' && $method === 'POST') {
            return ['status' => 200, 'body' => json_encode(['id_token' => $jwt], JSON_THROW_ON_ERROR)];
        }
        if ($url === 'https://www.googleapis.com/oauth2/v3/certs' && $method === 'GET') {
            return ['status' => 200, 'body' => json_encode(['keys' => [$signingJwk]], JSON_THROW_ON_ERROR)];
        }
        return ['status' => 404, 'body' => '{}'];
    };
    return new GoogleOAuthService($configuration, $transport);
};

$validJwt = $sign($validClaims, $key);
$identity = $makeService($validJwt, $jwk)->exchangeCodeAndVerify('mock-code', $nonce, $verifier);
$assert(($identity['sub'] ?? '') === 'mock-google-subject-123' && ($identity['email_verified'] ?? false) === true
    && ($identity['email'] ?? '') === 'verified@example.invalid', 'mock exchange verifies signature and returns verified identity');

$assert((static function () use ($validClaims, $sign, $key, $jwk, $makeService, $nonce, $verifier): bool {
    $claims = $validClaims; $claims['aud'] = 'wrong-client';
    try { $makeService($sign($claims, $key), $jwk)->exchangeCodeAndVerify('mock-code', $nonce, $verifier); return false; }
    catch (Throwable) { return true; }
})(), 'wrong audience rejected');
$assert((static function () use ($validClaims, $sign, $key, $jwk, $makeService, $nonce, $verifier): bool {
    $claims = $validClaims; $claims['exp'] = time() - 1;
    try { $makeService($sign($claims, $key), $jwk)->exchangeCodeAndVerify('mock-code', $nonce, $verifier); return false; }
    catch (Throwable) { return true; }
})(), 'expired token rejected');
$assert((static function () use ($validClaims, $sign, $key, $jwk, $makeService, $nonce, $verifier): bool {
    $claims = $validClaims; $claims['email_verified'] = false;
    try { $makeService($sign($claims, $key), $jwk)->exchangeCodeAndVerify('mock-code', $nonce, $verifier); return false; }
    catch (Throwable) { return true; }
})(), 'unverified email rejected');
$assert((static function () use ($validClaims, $sign, $key, $jwk, $makeService, $nonce, $verifier): bool {
    $claims = $validClaims; $claims['nonce'] = bin2hex(random_bytes(32));
    try { $makeService($sign($claims, $key), $jwk)->exchangeCodeAndVerify('mock-code', $nonce, $verifier); return false; }
    catch (Throwable) { return true; }
})(), 'wrong nonce rejected');
$wrongKey = openssl_pkey_new();
if ($wrongKey === false) {
    echo "FAIL second test RSA key generated; set OPENSSL_CONF before starting PHP CLI\n";
    exit(1);
}
$assert((static function () use ($validClaims, $sign, $wrongKey, $jwk, $makeService, $nonce, $verifier): bool {
    try { $makeService($sign($validClaims, $wrongKey), $jwk)->exchangeCodeAndVerify('mock-code', $nonce, $verifier); return false; }
    catch (Throwable) { return true; }
})(), 'invalid RSA signature rejected');

$controller = new GoogleAuthController(new GoogleOAuthService($configuration));
$consume = new ReflectionMethod(GoogleAuthController::class, 'consumePendingAuthorization');
$consume->setAccessible(true);
$pending = [
    'state_hash' => hash('sha256', $state), 'nonce' => $nonce, 'code_verifier' => $verifier,
    'intent' => 'login', 'source' => 'login', 'user_id' => null, 'created_at' => time(),
];
$_SESSION = ['_google_oauth_pending' => $pending];
$_GET = ['state' => $state];
$consumed = $consume->invoke($controller);
$assert(is_array($consumed) && !isset($_SESSION['_google_oauth_pending']), 'valid OAuth state is consumed once');
$assert($consume->invoke($controller) === null, 'replayed OAuth state is rejected');
$_SESSION = ['_google_oauth_pending' => $pending];
$_GET = ['state' => bin2hex(random_bytes(32))];
$assert($consume->invoke($controller) === null && isset($_SESSION['_google_oauth_pending']), 'mismatched OAuth state is rejected without consuming pending state');
$expired = $pending; $expired['created_at'] = time() - 601;
$_SESSION = ['_google_oauth_pending' => $expired];
$_GET = ['state' => $state];
$assert($consume->invoke($controller) === null && !isset($_SESSION['_google_oauth_pending']), 'expired OAuth state is rejected and cleared');

echo "RESULT passed={$passed} failed={$failed}\n";
exit($failed === 0 ? 0 : 1);
