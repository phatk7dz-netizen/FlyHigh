<?php
declare(strict_types=1);

namespace PHPMailer\PHPMailer;

// Loaded only by the QA server. Keep the real OtpMailer and capture its output locally.
if (PHP_SAPI !== 'cli-server' || !str_starts_with((string) getenv('DB_NAME'), 'flyhighqa_') || !getenv('FLYHIGH_QA_MAILBOX')) {
    http_response_code(404);
    exit;
}

final class PHPMailer
{
    public const ENCRYPTION_STARTTLS = 'tls';
    public const CHARSET_UTF8 = 'UTF-8';
    public string $Host = '', $Username = '', $Password = '', $SMTPSecure = '', $CharSet = '', $Subject = '', $Body = '', $AltBody = '', $ErrorInfo = '';
    public int $Port = 0, $Timeout = 0, $SMTPDebug = 0;
    public bool $SMTPAuth = false, $SMTPKeepAlive = false;
    private string $recipient = '';

    public function isSMTP(): void {}
    public function isHTML(bool $enabled): void {}
    public function setFrom(string $address, string $name): void {}
    public function addAddress(string $address, string $name): void { $this->recipient = $address; }

    public function send(): void
    {
        $entry = json_encode([
            'recipient' => $this->recipient,
            'subject' => $this->Subject,
            'body' => $this->AltBody,
        ], JSON_THROW_ON_ERROR);
        if (file_put_contents(getenv('FLYHIGH_QA_MAILBOX'), $entry . "\n", FILE_APPEND | LOCK_EX) === false) {
            throw new \RuntimeException('Could not write QA mailbox.');
        }
    }
}
