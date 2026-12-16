<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/Models/User.php';
require_once __DIR__ . '/../app/Controllers/GoogleAuthController.php';

$passed = 0;
$failed = 0;
$assert = static function (bool $condition, string $name) use (&$passed, &$failed): void {
    if ($condition) { $passed++; echo "PASS {$name}\n"; }
    else { $failed++; echo "FAIL {$name}\n"; }
};

$db = Database::connection();
$assert(User::googleOAuthSchemaReady(), 'database metadata contains Google columns, nullable password, and unique Google ID index');
$db->beginTransaction();
try {
    $suffix = bin2hex(random_bytes(8));
    $email = 'google-oauth-' . $suffix . '@example.invalid';
    $googleId = 'mock-google-' . $suffix;
    $unverifiedRejected = false;
    try { User::createGoogleCustomer('Unverified Mock User', $email, $googleId, null, false); }
    catch (InvalidArgumentException) { $unverifiedRejected = true; }
    $assert($unverifiedRejected && User::findByGoogleId($googleId) === null, 'unverified Google identity cannot create a customer');
    $id = User::createGoogleCustomer('Mock Google Customer', $email, $googleId, null, true);
    $user = User::findByGoogleId($googleId);
    $assert($id > 0 && is_array($user) && $user['email'] === $email, 'new verified Google identity creates one matching account');
    $assert(($user['role'] ?? '') === 'customer' && ($user['status'] ?? '') === 'active'
        && $user['password'] === null && !empty($user['email_verified_at']), 'new Google account has customer role, verified email, and no local password');

    $passwordEmail = 'google-link-' . $suffix . '@example.invalid';
    $passwordHash = password_hash('Mock-Test-Password-01', PASSWORD_DEFAULT);
    $passwordUserId = User::registerVerified('Mock Password Customer', $passwordEmail, $passwordHash);
    $unverifiedLinkRejected = false;
    try { User::linkGoogleId($passwordUserId, 'mock-unverified-' . $suffix, null, false); }
    catch (InvalidArgumentException) { $unverifiedLinkRejected = true; }
    $assert($unverifiedLinkRejected && User::findForGoogleAuthentication($passwordUserId)['google_id'] === null, 'unverified Google identity cannot link to an account');
    $assert(User::linkGoogleId($passwordUserId, 'mock-link-' . $suffix, 'https://example.invalid/profile.jpg', true), 'verified active password account can receive an explicit Google link');
    $linked = User::findForGoogleAuthentication($passwordUserId);
    $assert(($linked['google_id'] ?? null) === 'mock-link-' . $suffix && password_verify('Mock-Test-Password-01', $linked['password']), 'linking preserves existing password hash');

    $secondEmail = 'google-link-owner-' . $suffix . '@example.invalid';
    $secondId = User::registerVerified('Mock Second Customer', $secondEmail, password_hash('Another-Mock-Password-01', PASSWORD_DEFAULT));
    $duplicateRejected = false;
    try { User::linkGoogleId($secondId, 'mock-link-' . $suffix, null, true); }
    catch (PDOException) { $duplicateRejected = true; }
    $assert($duplicateRejected && User::findForGoogleAuthentication($secondId)['google_id'] === null, 'unique Google identity cannot link to a second account');

    $emailCollisionRejected = false;
    try { User::createGoogleCustomer('Duplicate Mock Customer', $passwordEmail, 'mock-collision-' . $suffix, null, true); }
    catch (PDOException) { $emailCollisionRejected = true; }
    $assert($emailCollisionRejected, 'unique email prevents duplicate account creation');
} finally {
    if ($db->inTransaction()) $db->rollBack();
}

// Exercise the controller's account decision path with mock verified identities.
$googleTestIds = [];
$passwordTestIds = [];
try {
    $controller = new GoogleAuthController(new GoogleOAuthService([
        'client_id' => 'mock-client', 'client_secret' => 'mock-secret',
        'redirect_uri' => 'http://127.0.0.1:8000/auth/google/callback',
    ]));
    $resolve = new ReflectionMethod(GoogleAuthController::class, 'resolveLoginOrRegistration');
    $resolve->setAccessible(true);
    $suffix = bin2hex(random_bytes(8));
    $identity = [
        'sub' => 'mock-controller-google-' . $suffix,
        'email' => 'google-controller-' . $suffix . '@example.invalid',
        'name' => 'Mock Controller Customer',
        'avatar_url' => null,
        'email_verified' => true,
    ];
    $created = $resolve->invoke($controller, $identity, 'register');
    $googleTestIds[] = (int) $created['id'];
    $login = $resolve->invoke($controller, $identity, 'login');
    $assert((int) $created['id'] === (int) $login['id'], 'Google login resolves the existing linked customer');
    $registerDuplicateRejected = false;
    try { $resolve->invoke($controller, $identity, 'register'); }
    catch (DomainException) { $registerDuplicateRejected = true; }
    $assert($registerDuplicateRejected, 'Google register does not create another account for an already linked identity');

    $unknown = $identity;
    $unknown['sub'] .= '-unknown';
    $unknown['email'] = 'google-unknown-' . $suffix . '@example.invalid';
    $unknownLoginRejected = false;
    try { $resolve->invoke($controller, $unknown, 'login'); }
    catch (DomainException) { $unknownLoginRejected = true; }
    $assert($unknownLoginRejected && User::findByEmail($unknown['email']) === null, 'Google login does not auto-register an unknown identity');

    $collisionEmail = 'google-collision-' . $suffix . '@example.invalid';
    $passwordId = User::registerVerified('Mock Password Account', $collisionEmail, password_hash('Collision-Mock-Password-01', PASSWORD_DEFAULT));
    $passwordTestIds[] = $passwordId;
    $collision = $identity;
    $collision['sub'] .= '-collision';
    $collision['email'] = $collisionEmail;
    $collisionRejected = false;
    try { $resolve->invoke($controller, $collision, 'register'); }
    catch (DomainException) { $collisionRejected = true; }
    $passwordAccount = User::findForGoogleAuthentication($passwordId);
    $assert($collisionRejected && $passwordAccount !== null && $passwordAccount['google_id'] === null
        && password_verify('Collision-Mock-Password-01', $passwordAccount['password']), 'email collision is not automatically linked and preserves password');

    $db->prepare("UPDATE users SET status = 'pending' WHERE id = ?")->execute([(int) $created['id']]);
    $inactiveRejected = false;
    try { $resolve->invoke($controller, $identity, 'login'); }
    catch (DomainException) { $inactiveRejected = true; }
    $db->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([(int) $created['id']]);
    $assert($inactiveRejected, 'inactive Google-linked account is not reactivated or signed in');
} finally {
    if ($googleTestIds !== []) {
        $statement = $db->prepare('DELETE FROM users WHERE id = ?');
        foreach ($googleTestIds as $id) $statement->execute([$id]);
    }
    if ($passwordTestIds !== []) {
        $statement = $db->prepare('DELETE FROM users WHERE id = ?');
        foreach ($passwordTestIds as $id) $statement->execute([$id]);
    }
}

echo "RESULT passed={$passed} failed={$failed}\n";
exit($failed === 0 ? 0 : 1);
