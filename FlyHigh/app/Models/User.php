<?php
require_once __DIR__ . '/Database.php';

class User
{
    public static function findByEmail(string $email): ?array
    {
        $query = Database::connection()->prepare(
            'SELECT u.id, u.full_name, u.email, u.password, u.status, u.email_verified_at, r.name AS role
             FROM users u JOIN roles r ON r.id = u.role_id WHERE u.email = ?'
        );
        $query->execute([$email]);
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
            $db->prepare('UPDATE email_otps SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([$id]);
            $db->prepare('INSERT INTO email_otps (user_id, otp_code, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 5 MINUTE))')
                ->execute([$id, '0:' . $digest]);
            return true;
        });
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
