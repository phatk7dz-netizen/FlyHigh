<?php
final class OtpMailer
{
    public static function digest(int $id, string $code): string
    {
        // Kept only for pending accounts created by the legacy email_otps flow.
        $key = getenv('FLYHIGH_OTP_KEY') ?: '';
        if (strlen($key) < 32) {
            throw new RuntimeException('OTP secret is not configured.');
        }
        return substr(hash_hmac('sha256', $id . ':' . $code, $key), 0, 18);
    }

    public static function isConfigured(): bool
    {
        return self::configuration() !== null;
    }

    public static function send(string $email, string $code, string $purpose = 'registration'): bool
    {
        $configuration = self::configuration();
        if ($configuration === null || !function_exists('curl_init')
            || !filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $email)
            || !in_array($purpose, ['registration', 'password_reset'], true)) {
            error_log('FlyHigh OTP mail unavailable; category=configuration');
            return false;
        }

        if ($purpose === 'password_reset') {
            $subject = 'FlyHigh - Password reset code';
            $message = "Ma xac minh dat lai mat khau FlyHigh: {$code}\r\n"
                . "Ma co hieu luc trong 10 phut.\r\n"
                . "Neu ban khong yeu cau dat lai mat khau, hay bo qua email nay.\r\n";
        } else {
            $subject = 'FlyHigh - Email verification';
            $message = "Ma xac thuc FlyHigh: {$code}\r\nMa co hieu luc trong 10 phut.\r\n";
        }
        $body = "From: <{$configuration['from']}>\r\nTo: <{$email}>\r\n"
            . "Subject: {$subject}\r\nMIME-Version: 1.0\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n\r\n{$message}";
        $offset = 0;
        $curl = curl_init($configuration['server']);
        if ($curl === false) {
            error_log('FlyHigh OTP mail failed; category=transport');
            return false;
        }

        $options = [
            CURLOPT_UPLOAD => true,
            CURLOPT_INFILESIZE => strlen($body),
            CURLOPT_READFUNCTION => static function ($handle, $stream, int $length) use (&$body, &$offset): string {
                $chunk = substr($body, $offset, $length);
                $offset += strlen($chunk);
                return $chunk;
            },
            CURLOPT_MAIL_FROM => $configuration['from'],
            CURLOPT_MAIL_RCPT => [$email],
            CURLOPT_USE_SSL => $configuration['plain_local'] ? CURLUSESSL_NONE : CURLUSESSL_ALL,
            CURLOPT_NOPROXY => '*',
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_RETURNTRANSFER => true,
        ];
        if ($configuration['username'] !== '') {
            $options[CURLOPT_USERNAME] = $configuration['username'];
            $options[CURLOPT_PASSWORD] = $configuration['password'];
        }

        try {
            curl_setopt_array($curl, $options);
            $result = curl_exec($curl);
            $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            $errorCode = curl_errno($curl);
            $sent = $result !== false && $status >= 200 && $status < 400;
            if (!$sent) {
                error_log('FlyHigh OTP mail failed; category=transport; code=' . $errorCode
                    . '; smtp_status=' . $status);
            }
            return $sent;
        } catch (Throwable $exception) {
            error_log('FlyHigh OTP mail failed; category=transport; exception=' . get_class($exception));
            return false;
        } finally {
            curl_close($curl);
        }
    }

    private static function configuration(): ?array
    {
        $local = is_file(__DIR__ . '/mail.local.php') ? require __DIR__ . '/mail.local.php' : [];
        if (!is_array($local)) $local = [];

        $server = trim((string) (getenv('FLYHIGH_SMTP_URL') ?: ($local['server'] ?? '')));
        $from = trim((string) (getenv('FLYHIGH_SMTP_FROM') ?: ($local['from'] ?? '')));
        $username = (string) (getenv('FLYHIGH_SMTP_USER') ?: ($local['user'] ?? ''));
        $password = (string) (getenv('FLYHIGH_SMTP_PASSWORD') ?: ($local['password'] ?? ''));
        if ($server === '' || strlen($server) > 320 || !preg_match('~^smtps?://[^/@]+$~i', $server)
            || !filter_var($from, FILTER_VALIDATE_EMAIL) || str_contains($from, "\r") || str_contains($from, "\n")
            || (($username === '') !== ($password === ''))) {
            return null;
        }

        $parts = parse_url($server);
        if (!is_array($parts) || empty($parts['host'])) return null;
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(trim((string) $parts['host'], '[]'));
        $port = (int) ($parts['port'] ?? ($scheme === 'smtps' ? 465 : 25));
        if ($port < 1 || $port > 65535) return null;

        $plainLocal = $scheme === 'smtp'
            && in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            && $username === '' && $password === '';
        if (!$plainLocal && ($username === '' || $password === '')) return null;
        if ($host === 'smtp.gmail.com' && ($port !== 587 || $scheme !== 'smtp' || $username === '')) return null;

        return [
            'server' => $server,
            'from' => $from,
            'username' => $username,
            'password' => $password,
            'plain_local' => $plainLocal,
        ];
    }
}
