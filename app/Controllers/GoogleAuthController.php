<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/User.php';
require_once __DIR__ . '/../Services/GoogleOAuthService.php';

const GOOGLE_AUTH_CONTROLLER_PENDING_KEY = '_google_oauth_pending';

function google_auth_controller_start(): void
{
    $source = ($_GET['source'] ?? '') === 'register' ? 'register' : 'login';
    google_auth_controller_begin_authorization('login', $source, null);
}

function google_auth_controller_start_link(): void
{
    auth_middleware_handle();
    verify_csrf();
    $userId = (int) $_SESSION['user']['id'];
    google_auth_controller_begin_authorization('link', 'account', $userId);
}

function google_auth_controller_callback(): void
{
    $pending = google_auth_controller_consume_pending_authorization();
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
        google_auth_controller_fail($pending, $message);
    }

    $code = $_GET['code'] ?? null;
    if (!is_string($code) || $code === '') {
        error_log('Google OAuth stage=provider_callback result=rejected reason=authorization_code_missing');
        google_auth_controller_fail($pending, 'Google không trả về kết quả xác thực hợp lệ. Vui lòng thử lại.');
    }
    if ($pending['intent'] === 'link' && (int) ($_SESSION['user']['id'] ?? 0) !== (int) ($pending['user_id'] ?? 0)) {
        error_log('Google OAuth stage=account_link result=rejected reason=session_user_changed');
        google_auth_controller_fail($pending, 'Phiên đăng nhập đã thay đổi. Hãy đăng nhập lại rồi thử liên kết Google.');
    }

    try {
        $identity = google_oauth_exchange_code_and_verify(google_oauth_config(), $code, $pending['nonce'], $pending['code_verifier']);
        if ($pending['intent'] === 'link') {
            google_auth_controller_link_google_account((int) $pending['user_id'], $identity);
        }
        $user = google_auth_controller_find_or_create_google_user($identity);
        if (($user['status'] ?? '') !== 'active') {
            throw new DomainException('Tài khoản FlyHigh này hiện không hoạt động. Vui lòng liên hệ hỗ trợ.');
        }
        google_auth_controller_sign_in($user);
    } catch (DomainException $e) {
        google_auth_controller_fail($pending, $e->getMessage());
    } catch (Throwable $e) {
        error_log(sprintf('Google OAuth callback failed [%s].', get_class($e)));
        google_auth_controller_fail($pending, 'Không thể xác minh tài khoản Google. Vui lòng thử lại sau.');
    }
}

function google_auth_controller_begin_authorization(string $intent, string $source, ?int $userId): void
{
    $config = google_oauth_config();
    $configurationIssue = google_oauth_configuration_issue($config);
    if ($configurationIssue !== null) {
        error_log('Google OAuth stage=config result=invalid reason=' . $configurationIssue);
        google_auth_controller_fail(['intent' => $intent, 'source' => $source], 'Đăng nhập Google chưa được cấu hình. Vui lòng thử lại sau.');
    }

    $state = bin2hex(random_bytes(32));
    $nonce = bin2hex(random_bytes(32));
    $codeVerifier = bin2hex(random_bytes(32));
    try {
        $authorizationUrl = google_oauth_create_authorization_url($config, $state, $nonce, $codeVerifier);
    } catch (Throwable $e) {
        error_log(sprintf('Google OAuth start failed [%s].', get_class($e)));
        google_auth_controller_fail(['intent' => $intent, 'source' => $source], 'Không thể bắt đầu xác thực Google. Vui lòng thử lại sau.');
    }

    $_SESSION[GOOGLE_AUTH_CONTROLLER_PENDING_KEY] = [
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

function google_auth_controller_consume_pending_authorization(): ?array
{
    $pending = $_SESSION[GOOGLE_AUTH_CONTROLLER_PENDING_KEY] ?? null;
    $returnedState = $_GET['state'] ?? null;
    if (!is_array($pending)) return google_auth_controller_reject_pending_authorization('session_state_missing');
    if (!is_string($returnedState) || !is_string($pending['state'] ?? null)) return google_auth_controller_reject_pending_authorization('state_missing');
    if (!hash_equals($pending['state'], $returnedState)) return google_auth_controller_reject_pending_authorization('state_mismatch');
    if (!is_int($pending['created_at'] ?? null) || $pending['created_at'] > time()) return google_auth_controller_reject_pending_authorization('state_timestamp_invalid');
    if (time() - $pending['created_at'] > 600) return google_auth_controller_reject_pending_authorization('state_expired');
    if (!is_string($pending['nonce'] ?? null)) return google_auth_controller_reject_pending_authorization('nonce_missing_from_session');
    if (!is_string($pending['code_verifier'] ?? null)
        || !preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $pending['code_verifier'])) {
        return google_auth_controller_reject_pending_authorization('pkce_verifier_invalid');
    }
    if (!in_array($pending['intent'] ?? null, ['login', 'link'], true)) return google_auth_controller_reject_pending_authorization('flow_intent_invalid');
    if ($pending['intent'] === 'link' && (!is_int($pending['user_id'] ?? null) || $pending['user_id'] < 1)) {
        return google_auth_controller_reject_pending_authorization('link_user_missing');
    }

    unset($_SESSION[GOOGLE_AUTH_CONTROLLER_PENDING_KEY]);
    return $pending;
}

function google_auth_controller_reject_pending_authorization(string $reason): ?array
{
    error_log('Google OAuth stage=callback_state result=rejected reason=' . $reason);
    return null;
}

function google_auth_controller_find_or_create_google_user(array $identity): array
{
    $db = db_connection();

    try {
        $db->beginTransaction();
        $user = user_find_by_google_id($db, $identity['sub']);
        if ($user !== null) {
            $db->commit();
            return $user;
        }

        $existing = user_find_by_email($db, $identity['email']);
        if ($existing !== null) {
            if ($existing['status'] === 'active') {
                throw new DomainException('Email này đã có tài khoản FlyHigh. Hãy đăng nhập bằng phương thức hiện tại, sau đó vào mục Tài khoản để liên kết Google.');
            }
            throw new DomainException('Tài khoản FlyHigh dùng email này hiện không hoạt động. Vui lòng liên hệ hỗ trợ.');
        }

        user_create_google_customer($db,
            $identity['name'],
            $identity['email'],
            $identity['sub'],
            $identity['avatar_url'],
            $identity['email_verified']
        );
        $user = user_find_by_google_id($db, $identity['sub']);
        if ($user === null) throw new RuntimeException('Google account could not be loaded after creation.');
        $db->commit();
        return $user;
    } catch (PDOException $e) {
        if ($db->inTransaction()) $db->rollBack();
        if (!google_auth_controller_is_unique_violation($e)) throw $e;

        // Unique email and Google ID indexes make simultaneous callbacks safe.
        $winner = user_find_by_google_id($db, $identity['sub']);
        if ($winner !== null) return $winner;
        if (user_find_by_email($db, $identity['email']) !== null) {
            throw new DomainException('Email này đã có tài khoản FlyHigh. Hãy đăng nhập bằng phương thức hiện tại, sau đó vào mục Tài khoản để liên kết Google.');
        }
        throw $e;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

function google_auth_controller_link_google_account(int $userId, array $identity): void
{
    $db = db_connection();
    $db->beginTransaction();
    try {
        $account = user_find_for_google_link($db, $userId);
        if ($account === null || $account['status'] !== 'active') {
            throw new DomainException('Tài khoản FlyHigh hiện không hoạt động. Vui lòng đăng nhập lại.');
        }
        if ($account['google_id'] !== null) {
            throw new DomainException('Tài khoản FlyHigh này đã liên kết với Google.');
        }

        $owner = user_find_by_google_id($db, $identity['sub']);
        if ($owner !== null) {
            throw new DomainException('Tài khoản Google này đã được liên kết với một tài khoản FlyHigh khác.');
        }
        if (!user_link_google_id($db, $userId, $identity['sub'], $identity['avatar_url'])) {
            throw new DomainException('Không thể liên kết Google lúc này. Vui lòng tải lại trang và thử lại.');
        }
        $db->commit();
    } catch (PDOException $e) {
        if ($db->inTransaction()) $db->rollBack();
        if (google_auth_controller_is_unique_violation($e)) {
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

function google_auth_controller_sign_in(array $user): never
{
    if (strtolower((string) ($user['role'] ?? '')) !== 'customer') {
        throw new DomainException('Đăng nhập Google chỉ dành cho tài khoản khách hàng.');
    }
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

function google_auth_controller_fail(array $pending, string $message): never
{
    flash('error', $message);
    if (($pending['intent'] ?? '') === 'link') redirect('/account');
    redirect(($pending['source'] ?? '') === 'register' ? '/register' : '/login');
}

function google_auth_controller_is_unique_violation(PDOException $e): bool
{
    return ($e->errorInfo[0] ?? $e->getCode()) === '23000'
        || (int) ($e->errorInfo[1] ?? 0) === 1062;
}
