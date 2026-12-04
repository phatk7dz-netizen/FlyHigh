<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/../Models/RegistrationOtp.php';
require_once __DIR__ . '/../Services/GoogleOAuthService.php';

final class GoogleAuthController
{
    private const PENDING_KEY = '_google_oauth_pending';

    public function start(): void
    {
        $source = ($_GET['source'] ?? '') === 'register' ? 'register' : 'login';
        $this->beginAuthorization('login', $source, null);
    }

    public function startLink(): void
    {
        AuthMiddleware::handle();
        verify_csrf();
        $userId = (int) $_SESSION['user']['id'];
        $this->beginAuthorization('link', 'account', $userId);
    }

    public function callback(): void
    {
        $pending = $this->consumePendingAuthorization();
        if ($pending === null) {
            flash('error', 'Phiên xác thực Google không hợp lệ hoặc đã hết hạn. Vui lòng thử lại.');
            redirect('/login');
        }

        if (isset($_GET['error'])) {
            $providerError = $_GET['error'] === 'access_denied' ? 'access_denied' : 'other';
            error_log('Google OAuth stage=provider_callback result=error provider_error=' . $providerError);
            $message = $providerError === 'access_denied'
                ? 'Bạn đã hủy xác thực Google.'
                : 'Google không thể hoàn tất xác thực. Vui lòng thử lại.';
            $this->fail($pending, $message);
        }

        $code = $_GET['code'] ?? null;
        if (!is_string($code) || $code === '') {
            error_log('Google OAuth stage=provider_callback result=rejected reason=authorization_code_missing');
            $this->fail($pending, 'Google không trả về kết quả xác thực hợp lệ. Vui lòng thử lại.');
        }
        if ($pending['intent'] === 'link' && (int) ($_SESSION['user']['id'] ?? 0) !== (int) ($pending['user_id'] ?? 0)) {
            error_log('Google OAuth stage=account_link result=rejected reason=session_user_changed');
            $this->fail($pending, 'Phiên đăng nhập đã thay đổi. Hãy đăng nhập lại rồi thử liên kết Google.');
        }

        try {
            $identity = (new GoogleOAuthService())->exchangeCodeAndVerify($code, $pending['nonce'], $pending['code_verifier']);
            if ($pending['intent'] === 'link') {
                $this->linkGoogleAccount((int) $pending['user_id'], $identity);
            }
            $user = $this->findOrCreateGoogleUser($identity);
            if (($user['status'] ?? '') !== 'active') {
                throw new DomainException('Tài khoản FlyHigh này hiện không hoạt động. Vui lòng liên hệ hỗ trợ.');
            }
            $this->signIn($user);
        } catch (DomainException $e) {
            $this->fail($pending, $e->getMessage());
        } catch (Throwable $e) {
            $reference = bin2hex(random_bytes(4));
            $sqlState = $e instanceof PDOException ? (string)($e->errorInfo[0] ?? $e->getCode()) : 'n/a';
            $this->writeOAuthDiagnostic(sprintf('ref=%s stage=callback exception=%s sqlstate=%s', $reference, get_class($e), $sqlState));
            $this->fail($pending, 'Không thể xác minh tài khoản Google (mã ' . $reference . '). Vui lòng thử lại sau.');
        }
    }

    private function beginAuthorization(string $intent, string $source, ?int $userId): void
    {
        $oauth = new GoogleOAuthService();
        if (!$oauth->isConfigured()) {
            error_log('Google OAuth stage=config result=invalid reason=' . $oauth->configurationIssue());
            $this->fail(['intent' => $intent, 'source' => $source], 'Đăng nhập Google chưa được cấu hình. Vui lòng thử lại sau.');
        }

        $state = bin2hex(random_bytes(32));
        $nonce = bin2hex(random_bytes(32));
        $codeVerifier = bin2hex(random_bytes(32));
        try {
            $authorizationUrl = $oauth->createAuthorizationUrl($state, $nonce, $codeVerifier);
        } catch (Throwable $e) {
            $reference = bin2hex(random_bytes(4));
            $this->writeOAuthDiagnostic(sprintf('ref=%s stage=start exception=%s', $reference, get_class($e)));
            $this->fail(['intent' => $intent, 'source' => $source], 'Không thể bắt đầu xác thực Google (mã ' . $reference . '). Vui lòng thử lại sau.');
        }

        $_SESSION[self::PENDING_KEY] = [
            'state' => $state,
            'nonce' => $nonce,
            'code_verifier' => $codeVerifier,
            'intent' => $intent,
            'source' => $source,
            'user_id' => $userId,
            'created_at' => time(),
        ];
        header('Location: ' . $authorizationUrl, true, 302);
        exit;
    }

    private function consumePendingAuthorization(): ?array
    {
        $pending = $_SESSION[self::PENDING_KEY] ?? null;
        $returnedState = $_GET['state'] ?? null;
        if (!is_array($pending)) return $this->rejectPendingAuthorization('session_state_missing');
        if (!is_string($returnedState) || !is_string($pending['state'] ?? null)) return $this->rejectPendingAuthorization('state_missing');
        if (!hash_equals($pending['state'], $returnedState)) return $this->rejectPendingAuthorization('state_mismatch');
        if (!is_int($pending['created_at'] ?? null) || $pending['created_at'] > time()) return $this->rejectPendingAuthorization('state_timestamp_invalid');
        if (time() - $pending['created_at'] > 600) return $this->rejectPendingAuthorization('state_expired');
        if (!is_string($pending['nonce'] ?? null)) return $this->rejectPendingAuthorization('nonce_missing_from_session');
        if (!is_string($pending['code_verifier'] ?? null)
            || !preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $pending['code_verifier'])) {
            return $this->rejectPendingAuthorization('pkce_verifier_invalid');
        }
        if (!in_array($pending['intent'] ?? null, ['login', 'link'], true)) return $this->rejectPendingAuthorization('flow_intent_invalid');
        if ($pending['intent'] === 'link' && (!is_int($pending['user_id'] ?? null) || $pending['user_id'] < 1)) {
            return $this->rejectPendingAuthorization('link_user_missing');
        }

        unset($_SESSION[self::PENDING_KEY]);
        return $pending;
    }

    private function rejectPendingAuthorization(string $reason): ?array
    {
        error_log('Google OAuth stage=callback_state result=rejected reason=' . $reason);
        return null;
    }

    private function findOrCreateGoogleUser(array $identity): array
    {
        $db = Database::connection();
        $users = new User($db);

        try {
            $db->beginTransaction();
            $user = $users->findByGoogleId($identity['sub']);
            if ($user !== null) {
                $db->commit();
                return $user;
            }

            $existing = $users->findByEmail($identity['email']);
            if ($existing !== null) {
                if ($existing['status'] === 'active') {
                    throw new DomainException('Email này đã có tài khoản FlyHigh. Hãy đăng nhập bằng phương thức hiện tại, sau đó vào mục Tài khoản để liên kết Google.');
                }
                throw new DomainException('Tài khoản FlyHigh dùng email này hiện không hoạt động. Vui lòng liên hệ hỗ trợ.');
            }

            $pendingRegistration = (new RegistrationOtp($db))->findByEmail($identity['email']);
            if ($pendingRegistration !== null && $pendingRegistration['used_at'] === null) {
                throw new DomainException('Email này đang chờ xác minh OTP. Hãy hoàn tất đăng ký hiện tại trước khi dùng Google.');
            }

            $users->createGoogleCustomer(
                $identity['name'],
                $identity['email'],
                $identity['sub'],
                $identity['avatar_url'],
                $identity['email_verified']
            );
            $user = $users->findByGoogleId($identity['sub']);
            if ($user === null) throw new RuntimeException('Google account could not be loaded after creation.');
            $db->commit();
            return $user;
        } catch (PDOException $e) {
            if ($db->inTransaction()) $db->rollBack();
            if (!$this->isUniqueViolation($e)) throw $e;

            // Unique email and Google ID indexes make simultaneous callbacks safe.
            $winner = $users->findByGoogleId($identity['sub']);
            if ($winner !== null) return $winner;
            if ($users->findByEmail($identity['email']) !== null) {
                throw new DomainException('Email này đã có tài khoản FlyHigh. Hãy đăng nhập bằng phương thức hiện tại, sau đó vào mục Tài khoản để liên kết Google.');
            }
            throw $e;
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    private function linkGoogleAccount(int $userId, array $identity): void
    {
        $db = Database::connection();
        $users = new User($db);
        $db->beginTransaction();
        try {
            $account = $users->findForGoogleLink($userId);
            if ($account === null || $account['status'] !== 'active') {
                throw new DomainException('Tài khoản FlyHigh hiện không hoạt động. Vui lòng đăng nhập lại.');
            }
            if ($account['google_id'] !== null) {
                throw new DomainException('Tài khoản FlyHigh này đã liên kết với Google.');
            }

            $owner = $users->findByGoogleId($identity['sub']);
            if ($owner !== null) {
                throw new DomainException('Tài khoản Google này đã được liên kết với một tài khoản FlyHigh khác.');
            }
            if (!$users->linkGoogleId($userId, $identity['sub'], $identity['avatar_url'])) {
                throw new DomainException('Không thể liên kết Google lúc này. Vui lòng tải lại trang và thử lại.');
            }
            $db->commit();
        } catch (PDOException $e) {
            if ($db->inTransaction()) $db->rollBack();
            if ($this->isUniqueViolation($e)) {
                throw new DomainException('Tài khoản Google này đã được liên kết với một tài khoản FlyHigh khác.');
            }
            throw $e;
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }

        session_regenerate_id(true);
        regenerate_csrf_token();
        flash('success', 'Đã liên kết tài khoản Google với FlyHigh.');
        redirect('/account');
    }

    private function signIn(array $user): never
    {
        if (($user['status'] ?? '') !== 'active') {
            throw new DomainException('Tài khoản FlyHigh hiện không hoạt động. Vui lòng liên hệ hỗ trợ.');
        }

        session_regenerate_id(true);
        regenerate_csrf_token();
        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'name' => (string) $user['full_name'],
            'role' => strtolower((string) $user['role']),
        ];
        redirect(role_home_path($_SESSION['user']['role']));
    }

    private function fail(array $pending, string $message): never
    {
        flash('error', $message);
        if (($pending['intent'] ?? '') === 'link') redirect('/account');
        redirect(($pending['source'] ?? '') === 'register' ? '/register' : '/login');
    }

    private function isUniqueViolation(PDOException $e): bool
    {
        return ($e->errorInfo[0] ?? $e->getCode()) === '23000'
            || (int) ($e->errorInfo[1] ?? 0) === 1062;
    }

    private function writeOAuthDiagnostic(string $line): void
    {
        $directory = dirname(__DIR__, 2) . '/logs';
        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
            error_log('Google OAuth diagnostic ' . $line);
            return;
        }
        @file_put_contents($directory . '/google-oauth.log', date('c') . ' ' . $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }
}
