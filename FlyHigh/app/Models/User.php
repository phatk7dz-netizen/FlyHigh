<?php
require_once __DIR__ . '/Database.php';

class User
{
    public static function googleOAuthSchemaReady(): bool
    {
        $db = Database::connection();
        $columns = $db->prepare(
            "SELECT COUNT(DISTINCT COLUMN_NAME) FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
               AND COLUMN_NAME IN ('google_id', 'avatar_url')"
        );
        $columns->execute();
        if ((int) $columns->fetchColumn() !== 2) return false;

        $passwordNullable = $db->prepare(
            "SELECT IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'password'"
        );
        $passwordNullable->execute();
        if ($passwordNullable->fetchColumn() !== 'YES') return false;

        $googleUnique = $db->query(
            "SELECT COUNT(*) FROM (
                SELECT INDEX_NAME FROM INFORMATION_SCHEMA.STATISTICS
                WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND NON_UNIQUE = 0
                GROUP BY INDEX_NAME HAVING COUNT(*) = 1 AND MAX(COLUMN_NAME) = 'google_id'
             ) AS google_identity_indexes"
        );
        return (int) $googleUnique->fetchColumn() > 0;
    }

    public static function findByEmail(string $email): ?array
    {
        $query = Database::connection()->prepare(
            'SELECT u.id, u.full_name, u.email, u.password, u.status, u.email_verified_at, r.name AS role
             FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = ?'
        );
        $query->execute([$email]);
        return $query->fetch() ?: null;
    }

    /** OAuth-only lookup keeps the email/password login query compatible with older schemas. */
    public static function findByGoogleId(string $googleId): ?array
    {
        $query = Database::connection()->prepare(
            'SELECT u.id, u.full_name, u.email, u.password, u.google_id, u.status, u.email_verified_at, r.name AS role
             FROM users u JOIN roles r ON r.id = u.role_id WHERE u.google_id = ? LIMIT 1'
        );
        $query->execute([$googleId]);
        return $query->fetch() ?: null;
    }

    public static function findForGoogleAuthentication(int $id): ?array
    {
        $query = Database::connection()->prepare(
            'SELECT u.id, u.full_name, u.email, u.password, u.google_id, u.status, u.email_verified_at, r.name AS role
             FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1'
        );
        $query->execute([$id]);
        return $query->fetch() ?: null;
    }

    public static function createGoogleCustomer(string $name, string $email, string $googleId, ?string $avatarUrl, bool $emailVerified): int
    {
        if (!$emailVerified || $name === '' || mb_strlen($name) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 190 || $googleId === '' || strlen($googleId) > 255) {
            throw new InvalidArgumentException('Google customer data is invalid.');
        }
        if ($avatarUrl !== null && (strlen($avatarUrl) > 512 || !filter_var($avatarUrl, FILTER_VALIDATE_URL)
            || strtolower((string) parse_url($avatarUrl, PHP_URL_SCHEME)) !== 'https')) {
            $avatarUrl = null;
        }
        $db = Database::connection();
        $query = $db->prepare(
            "INSERT INTO users (role_id, full_name, email, password, google_id, avatar_url, status, email_verified_at)
             SELECT id, ?, ?, NULL, ?, ?, 'active', NOW() FROM roles WHERE name = 'customer'"
        );
        $query->execute([$name, strtolower($email), $googleId, $avatarUrl]);
        if ($query->rowCount() !== 1) throw new RuntimeException('Customer role is missing.');
        return (int) $db->lastInsertId();
    }

    public static function linkGoogleId(int $userId, string $googleId, ?string $avatarUrl, bool $emailVerified): bool
    {
        if (!$emailVerified || $userId < 1 || $googleId === '' || strlen($googleId) > 255) {
            throw new InvalidArgumentException('Verified Google identity is required.');
        }
        $query = Database::connection()->prepare(
            "UPDATE users SET google_id = ?, avatar_url = ?
             WHERE id = ? AND status = 'active' AND email_verified_at IS NOT NULL AND google_id IS NULL"
        );
        $query->execute([$googleId, $avatarUrl, $userId]);
        return $query->rowCount() === 1;
    }

    public static function findPendingCustomer(int $id): ?array
    {
        $query = Database::connection()->prepare(
            "SELECT u.id, u.full_name, u.email, u.password, u.status, u.email_verified_at, r.name AS role
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.id = ? AND u.status = 'pending' AND u.email_verified_at IS NULL AND r.name = 'customer' LIMIT 1"
        );
        $query->execute([$id]);
        return $query->fetch() ?: null;
    }

    public static function register(string $name, string $email, string $password): int
    {
        $db = Database::connection();
        $query = $db->prepare(
            "INSERT INTO users (role_id, full_name, email, password, status)
             SELECT id, ?, ?, ?, 'pending' FROM roles WHERE name = 'customer'"
        );
        $query->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
        if ($query->rowCount() !== 1) {
            throw new RuntimeException('Customer role is missing.');
        }
        return (int) $db->lastInsertId();
    }

    public static function registerVerified(string $name, string $email, string $passwordHash): int
    {
        $db = Database::connection();
        $query = $db->prepare(
            "INSERT INTO users (role_id, full_name, email, password, status, email_verified_at)
             SELECT id, ?, ?, ?, 'active', NOW() FROM roles WHERE name = 'customer'"
        );
        $query->execute([$name, $email, $passwordHash]);
        if ($query->rowCount() !== 1) {
            throw new RuntimeException('Customer role is missing.');
        }
        return (int) $db->lastInsertId();
    }

    public static function issueOtp(int $id, string $digest): bool
    {
        return self::locked($id, static function (PDO $db, ?array $otp) use ($id, $digest): bool {
            if ($otp && (int) $otp['seconds_left'] > 240) {
                return false;
            }
            $count = $db->prepare(
                'SELECT COUNT(*) FROM email_otps WHERE user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)'
            );
            $count->execute([$id]);
            if ((int) $count->fetchColumn() >= 5) return false;
            $db->prepare('UPDATE email_otps SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([$id]);
            $db->prepare('INSERT INTO email_otps (user_id, otp_code, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 5 MINUTE))')
                ->execute([$id, '0:' . $digest]);
            return true;
        });
    }

    public static function canIssueOtp(int $id): bool
    {
        return self::locked($id, static function (PDO $db, ?array $otp) use ($id): bool {
            if ($otp && (int) $otp['seconds_left'] > 240) return false;
            $count = $db->prepare(
                'SELECT COUNT(*) FROM email_otps WHERE user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)'
            );
            $count->execute([$id]);
            return (int) $count->fetchColumn() < 5;
        });
    }

    public static function latestOtp(int $id): ?array
    {
        $query = Database::connection()->prepare(
            'SELECT otp_code, expires_at, used_at, TIMESTAMPDIFF(SECOND, NOW(), expires_at) AS seconds_left '
            . 'FROM email_otps WHERE user_id = ? ORDER BY id DESC LIMIT 1'
        );
        $query->execute([$id]);
        $otp = $query->fetch();
        if (!$otp) return null;
        [$attempts] = array_pad(explode(':', (string) $otp['otp_code'], 2), 2, '0');
        return [
            'attempts' => min(5, max(0, (int) $attempts)),
            'expires_at' => (string) $otp['expires_at'],
            'used_at' => $otp['used_at'],
            'seconds_left' => (int) $otp['seconds_left'],
        ];
    }

    public static function verifyOtp(int $id, string $digest): bool
    {
        return self::locked($id, static function (PDO $db, ?array $otp) use ($id, $digest): bool {
            if (!$otp || $otp['used_at'] !== null || (int) $otp['seconds_left'] <= 0) {
                return false;
            }
            [$attempts, $stored] = array_pad(explode(':', $otp['otp_code'], 2), 2, '');
            if (!hash_equals($stored, $digest)) {
                $attempts = (int) $attempts + 1;
                $query = $db->prepare('UPDATE email_otps SET otp_code = ?, used_at = IF(? >= 5, NOW(), NULL) WHERE id = ?');
                $query->execute([$attempts . ':' . $stored, $attempts, $otp['id']]);
                return false;
            }
            $db->prepare('UPDATE email_otps SET used_at = NOW() WHERE id = ?')->execute([$otp['id']]);
            $db->prepare("UPDATE users SET status = 'active', email_verified_at = NOW() WHERE id = ?")->execute([$id]);
            return true;
        });
    }

    private static function locked(int $id, callable $operation): bool
    {
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $user = $db->prepare(
                "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id
                 WHERE u.id = ? AND u.status = 'pending' AND u.email_verified_at IS NULL AND r.name = 'customer' FOR UPDATE"
            );
            $user->execute([$id]);
            if (!$user->fetchColumn()) {
                $db->rollBack();
                return false;
            }
            $query = $db->prepare(
                'SELECT id, otp_code, used_at, TIMESTAMPDIFF(SECOND, NOW(), expires_at) AS seconds_left
                 FROM email_otps WHERE user_id = ? ORDER BY id DESC LIMIT 1'
            );
            $query->execute([$id]);
            $result = $operation($db, $query->fetch() ?: null);
            $db->commit();
            return $result;
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
    }
}
