<?php
declare(strict_types=1);

$dbName = getenv('DB_NAME') ?: '';
if (!preg_match('/^flyhigh_google_test_[a-z0-9_]+$/i', $dbName)
    || !isset($argv[1], $argv[2])
    || !filter_var($argv[1], FILTER_VALIDATE_EMAIL)
    || $argv[2] === '' || strlen($argv[2]) > 255) {
    fwrite(STDERR, "Refusing to run outside the disposable Google OAuth test database.\n");
    exit(2);
}

require dirname(__DIR__) . '/vendor/autoload.php';
\Dotenv\Dotenv::createUnsafeImmutable(dirname(__DIR__))->safeLoad();
require dirname(__DIR__) . '/config/database.php';
require dirname(__DIR__) . '/app/Models/User.php';

try {
    (new User(Database::connection()))->createGoogleCustomer('Concurrent OAuth', $argv[1], $argv[2], null, true);
    echo "created\n";
} catch (PDOException $e) {
    if (($e->errorInfo[0] ?? '') === '23000') {
        echo "duplicate\n";
        exit(0);
    }
    fwrite(STDERR, "Unexpected test database error.\n");
    exit(1);
} catch (Throwable) {
    fwrite(STDERR, "Unexpected Google account worker error.\n");
    exit(1);
}
