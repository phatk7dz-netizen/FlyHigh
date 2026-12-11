<?php
declare(strict_types=1);

final class GoogleOAuthService
{
    private const JWT_CLOCK_SKEW_SECONDS = 60;

    private string $clientId;
    private string $clientSecret;
    private string $redirectUri;

    public function __construct()
    {
        $this->clientId = trim((string) (getenv('GOOGLE_CLIENT_ID') ?: ''));
        $this->clientSecret = trim((string) (getenv('GOOGLE_CLIENT_SECRET') ?: ''));
        $this->redirectUri = trim((string) (getenv('GOOGLE_REDIRECT_URI') ?: ''));
    }

    public function isConfigured(): bool
    {
        return $this->configurationIssue() === null;
    }

    public function configurationIssue(): ?string
    {
        if ($this->clientId === '') return 'missing_client_id';
        if ($this->clientSecret === '') return 'missing_client_secret';
        if ($this->redirectUri === '') return 'missing_redirect_uri';

        $parts = parse_url($this->redirectUri);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) return 'invalid_redirect_uri';
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) return 'invalid_redirect_uri';

        $scheme = strtolower((string) $parts['scheme']);
        $host = strtolower(trim((string) $parts['host'], '[]'));
        if (!in_array($scheme, ['http', 'https'], true)) return 'invalid_redirect_uri';
        if ($scheme === 'http' && !in_array($host, ['localhost', '127.0.0.1', '::1'], true)) return 'insecure_redirect_uri';

        return null;
    }

    public function createAuthorizationUrl(string $state, string $nonce, string $codeVerifier): string
    {
        if (!preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $codeVerifier)) {
            throw new RuntimeException('Invalid OAuth PKCE verifier.');
        }
        if (!$this->isConfigured()) throw new RuntimeException('Google OAuth is not configured.');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
        $query = http_build_query([
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ], '', '&', PHP_QUERY_RFC3986);
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . $query;
    }

    /** @return array{sub:string,email:string,name:string,avatar_url:?string,email_verified:true} */
    public function exchangeCodeAndVerify(string $code, string $expectedNonce, string $codeVerifier): array
    {
        if ($code === '' || strlen($code) > 4096) throw new RuntimeException('Invalid Google authorization response.');
        if (!preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $codeVerifier)) throw new RuntimeException('Invalid OAuth PKCE verifier.');

        try {
            $http = new \GuzzleHttp\Client(['connect_timeout' => 5, 'timeout' => 12, 'verify' => true]);
            $response = $http->post('https://oauth2.googleapis.com/token', [
                'http_errors' => false,
                'form_params' => [
                    'code' => $code,
                    'client_id' => $this->clientId,
                    'client_secret' => $this->clientSecret,
                    'redirect_uri' => $this->redirectUri,
                    'grant_type' => 'authorization_code',
                    'code_verifier' => $codeVerifier,
                ],
            ]);
            $tokens = json_decode((string) $response->getBody(), true);
            if ($response->getStatusCode() >= 400 || !is_array($tokens) || !empty($tokens['error'])) {
                $errorCode = is_array($tokens) ? $this->safeOAuthErrorCode($tokens['error'] ?? null) : 'invalid_response';
                error_log('Google OAuth stage=token_exchange result=rejected oauth_error=' . $errorCode);
                throw new RuntimeException('Google token exchange failed.');
            }
        } catch (Throwable $e) {
            if ($e instanceof RuntimeException && $e->getMessage() === 'Google token exchange failed.') throw $e;
            $this->logRequestFailure('token_exchange', $e);
            throw new RuntimeException('Google token exchange failed.', 0, $e);
        }
        if (!is_string($tokens['id_token'] ?? null)) {
            error_log('Google OAuth stage=token_exchange result=rejected reason=id_token_missing');
            throw new RuntimeException('Google token response did not contain an ID token.');
        }

        $previousJwtLeeway = \Firebase\JWT\JWT::$leeway;
        try {
            // Google issues tokens using its own clock; tolerate small local clock drift.
            // The exp claim is checked strictly below after signature verification.
            \Firebase\JWT\JWT::$leeway = max($previousJwtLeeway, self::JWT_CLOCK_SKEW_SECONDS);
            $claims = (new \Google\Auth\AccessToken())->verify($tokens['id_token'], [
                'audience' => $this->clientId,
                'issuer' => 'https://accounts.google.com',
                'throwException' => true,
            ]);
        } catch (\Firebase\JWT\BeforeValidException $e) {
            error_log('Google OAuth stage=id_token_verification result=rejected reason=token_not_yet_valid');
            throw $e;
        } catch (GuzzleHttp\Exception\RequestException $e) {
            $this->logRequestFailure('id_token_verification', $e);
            throw $e;
        } catch (Throwable $e) {
            error_log(sprintf(
                'Google OAuth stage=id_token_verification result=verification_error exception=%s reason=%s',
                get_class($e),
                $this->safeVerificationFailure($e)
            ));
            throw $e;
        } finally {
            \Firebase\JWT\JWT::$leeway = $previousJwtLeeway;
        }
        if (!is_array($claims)) {
            error_log('Google OAuth stage=id_token_verification result=rejected reason=signature_or_standard_claims');
            throw new RuntimeException('Google ID token verification failed.');
        }

        $issuer = $claims['iss'] ?? null;
        $audience = $claims['aud'] ?? null;
        $expiresAt = filter_var($claims['exp'] ?? null, FILTER_VALIDATE_INT);
        $issuedAt = filter_var($claims['iat'] ?? null, FILTER_VALIDATE_INT);
        $claimFailure = null;
        if (!in_array($issuer, ['https://accounts.google.com', 'accounts.google.com'], true)) $claimFailure = 'issuer';
        elseif (!is_string($audience) || !hash_equals($this->clientId, $audience)) $claimFailure = 'audience';
        elseif ($expiresAt === false || $expiresAt <= time()) $claimFailure = 'expiration';
        elseif ($issuedAt === false || $issuedAt > time() + self::JWT_CLOCK_SKEW_SECONDS) $claimFailure = 'issued_at';
        elseif (isset($claims['azp']) && $claims['azp'] !== $this->clientId) $claimFailure = 'authorized_party';
        elseif (!is_string($claims['nonce'] ?? null) || !hash_equals($expectedNonce, $claims['nonce'])) $claimFailure = 'nonce';
        if ($claimFailure !== null) {
            error_log('Google OAuth stage=id_token_claims result=rejected reason=' . $claimFailure);
            throw new RuntimeException('Google ID token claims are invalid.');
        }

        $subject = $claims['sub'] ?? null;
        $email = $claims['email'] ?? null;
        $verified = $claims['email_verified'] ?? false;
        $emailIsVerified = $verified === true || $verified === 'true' || $verified === 1 || $verified === '1';
        if (!$emailIsVerified) {
            error_log('Google OAuth stage=id_token_claims result=rejected reason=email_not_verified');
            throw new RuntimeException('Google account does not provide a verified email.');
        }
        if (!is_string($subject) || $subject === '' || strlen($subject) > 255
            || !is_string($email) || strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            error_log('Google OAuth stage=id_token_claims result=rejected reason=identity_fields');
            throw new RuntimeException('Google account does not provide a verified email.');
        }

        $name = trim((string) ($claims['name'] ?? ''));
        if ($name === '') $name = strstr($email, '@', true) ?: $email;
        if (preg_match_all('/./us', $name, $characters) === false || count($characters[0]) > 150) {
            error_log('Google OAuth stage=id_token_claims result=rejected reason=profile_name');
            throw new RuntimeException('Google profile name is invalid.');
        }

        $avatarUrl = $claims['picture'] ?? null;
        if (!is_string($avatarUrl) || strlen($avatarUrl) > 512 || !filter_var($avatarUrl, FILTER_VALIDATE_URL)
            || strtolower((string) parse_url($avatarUrl, PHP_URL_SCHEME)) !== 'https') {
            $avatarUrl = null;
        }

        return [
            'sub' => $subject,
            'email' => $email,
            'name' => $name,
            'avatar_url' => $avatarUrl,
            'email_verified' => true,
        ];
    }

    private function logRequestFailure(string $stage, Throwable $e): void
    {
        $status = 'none';
        $oauthError = 'none';
        // Guzzle's RequestException does not define hasResponse(); only response
        // exceptions expose getResponse(). ConnectException has no HTTP response.
        if ($e instanceof GuzzleHttp\Exception\BadResponseException) {
            $response = $e->getResponse();
            $status = (string) $response->getStatusCode();
            $body = (string) $response->getBody();
            $decoded = json_decode($body, true);
            $oauthError = $this->safeOAuthErrorCode(is_array($decoded) ? ($decoded['error'] ?? null) : null);
        }

        error_log(sprintf(
            'Google OAuth stage=%s result=request_failed exception=%s http_status=%s oauth_error=%s',
            $stage,
            get_class($e),
            $status,
            $oauthError
        ));
    }

    private function safeOAuthErrorCode(mixed $error): string
    {
        $allowed = [
            'access_denied', 'invalid_client', 'invalid_grant', 'invalid_request', 'invalid_scope',
            'invalid_token', 'server_error', 'temporarily_unavailable', 'unauthorized_client',
            'unsupported_grant_type',
        ];
        return is_string($error) && in_array($error, $allowed, true) ? $error : 'other';
    }

    private function safeVerificationFailure(Throwable $error): string
    {
        $message = strtolower($error->getMessage());
        foreach ([
            'phpseclib' => 'verifier_dependency',
            'retrieve verification certificates' => 'google_signing_keys_unavailable',
            'audience' => 'audience_mismatch',
            'issuer' => 'issuer_mismatch',
            'expired' => 'token_expired',
            'signature' => 'signature_invalid',
            'kid' => 'signing_key_missing',
        ] as $needle => $reason) {
            if (str_contains($message, $needle)) return $reason;
        }
        return 'verification_failed';
    }

}
