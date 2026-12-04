<?php
declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';
\Dotenv\Dotenv::createUnsafeImmutable(dirname(__DIR__))->safeLoad();
require dirname(__DIR__) . '/config/database.php';
require dirname(__DIR__) . '/app/Models/RegistrationOtp.php';

$email = $argv[1] ?? '';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "invalid test email\n");
    exit(2);
}

$db = Database::connection();
$pending = new RegistrationOtp($db);
try {
    $db->beginTransaction();
    $record = $pending->issueResend($email, (string) random_int(100000, 999999));
    // Simulate a successful mail handoff while retaining the database row lock.
    usleep(200000);
    $pending->recordSend((int) $record['id']);
    $db->commit();
    echo "sent\n";
} catch (DomainException) {
    if ($db->inTransaction()) $db->rollBack();
    echo "blocked\n";
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    fwrite(STDERR, get_class($e) . "\n");
    exit(2);
}
