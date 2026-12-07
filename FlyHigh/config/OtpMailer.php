<?php
final class OtpMailer
{
    public static function digest(int $id, string $code): string
    {
        // Stable local fallback for Laragon. Set FLYHIGH_OTP_KEY in production.
        $key = getenv('FLYHIGH_OTP_KEY') ?: 'FlyHighLocalOtpKey_2026_ChangeForProduction_32';
        if (strlen($key) < 32) {
            throw new RuntimeException('OTP secret is not configured.');
        }
        return substr(hash_hmac('sha256', $id . ':' . $code, $key), 0, 18);
    }

    public static function send(string $email, string $code): bool
    {
        if (filter_var(getenv('FLYHIGH_OTP_MOCK'), FILTER_VALIDATE_BOOLEAN)) {
            error_log('FlyHigh OTP mock code for ' . $email . ': ' . $code);
            return true;
        }
        $local = is_file(__DIR__ . '/mail.local.php') ? require __DIR__ . '/mail.local.php' : [];
        $server = getenv('FLYHIGH_SMTP_URL') ?: ($local['server'] ?? '');
        $from = getenv('FLYHIGH_SMTP_FROM') ?: ($local['from'] ?? '');
        $smtpUser = getenv('FLYHIGH_SMTP_USER') ?: ($local['user'] ?? '');
        $smtpPassword = getenv('FLYHIGH_SMTP_PASSWORD') ?: ($local['password'] ?? '');
        if (!function_exists('curl_init') || !$server || !preg_match('~^smtps?://[^/@]+$~i', $server)
            || !$from || !filter_var($from, FILTER_VALIDATE_EMAIL) || !$smtpUser || !$smtpPassword
            || preg_match('/[\r\n]/', $from . $email)) {
            error_log('FlyHigh OTP: SMTP configuration or PHP cURL is unavailable.');
            return false;
        }
        $body = "From: <$from>\r\nTo: <$email>\r\nSubject: FlyHigh - Email verification\r\n"
            . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n"
            . "Ma xac thuc FlyHigh: $code\r\nMa co hieu luc trong 5 phut.\r\n";
        $tempFile = tempnam(sys_get_temp_dir(), 'flyhigh-otp-');
        if ($tempFile === false || file_put_contents($tempFile, $body) === false) {
            error_log('FlyHigh OTP: unable to create SMTP payload file.');
            return false;
        }
        $stream = fopen($tempFile, 'rb');
        if ($stream === false) {
            @unlink($tempFile);
            error_log('FlyHigh OTP: unable to open SMTP payload file.');
            return false;
        }
        $curl = curl_init($server);
        curl_setopt_array($curl, [
            CURLOPT_UPLOAD => true,
            CURLOPT_INFILE => $stream,
            CURLOPT_INFILESIZE => filesize($tempFile),
            CURLOPT_MAIL_FROM => $from,
            CURLOPT_MAIL_RCPT => [$email],
            CURLOPT_USERNAME => $smtpUser,
            CURLOPT_PASSWORD => $smtpPassword,
            CURLOPT_USE_SSL => CURLUSESSL_ALL,
            CURLOPT_NOPROXY => '*',
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_RETURNTRANSFER => true,
        ]);
        $result = curl_exec($curl);
        $sent = $result !== false && curl_getinfo($curl, CURLINFO_RESPONSE_CODE) < 400;
        if (!$sent) {
            error_log('FlyHigh OTP SMTP error: ' . curl_error($curl));
        }
        curl_close($curl);
        fclose($stream);
        @unlink($tempFile);
        return $sent;
    }
}
