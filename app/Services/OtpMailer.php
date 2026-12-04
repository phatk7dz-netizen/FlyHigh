<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

final class OtpMailer
{
    public function sendRegistrationOtp(string $email, string $name, string $otp): void
    {
        $this->sendOtp($email, $name, $otp, 'registration');
    }

    public function sendPasswordResetOtp(string $email, string $name, string $otp): void
    {
        $this->sendOtp($email, $name, $otp, 'password_reset');
    }

    private function sendOtp(string $email, string $name, string $otp, string $purpose): void
    {
        $username = $this->env('SMTP_USERNAME', 'MAIL_USERNAME');
        $password = $this->env('SMTP_PASSWORD', 'MAIL_PASSWORD');
        $from = $this->env('SMTP_FROM_EMAIL', 'MAIL_FROM_ADDRESS', 'MAIL_FROM_EMAIL') ?: $username;
        $missing = [];
        if ($username === '') $missing[] = 'SMTP_USERNAME (or MAIL_USERNAME)';
        if ($password === '') $missing[] = 'SMTP_PASSWORD (or MAIL_PASSWORD)';
        if ($from === '') $missing[] = 'SMTP_FROM_EMAIL (or MAIL_FROM_ADDRESS)';
        if ($missing !== []) {
            error_log('[FlyHigh OTP] SMTP configuration missing required variables: ' . implode(', ', $missing));
            throw new RuntimeException('SMTP is not configured.');
        }

        $host = $this->env('SMTP_HOST', 'MAIL_HOST') ?: 'smtp.gmail.com';
        $port = (int) ($this->env('SMTP_PORT', 'MAIL_PORT') ?: 587);
        $encryption = strtolower($this->env('SMTP_ENCRYPTION', 'MAIL_ENCRYPTION') ?: 'tls');
        if (!in_array($encryption, ['tls', 'starttls'], true)) {
            error_log('[FlyHigh OTP] Unsupported SMTP encryption setting; expected tls/STARTTLS for port 587.');
            throw new RuntimeException('SMTP encryption is not configured correctly.');
        }
        $mail = null;
        try {
            $mail = new PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = $host;
            $mail->SMTPAuth = true;
            $mail->Username = $username;
            $mail->Password = $password;
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = $port;
            $mail->Timeout = 8;
            $mail->SMTPKeepAlive = false;
            $mail->CharSet = PHPMailer::CHARSET_UTF8;
            $mail->SMTPDebug = 0;
            $mail->setFrom($from, (string) (getenv('SMTP_FROM_NAME') ?: 'FlyHigh'));
            $mail->addAddress($email, $name);
            $mail->isHTML(true);
            $isPasswordReset = $purpose === 'password_reset';
            $mail->Subject = $isPasswordReset ? 'Mã đặt lại mật khẩu FlyHigh' : 'Mã xác minh đăng ký FlyHigh';
            $intro = $isPasswordReset
                ? 'Mã đặt lại mật khẩu FlyHigh của bạn là:'
                : 'Mã xác minh FlyHigh của bạn là:';
            $mail->Body = '<p>' . $intro . '</p><p style="font-size:24px;font-weight:bold;letter-spacing:4px">'
                . htmlspecialchars($otp, ENT_QUOTES, 'UTF-8') . '</p><p>Mã có hiệu lực trong 5 phút.</p>';
            $mail->AltBody = $intro . ' ' . $otp . '. Mã có hiệu lực trong 5 phút.';
            $mail->send();
        } catch (\Throwable $e) {
            $diagnostic = $mail instanceof PHPMailer && $mail->ErrorInfo !== ''
                ? $mail->ErrorInfo
                : $e->getMessage();
            $diagnostic = $this->redact($diagnostic, [$username, $password, $from, $email, $otp]);
            error_log(sprintf(
                '[FlyHigh OTP] SMTP send failed; host=%s; port=%d; encryption=STARTTLS; exception=%s; detail=%s',
                $host,
                $port,
                get_class($e),
                $diagnostic
            ));
            throw new RuntimeException('Unable to send OTP.', 0, $e);
        }
    }

    private function redact(string $message, array $secrets): string
    {
        foreach ($secrets as $secret) {
            if ($secret !== '') $message = str_replace($secret, '[REDACTED]', $message);
        }
        $message = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[EMAIL]', $message) ?? $message;
        $message = preg_replace('/(?<!\d)\d{6}(?!\d)/', '[OTP]', $message) ?? $message;
        $message = preg_replace('/\b[A-Z0-9]{4}(?:\s+[A-Z0-9]{4}){3}\b/i', '[APP-PASSWORD]', $message) ?? $message;
        return substr($message, 0, 1000);
    }

    private function env(string ...$names): string
    {
        foreach ($names as $name) {
            $value = getenv($name);
            if ($value !== false && trim($value) !== '') return trim($value);
        }
        return '';
    }
}
