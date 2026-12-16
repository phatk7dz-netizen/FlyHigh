<?php
declare(strict_types=1);

/** Server-side Google OAuth and OpenID Connect verification for the client MVC app. */
final class GoogleOAuthService
{
    private const AUTHORIZATION_ENDPOINT = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';
    private const JWKS_ENDPOINT = 'https://www.googleapis.com/oauth2/v3/certs';
    private const CLOCK_SKEW_SECONDS = 60;

    private string $clientId;
    private string $clientSecret;
    private string $redirectUri;
    private $httpTransport;

    /** The optional transport/config parameters exist for deterministic tests; production uses server environment and cURL. */
    public function __construct(array $configuration = [], ?callable $httpTransport = null)
    {
        $this->clientId = trim((string) ($configuration['client_id'] ?? getenv('GOOGLE_CLIENT_ID') ?: ''));
        $this->clientSecret = trim((string) ($configuration['client_secret'] ?? getenv('GOOGLE_CLIENT_SECRET') ?: ''));
        $this->redirectUri = trim((string) ($configuration['redirect_uri'] ?? getenv('GOOGLE_REDIRECT_URI') ?: ''));
        $this->httpTransport = $httpTransport;
    }

    public function isConfigured(): bool
    {
        return $this->configurationIssue() === null;
    }

    /** Returns a safe category, never a configured value. */
    public function configurationIssue(): ?string
    {
        if ($this->clientId === '') return 'missing_client_id';
        if ($this->clientSecret === '') return 'missing_client_secret';
        if ($this->redirectUri === '') return 'missing_redirect_uri';

        $parts = parse_url($this->redirectUri);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            return 'invalid_redirect_uri';
        }
        $scheme = strtolower((string) $parts['scheme']);
        $host = strtolower(trim((string) $parts['host'], '[]'));
        if (!in_array($scheme, ['https', 'http'], true)) return 'invalid_redirect_uri';
        if ($scheme === 'http' && !in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            return 'insecure_redirect_uri';
        }
        if (($parts['path'] ?? '') === '' || !str_ends_with((string) $parts['path'], '/auth/google/callback')) {
            return 'invalid_redirect_uri';
        }
        return null;
    }

    public function createAuthorizationUrl(string $state, string $nonce, string $codeVerifier): string
    {
        $this->assertConfigured();
        if (!preg_match('/^[a-f0-9]{64}$/D', $state) || !preg_match('/^[a-f0-9]{64}$/D', $nonce)
            || !preg_match('/^[A-Za-z0-9._~-]{43,128}$/D', $codeVerifier)) {
            throw new RuntimeException('Invalid OAuth request state.');
        }
        $parameters = [
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => self::base64UrlEncode(hash('sha256', $codeVerifier, true)),
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ];
        return self::AUTHORIZATION_ENDPOINT . '?' . http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);
    }

    /** @return array{sub:string,email:string,name:string,avatar_url:?string,email_verified:true} */
    public function exchangeCodeAndVerify(string $code, string $expectedNonce, string $codeVerifier): array
    {
        $this->assertConfigured();
        if ($code === '' || strlen($code) > 4096 || !preg_match('/^[a-f0-9]{64}$/D', $expectedNonce)
            || !preg_match('/^[A-Za-z0-9._~-]{43,128}$/D', $codeVerifier)) {
            throw new RuntimeException('Invalid Google authorization response.');
        }

        $response = $this->request(self::TOKEN_ENDPOINT, 'POST', [
            'Accept: application/json',
            'Content-Type: application/x-www-form-urlencoded',
        ], http_build_query([
            'code' => $code,
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'redirect_uri' => $this->redirectUri,
            'grant_type' => 'authorization_code',
            'code_verifier' => $codeVerifier,
        ], '', '&', PHP_QUERY_RFC3986));

        $tokens = json_decode($response['body'], true);
        if ($response['status'] < 200 || $response['status'] >= 300 || !is_array($tokens)
            || !is_string($tokens['id_token'] ?? null)) {
            $errorCode = is_array($tokens) ? self::safeErrorCode($tokens['error'] ?? null) : 'invalid_response';
            error_log('Google OAuth stage=token_exchange result=rejected http_status=' . $response['status'] . ' error=' . $errorCode);
            throw new RuntimeException('Google token exchange failed.');
        }
        return $this->verifyIdToken($tokens['id_token'], $expectedNonce);
    }

    /** @return array{sub:string,email:string,name:string,avatar_url:?string,email_verified:true} */
    private function verifyIdToken(string $token, string $expectedNonce): array
    {
        if (strlen($token) > 16384) throw new RuntimeException('Google ID token is invalid.');
        $parts = explode('.', $token);
        if (count($parts) !== 3) throw new RuntimeException('Google ID token is invalid.');
        [$encodedHeader, $encodedClaims, $encodedSignature] = $parts;
        $header = json_decode(self::base64UrlDecode($encodedHeader), true);
        $claims = json_decode(self::base64UrlDecode($encodedClaims), true);
        $signature = self::base64UrlDecode($encodedSignature);
        if (!is_array($header) || !is_array($claims) || ($header['alg'] ?? null) !== 'RS256'
            || !is_string($header['kid'] ?? null) || $header['kid'] === '' || $signature === '') {
            throw new RuntimeException('Google ID token is invalid.');
        }

        $key = $this->findSigningKey($header['kid']);
        $publicKey = self::jwkToPem($key);
        $verified = openssl_verify($encodedHeader . '.' . $encodedClaims, $signature, $publicKey, OPENSSL_ALGO_SHA256);
        if ($verified !== 1) {
            error_log('Google OAuth stage=id_token_verification result=rejected reason=signature');
            throw new RuntimeException('Google ID token signature is invalid.');
        }

        $now = time();
        $audience = $claims['aud'] ?? null;
        $audiences = is_string($audience) ? [$audience] : (is_array($audience) ? $audience : []);
        $expiration = filter_var($claims['exp'] ?? null, FILTER_VALIDATE_INT);
        $issuedAt = filter_var($claims['iat'] ?? null, FILTER_VALIDATE_INT);
        $notBefore = isset($claims['nbf']) ? filter_var($claims['nbf'], FILTER_VALIDATE_INT) : null;
        $failure = null;
        if (!in_array($claims['iss'] ?? null, ['https://accounts.google.com', 'accounts.google.com'], true)) $failure = 'issuer';
        elseif (!in_array($this->clientId, $audiences, true)) $failure = 'audience';
        elseif (count($audiences) > 1 && ($claims['azp'] ?? null) !== $this->clientId) $failure = 'authorized_party';
        elseif (isset($claims['azp']) && $claims['azp'] !== $this->clientId) $failure = 'authorized_party';
        elseif ($expiration === false || $expiration <= $now) $failure = 'expiration';
        elseif ($issuedAt === false || $issuedAt > $now + self::CLOCK_SKEW_SECONDS) $failure = 'issued_at';
        elseif ($notBefore !== null && ($notBefore === false || $notBefore > $now + self::CLOCK_SKEW_SECONDS)) $failure = 'not_before';
        elseif (!is_string($claims['nonce'] ?? null) || !hash_equals($expectedNonce, $claims['nonce'])) $failure = 'nonce';
        if ($failure !== null) {
            error_log('Google OAuth stage=id_token_claims result=rejected reason=' . $failure);
            throw new RuntimeException('Google ID token claims are invalid.');
        }

        $subject = $claims['sub'] ?? null;
        $email = $claims['email'] ?? null;
        if (!is_string($subject) || $subject === '' || strlen($subject) > 255
            || !is_string($email) || strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || ($claims['email_verified'] ?? false) !== true) {
            error_log('Google OAuth stage=id_token_claims result=rejected reason=identity');
            throw new RuntimeException('Google account does not provide a verified email.');
        }

        $name = trim(is_string($claims['name'] ?? null) ? $claims['name'] : '');
        if ($name === '') $name = strstr($email, '@', true) ?: $email;
        if (preg_match_all('/./us', $name, $characters) === false || count($characters[0]) > 150) {
            throw new RuntimeException('Google profile name is invalid.');
        }
        $avatarUrl = $claims['picture'] ?? null;
        if (!is_string($avatarUrl) || strlen($avatarUrl) > 512 || !filter_var($avatarUrl, FILTER_VALIDATE_URL)
            || strtolower((string) parse_url($avatarUrl, PHP_URL_SCHEME)) !== 'https') {
            $avatarUrl = null;
        }
        return [
            'sub' => $subject,
            'email' => strtolower($email),
            'name' => $name,
            'avatar_url' => $avatarUrl,
            'email_verified' => true,
        ];
    }

    private function findSigningKey(string $kid): array
    {
        $response = $this->request(self::JWKS_ENDPOINT, 'GET', ['Accept: application/json'], null);
        $set = json_decode($response['body'], true);
        if ($response['status'] < 200 || $response['status'] >= 300 || !is_array($set) || !is_array($set['keys'] ?? null)) {
            error_log('Google OAuth stage=jwks result=request_failed http_status=' . $response['status']);
            throw new RuntimeException('Google signing keys are unavailable.');
        }
        foreach ($set['keys'] as $key) {
            if (is_array($key) && ($key['kid'] ?? null) === $kid && ($key['kty'] ?? null) === 'RSA'
                && (!isset($key['use']) || $key['use'] === 'sig') && (!isset($key['alg']) || $key['alg'] === 'RS256')) {
                return $key;
            }
        }
        error_log('Google OAuth stage=jwks result=rejected reason=kid_not_found');
        throw new RuntimeException('Google signing key was not found.');
    }

    private function request(string $url, string $method, array $headers, ?string $body): array
    {
        if ($this->httpTransport !== null) {
            $response = ($this->httpTransport)($url, $method, $headers, $body);
            if (!is_array($response) || !is_int($response['status'] ?? null) || !is_string($response['body'] ?? null)) {
                throw new RuntimeException('Google OAuth transport returned an invalid response.');
            }
            return $response;
        }
        if (!function_exists('curl_init')) throw new RuntimeException('The PHP cURL extension is required for Google OAuth.');

        $handle = curl_init($url);
        if ($handle === false) throw new RuntimeException('Google OAuth connection could not be initialized.');
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ];
        if ($method === 'POST') {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = $body ?? '';
        }
        curl_setopt_array($handle, $options);
        $responseBody = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $failed = $responseBody === false;
        curl_close($handle);
        if ($failed || !is_string($responseBody)) {
            error_log('Google OAuth stage=http result=network_error method=' . $method);
            throw new RuntimeException('Google OAuth network request failed.');
        }
        return ['status' => $status, 'body' => $responseBody];
    }

    private function assertConfigured(): void
    {
        $issue = $this->configurationIssue();
        if ($issue !== null) throw new RuntimeException('Google OAuth is not configured: ' . $issue);
    }

    private static function safeErrorCode(mixed $error): string
    {
        $allowed = ['access_denied', 'invalid_client', 'invalid_grant', 'invalid_request', 'invalid_scope', 'server_error', 'temporarily_unavailable', 'unauthorized_client'];
        return is_string($error) && in_array($error, $allowed, true) ? $error : 'other';
    }

    private static function jwkToPem(array $key): string
    {
        $modulus = self::base64UrlDecode((string) ($key['n'] ?? ''));
        $exponent = self::base64UrlDecode((string) ($key['e'] ?? ''));
        if ($modulus === '' || $exponent === '') throw new RuntimeException('Google RSA key is invalid.');
        $rsaKey = self::der(0x30, self::derInteger($modulus) . self::derInteger($exponent));
        $algorithm = hex2bin('300d06092a864886f70d0101010500');
        if (!is_string($algorithm)) throw new RuntimeException('OpenSSL key encoding failed.');
        $spki = self::der(0x30, $algorithm . self::der(0x03, "\0" . $rsaKey));
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    private static function derInteger(string $value): string
    {
        $value = ltrim($value, "\0");
        if ($value === '') $value = "\0";
        if ((ord($value[0]) & 0x80) !== 0) $value = "\0" . $value;
        return self::der(0x02, $value);
    }

    private static function der(int $tag, string $value): string
    {
        $length = strlen($value);
        if ($length < 128) $encodedLength = chr($length);
        else {
            $bytes = '';
            for ($remaining = $length; $remaining > 0; $remaining >>= 8) $bytes = chr($remaining & 0xff) . $bytes;
            $encodedLength = chr(0x80 | strlen($bytes)) . $bytes;
        }
        return chr($tag) . $encodedLength . $value;
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $value): string
    {
        if ($value === '' || !preg_match('/^[A-Za-z0-9_-]+$/D', $value)) return '';
        $decoded = base64_decode(strtr($value, '-_', '+/') . str_repeat('=', (4 - strlen($value) % 4) % 4), true);
        return is_string($decoded) ? $decoded : '';
    }
}
