<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/../Models/RegistrationOtp.php';
require_once __DIR__ . '/../Services/GoogleOAuthService.php';

final class GoogleAuthController
{
    private const PENDING_KEY = '_google_oauth_pending';
    private GoogleOAuthService $oauth;

    public function __construct(?GoogleOAuthService $oauth = null)
    {
        $this->oauth = $oauth ?? new GoogleOAuthService();
    }

    /** POST only; the form is protected by the app's session CSRF token. */
    public function start(): void
    {
        verify_csrf();
        $source = input_text($_POST, 'source');
        if (!in_array($source, ['login', 'register'], true)) $source = 'login';
        if (!empty($_SESSION['user']['id'])) {
            redirect(($_SESSION['user']['role'] ?? '') === 'customer' ? '/client/dashboard' : '/admin/dashboard');
        }
        $this->beginAuthorization('login', $source, null);
    }

    /** Re-authenticate with the existing password before allowing account linking. */
    public function startLink(): void
    {
        AuthMiddleware::handle();
        verify_csrf();
        if (!User::googleOAuthSchemaReady()) {
            flash('error', 'Cơ sở dữ liệu chưa được chuẩn bị cho liên kết Google. Vui lòng liên hệ quản trị viên.');
            redirect('/account');
        }
        $userId = (int) ($_SESSION['user']['id'] ?? 0);
        $account = User::findForGoogleAuthentication($userId);
        $password = input_text($_POST, 'current_password', false);
        if (!$account || $account['status'] !== 'active' || !$account['email_verified_at']
            || !in_array($account['role'], ['customer', 'staff', 'admin'], true)
            || !is_string($account['password']) || $account['password'] === ''
            || !password_verify($password, $account['password'])) {
            flash('error', 'Không thể xác nhận tài khoản. Hãy kiểm tra mật khẩu hiện tại và thử lại.');
            redirect('/account');
        }
        if (!empty($account['google_id'])) {
            flash('error', 'Tài khoản này đã liên kết với Google.');
            redirect('/account');
        }

        if (!session_regenerate_id(true)) {
            flash('error', 'Không thể làm mới phiên đăng nhập. Vui lòng thử lại.');
            redirect('/account');
        }
        unset($_SESSION['_csrf'], $_SESSION['csrf']);
        $_SESSION['auth_time'] = time();
        $_SESSION['recent_reauth_at'] = time();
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
            $providerError = is_string($_GET['error']) ? $_GET['error'] : '';
            $safeError = $providerError === 'access_denied' ? 'access_denied' : 'other';
            error_log('Google OAuth stage=provider_callback result=error provider_error=' . $safeError);
            $message = $safeError === 'access_denied'
                ? 'Bạn đã hủy xác thực Google.'
                : 'Google không thể hoàn tất xác thực. Vui lòng thử lại.';
            $this->fail($pending, $message);
        }

        $code = $_GET['code'] ?? null;
        if (!is_string($code) || $code === '') {
            error_log('Google OAuth stage=provider_callback result=rejected reason=authorization_code_missing');
            $this->fail($pending, 'Google không trả về kết quả xác thực hợp lệ. Vui lòng thử lại.');
        }
        if ($pending['intent'] === 'link') {
            $currentUserId = (int) ($_SESSION['user']['id'] ?? 0);
            $reauthAt = (int) ($_SESSION['recent_reauth_at'] ?? 0);
            if ($currentUserId !== (int) $pending['user_id'] || $reauthAt < time() - 300 || $reauthAt > time()) {
                $this->fail($pending, 'Phiên xác nhận đã hết hạn. Hãy đăng nhập lại rồi liên kết Google.');
            }
        }

        try {
            $identity = $this->oauth->exchangeCodeAndVerify($code, $pending['nonce'], $pending['code_verifier']);
            if ($pending['intent'] === 'link') {
                $this->linkGoogleAccount((int) $pending['user_id'], $identity);
                return;
            }
            $user = $this->resolveLoginOrRegistration($identity, $pending['source']);
            $this->signIn($user);
        } catch (DomainException $exception) {
            $this->fail($pending, $exception->getMessage());
        } catch (Throwable $exception) {
            error_log('Google OAuth callback failed exception=' . get_class($exception));
            $this->fail($pending, 'Không thể xác minh tài khoản Google. Vui lòng thử lại sau.');
        }
    }

    private function beginAuthorization(string $intent, string $source, ?int $userId): void
    {
        if (!$this->oauth->isConfigured()) {
            $issue = $this->oauth->configurationIssue() ?? 'configuration_invalid';
            error_log('Google OAuth stage=config result=unavailable reason=' . $issue);
            $message = $intent === 'link'
                ? 'Liên kết Google hiện chưa được cấu hình. Vui lòng thử lại sau.'
                : (($source === 'register' ? 'Đăng ký' : 'Đăng nhập') . ' bằng Google hiện chưa được cấu hình. Vui lòng sử dụng email và mật khẩu.');
            $this->fail(['intent' => $intent, 'source' => $source], $message);
        }
        if (!User::googleOAuthSchemaReady()) {
            error_log('Google OAuth stage=database result=unavailable reason=schema_not_ready');
            $message = $intent === 'link'
                ? 'Cơ sở dữ liệu chưa sẵn sàng để liên kết Google. Vui lòng liên hệ quản trị viên.'
                : (($source === 'register' ? 'Đăng ký' : 'Đăng nhập') . ' bằng Google chưa sẵn sàng. Vui lòng sử dụng email và mật khẩu.');
            $this->fail(['intent' => $intent, 'source' => $source], $message);
        }

        try {
            $state = bin2hex(random_bytes(32));
            $nonce = bin2hex(random_bytes(32));
            $codeVerifier = bin2hex(random_bytes(32));
            $authorizationUrl = $this->oauth->createAuthorizationUrl($state, $nonce, $codeVerifier);
        } catch (Throwable $exception) {
            error_log('Google OAuth start failed exception=' . get_class($exception));
            $this->fail(['intent' => $intent, 'source' => $source], 'Không thể bắt đầu xác thực Google. Vui lòng thử lại sau.');
        }

        $_SESSION[self::PENDING_KEY] = [
            'state_hash' => hash('sha256', $state),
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
        if (!is_array($pending) || !is_string($returnedState) || strlen($returnedState) !== 64
            || !preg_match('/^[a-f0-9]{64}$/D', $returnedState)
            || !is_string($pending['state_hash'] ?? null)
            || !hash_equals($pending['state_hash'], hash('sha256', $returnedState))) {
            error_log('Google OAuth stage=callback_state result=rejected reason=state_mismatch');
            return null;
        }
        $createdAt = $pending['created_at'] ?? null;
        if (!is_int($createdAt) || $createdAt > time() || time() - $createdAt > 600
            || !is_string($pending['nonce'] ?? null)
            || !is_string($pending['code_verifier'] ?? null)
            || !preg_match('/^[A-Za-z0-9._~-]{43,128}$/D', $pending['code_verifier'])
            || !in_array($pending['intent'] ?? null, ['login', 'link'], true)
            || !in_array($pending['source'] ?? null, ['login', 'register', 'account'], true)) {
            unset($_SESSION[self::PENDING_KEY]);
            error_log('Google OAuth stage=callback_state result=rejected reason=session_expired_or_invalid');
            return null;
        }
        if ($pending['intent'] === 'link' && (!is_int($pending['user_id'] ?? null) || $pending['user_id'] < 1)) {
            unset($_SESSION[self::PENDING_KEY]);
            error_log('Google OAuth stage=callback_state result=rejected reason=link_user_missing');
            return null;
        }
        // Consume a valid state before any token exchange, preventing callback replay.
        unset($_SESSION[self::PENDING_KEY]);
        return $pending;
    }

    private function resolveLoginOrRegistration(array $identity, string $source): array
    {
        $existingGoogleUser = User::findByGoogleId($identity['sub']);
        if ($existingGoogleUser !== null) {
            if ($source === 'register') {
                throw new DomainException('Tài khoản Google này đã được liên kết. Vui lòng chọn đăng nhập.');
            }
            return $this->assertUsableAccount($existingGoogleUser);
        }

        $existingEmailUser = User::findByEmail($identity['email']);
        if ($source !== 'register') {
            if ($existingEmailUser !== null) {
                throw new DomainException('Email này đã có tài khoản FlyHigh. Hãy đăng nhập bằng email và mật khẩu, sau đó xác thực lại để liên kết Google.');
            }
            throw new DomainException('Email Google này chưa có tài khoản FlyHigh. Hãy chọn đăng ký bằng Google.');
        }
        if ($existingEmailUser !== null) {
            if (($existingEmailUser['status'] ?? '') !== 'active' || empty($existingEmailUser['email_verified_at'])) {
                throw new DomainException('Tài khoản FlyHigh dùng email này chưa hoạt động hoặc chưa xác minh. Vui lòng hoàn tất xác minh hoặc liên hệ hỗ trợ.');
            }
            throw new DomainException('Email này đã có tài khoản FlyHigh. Hãy đăng nhập bằng email và mật khẩu, sau đó xác thực lại để liên kết Google.');
        }

        $db = Database::connection();
        $pendingRegistration = (new RegistrationOtp($db))->findByEmail($identity['email']);
        if ($pendingRegistration !== null && ($pendingRegistration['used_at'] ?? null) === null) {
            throw new DomainException('Email này đang chờ xác minh OTP. Hãy hoàn tất đăng ký hiện tại trước khi dùng Google.');
        }
        try {
            $db->beginTransaction();
            // Re-check inside the transaction to avoid duplicate accounts on concurrent callbacks.
            $existingGoogleUser = User::findByGoogleId($identity['sub']);
            if ($existingGoogleUser !== null) {
                $db->commit();
                if ($source === 'register') throw new DomainException('Tài khoản Google này đã được liên kết. Vui lòng chọn đăng nhập.');
                return $this->assertUsableAccount($existingGoogleUser);
            }
            $existingEmailUser = User::findByEmail($identity['email']);
            if ($existingEmailUser !== null) {
                throw new DomainException('Email này đã có tài khoản FlyHigh. Hãy đăng nhập bằng email và mật khẩu, sau đó xác thực lại để liên kết Google.');
            }
            User::createGoogleCustomer(
                $identity['name'],
                $identity['email'],
                $identity['sub'],
                $identity['avatar_url'],
                ($identity['email_verified'] ?? false) === true,
            );
            $created = User::findByGoogleId($identity['sub']);
            if ($created === null) throw new RuntimeException('Google account was not available after creation.');
            $db->commit();
            return $this->assertUsableAccount($created);
        } catch (PDOException $exception) {
            if ($db->inTransaction()) $db->rollBack();
            if (($exception->errorInfo[0] ?? $exception->getCode()) === '23000' || (int) ($exception->errorInfo[1] ?? 0) === 1062) {
                $winner = User::findByGoogleId($identity['sub']);
                if ($winner !== null && $source !== 'register') return $this->assertUsableAccount($winner);
                if (User::findByEmail($identity['email']) !== null) {
                    throw new DomainException('Email này đã có tài khoản FlyHigh. Hãy đăng nhập bằng email và mật khẩu, sau đó xác thực lại để liên kết Google.');
                }
            }
            throw $exception;
        } catch (Throwable $exception) {
            if ($db->inTransaction()) $db->rollBack();
            throw $exception;
        }
    }

    private function linkGoogleAccount(int $userId, array $identity): void
    {
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $account = User::findForGoogleAuthentication($userId);
            if (!$account || $account['status'] !== 'active' || empty($account['email_verified_at'])) {
                throw new DomainException('Tài khoản FlyHigh hiện không hoạt động. Vui lòng đăng nhập lại.');
            }
            if (!empty($account['google_id'])) throw new DomainException('Tài khoản FlyHigh này đã liên kết với Google.');
            if (!hash_equals(strtolower((string) $account['email']), strtolower((string) $identity['email']))) {
                throw new DomainException('Email Google phải trùng với email tài khoản FlyHigh để hoàn tất liên kết.');
            }
            if (User::findByGoogleId($identity['sub']) !== null) {
                throw new DomainException('Tài khoản Google này đã được liên kết với một tài khoản FlyHigh khác.');
            }
            if (!User::linkGoogleId($userId, $identity['sub'], $identity['avatar_url'], ($identity['email_verified'] ?? false) === true)) {
                throw new DomainException('Không thể liên kết Google lúc này. Vui lòng thử lại.');
            }
            $db->commit();
        } catch (PDOException $exception) {
            if ($db->inTransaction()) $db->rollBack();
            if (($exception->errorInfo[0] ?? $exception->getCode()) === '23000' || (int) ($exception->errorInfo[1] ?? 0) === 1062) {
                throw new DomainException('Tài khoản Google này đã được liên kết với một tài khoản FlyHigh khác.');
            }
            throw $exception;
        } catch (Throwable $exception) {
            if ($db->inTransaction()) $db->rollBack();
            throw $exception;
        }

        session_regenerate_id(true);
        unset($_SESSION['_csrf'], $_SESSION['csrf']);
        $_SESSION['auth_time'] = time();
        $_SESSION['recent_reauth_at'] = time();
        flash('success', 'Đã liên kết tài khoản Google với FlyHigh.');
        redirect('/account');
    }

    private function assertUsableAccount(array $user): array
    {
        if (($user['status'] ?? '') !== 'active' || empty($user['email_verified_at'])
            || !in_array(strtolower((string) ($user['role'] ?? '')), ['customer', 'staff', 'admin'], true)) {
            throw new DomainException('Tài khoản FlyHigh hiện không hoạt động hoặc chưa được xác minh. Vui lòng liên hệ hỗ trợ.');
        }
        return $user;
    }

    private function signIn(array $user): never
    {
        $user = $this->assertUsableAccount($user);
        session_regenerate_id(true);
        unset($_SESSION['_csrf'], $_SESSION['csrf'], $_SESSION[self::PENDING_KEY]);
        $_SESSION['user'] = [
            'id' => (int) $user['id'],
            'name' => (string) $user['full_name'],
            'role' => strtolower((string) $user['role']),
        ];
        $_SESSION['auth_time'] = time();
        $_SESSION['recent_reauth_at'] = time();
        $destination = match ($_SESSION['user']['role']) {
            'admin', 'staff' => '/admin/dashboard',
            default => '/',
        };
        redirect($destination);
    }

    private function fail(array $pending, string $message): never
    {
        flash('error', $message);
        if (($pending['intent'] ?? '') === 'link') redirect('/account');
        redirect(($pending['source'] ?? '') === 'register' ? '/register' : '/login');
    }
}
