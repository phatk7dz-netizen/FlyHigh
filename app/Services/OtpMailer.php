<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

final class OtpMailer
{
    public function sendRegistrationOtp(string $email, string $name, string $otp): void
    {
        if (!$this->sendMessage($email, $name, 'Mã xác minh đăng ký FlyHigh',
            '<p>Mã xác minh FlyHigh của bạn là:</p><p style="font-size:24px;font-weight:bold;letter-spacing:4px">'
                . $this->escape($otp) . '</p><p>Mã có hiệu lực trong 5 phút.</p>',
            'Mã xác minh FlyHigh của bạn là: ' . $otp . '. Mã có hiệu lực trong 5 phút.')) {
            throw new RuntimeException('Unable to send registration OTP.');
        }
    }

    public function sendRegistrationCompleted(string $email, string $name): bool
    {
        $safeName = $this->escape($name);
        $html = '<p>Chúc mừng ' . $safeName . ', tài khoản FlyHigh của bạn đã được đăng ký thành công.</p>'
            . '<p>Bạn có thể đăng nhập để khám phá tour và quản lý các đơn đặt tour của mình.</p>';
        $alt = 'Chúc mừng ' . $name . ', tài khoản FlyHigh của bạn đã được đăng ký thành công. Bạn có thể đăng nhập để khám phá tour và quản lý các đơn đặt tour của mình.';
        return $this->sendMessage($email, $name, 'FlyHigh - Đăng ký tài khoản thành công', $html, $alt);
    }

    public function sendPasswordResetOtp(string $email, string $name, string $otp): void
    {
        if (!$this->sendMessage($email, $name, 'Mã đặt lại mật khẩu FlyHigh',
            '<p>Mã đặt lại mật khẩu FlyHigh của bạn là:</p><p style="font-size:24px;font-weight:bold;letter-spacing:4px">'
                . $this->escape($otp) . '</p><p>Mã có hiệu lực trong 5 phút.</p>',
            'Mã đặt lại mật khẩu FlyHigh của bạn là: ' . $otp . '. Mã có hiệu lực trong 5 phút.')) {
            throw new RuntimeException('Unable to send password reset OTP.');
        }
    }

    public function sendBookingPlaced(array $booking): void
    {
        $code = $this->escape($booking['booking_code'] ?? '');
        $tour = $this->escape($booking['tour_name'] ?? 'Tour FlyHigh');
        $date = $this->escape($booking['departure_date'] ?? 'Đang cập nhật');
        $amount = $this->money($booking['total_amount'] ?? 0);
        $status = $this->escape($booking['payment_status'] ?? 'unpaid');
        $html = '<p>FlyHigh đã nhận được đơn đặt tour của bạn.</p>' . $this->bookingSummary($code, $tour, $date, $amount)
            . '<p>Đơn hàng đang được xử lý. Vui lòng đăng nhập FlyHigh để thanh toán hoặc theo dõi trạng thái đơn.</p>'
            . '<p>Trạng thái thanh toán hiện tại: <strong>' . $status . '</strong></p>';
        $alt = "FlyHigh đã nhận đơn đặt tour {$booking['booking_code']}. Tour: {$booking['tour_name']}. Khởi hành: {$booking['departure_date']}. Tổng tiền: {$amount}. Vui lòng đăng nhập FlyHigh để theo dõi đơn.";
        $this->sendMessage((string) ($booking['contact_email'] ?? ''), (string) ($booking['contact_name'] ?? ''),
            'FlyHigh đã nhận đơn đặt tour ' . (string) ($booking['booking_code'] ?? ''), $html, $alt);
    }

    public function sendBookingConfirmed(array $booking): bool
    {
        $code = $this->escape($booking['booking_code'] ?? '');
        $tour = $this->escape($booking['tour_name'] ?? 'Tour FlyHigh');
        $date = $this->escape($booking['departure_date'] ?? 'Đang cập nhật');
        $amount = $this->money($booking['total_amount'] ?? 0);
        $remaining = $this->money($booking['remaining_amount'] ?? 0);
        $html = '<p>Nhân viên FlyHigh đã kiểm tra thanh toán và xác nhận đơn đặt tour của bạn thành công.</p>'
            . $this->bookingSummary($code, $tour, $date, $amount)
            . '<p>Số tiền còn lại cần thanh toán: <strong>' . $this->escape($remaining) . '</strong>.</p>'
            . '<p>Bạn có thể đăng nhập FlyHigh để xem chi tiết đơn và thanh toán phần còn lại.</p>';
        $alt = "Đơn đặt tour {$booking['booking_code']} đã được nhân viên xác nhận thành công. Tour: {$booking['tour_name']}. Còn lại: {$remaining}.";
        return $this->sendMessage((string) ($booking['contact_email'] ?? ''), (string) ($booking['contact_name'] ?? ''),
            'FlyHigh xác nhận đặt tour thành công ' . (string) ($booking['booking_code'] ?? ''), $html, $alt);
    }

    public function sendBookingConfirmation(array $booking): bool
    {
        $code = $this->escape($booking['booking_code'] ?? '');
        $tour = $this->escape($booking['tour_name'] ?? 'Tour FlyHigh');
        $date = $this->escape($booking['departure_date'] ?? 'To be confirmed');
        $total = $this->money($booking['total_amount'] ?? 0);
        $remaining = $this->money($booking['remaining_amount'] ?? 0);
        $html = '<p>Your FlyHigh tour booking has been confirmed by our staff.</p>'
            . $this->bookingSummary($code, $tour, $date, $total)
            . '<p>Remaining balance: <strong>' . $this->escape($remaining) . '</strong>.</p>'
            . '<p>Sign in to FlyHigh to view your booking and pay the remaining balance.</p>';
        $alt = "Your FlyHigh tour booking {$booking['booking_code']} has been confirmed. Tour: {$booking['tour_name']}. Remaining balance: {$remaining}.";
        $email = (string) ($booking['contact_email'] ?? '');
        $sent = $this->sendMessage($email, (string) ($booking['contact_name'] ?? ''),
            'FlyHigh - Tour booking confirmed ' . (string) ($booking['booking_code'] ?? ''), $html, $alt);
        if ($sent) {
            $domain = str_contains($email, '@') ? substr(strrchr($email, '@'), 1) : 'invalid';
            error_log(sprintf('[FlyHigh mail] Booking confirmation accepted by SMTP; booking=%s; recipient_domain=%s',
                preg_replace('/[^A-Za-z0-9-]/', '', (string) ($booking['booking_code'] ?? '')), $domain));
        }
        return $sent;
    }

    public function sendBookingCancellation(array $booking): bool
    {
        $code = $this->escape($booking['booking_code'] ?? '');
        $tour = $this->escape($booking['tour_name'] ?? 'Tour FlyHigh');
        $date = $this->escape($booking['departure_date'] ?? 'To be confirmed');
        $total = $this->money($booking['total_amount'] ?? 0);
        $refund = $this->money($booking['refund_amount'] ?? 0);
        $html = '<p>Your FlyHigh tour cancellation has been approved.</p>'
            . $this->bookingSummary($code, $tour, $date, $total)
            . '<p>Expected refund: <strong>' . $this->escape($refund) . '</strong>.</p>'
            . '<p>Contact FlyHigh support if you have questions about the cancellation.</p>';
        $alt = "Your FlyHigh booking {$booking['booking_code']} has been cancelled. Tour: {$booking['tour_name']}. Expected refund: {$refund}.";
        $email = (string) ($booking['contact_email'] ?? '');
        $sent = $this->sendMessage($email, (string) ($booking['contact_name'] ?? ''),
            'FlyHigh - Tour cancellation approved ' . (string) ($booking['booking_code'] ?? ''), $html, $alt);
        if ($sent) {
            $domain = str_contains($email, '@') ? substr(strrchr($email, '@'), 1) : 'invalid';
            error_log(sprintf('[FlyHigh mail] Cancellation confirmation accepted by SMTP; booking=%s; recipient_domain=%s',
                preg_replace('/[^A-Za-z0-9-]/', '', (string) ($booking['booking_code'] ?? '')), $domain));
        }
        return $sent;
    }

    public function sendCancellationRequest(array $booking): bool
    {
        $code = $this->escape($booking['booking_code'] ?? '');
        $tour = $this->escape($booking['tour_name'] ?? 'Tour FlyHigh');
        $date = $this->escape($booking['departure_date'] ?? 'To be confirmed');
        $amount = $this->money($booking['total_amount'] ?? 0);
        $html = '<p>We received your request to cancel your FlyHigh tour booking. It is waiting for review and is not cancelled yet.</p>'
            . $this->bookingSummary($code, $tour, $date, $amount)
            . '<p>We will email you again when the cancellation request has been reviewed.</p>';
        $alt = "We received your request to cancel FlyHigh booking {$booking['booking_code']}. The request is waiting for review and the booking is not cancelled yet.";
        return $this->sendMessage((string) ($booking['contact_email'] ?? ''), (string) ($booking['contact_name'] ?? ''),
            'FlyHigh - Cancellation request received ' . (string) ($booking['booking_code'] ?? ''), $html, $alt);
    }

    public function sendCancellationRequested(array $booking): void
    {
        $code = $this->escape($booking['booking_code'] ?? '');
        $tour = $this->escape($booking['tour_name'] ?? 'Tour FlyHigh');
        $date = $this->escape($booking['departure_date'] ?? 'Đang cập nhật');
        $amount = $this->money($booking['total_amount'] ?? 0);
        $html = '<p>FlyHigh đã nhận yêu cầu hủy tour của bạn. Yêu cầu đang chờ xử lý; đơn chưa được xác nhận hủy.</p>'
            . $this->bookingSummary($code, $tour, $date, $amount)
            . '<p>Chúng tôi sẽ gửi email khác khi có kết quả xử lý.</p>';
        $alt = "FlyHigh đã nhận yêu cầu hủy đơn {$booking['booking_code']} cho tour {$booking['tour_name']}. Yêu cầu đang chờ xử lý; đơn chưa được xác nhận hủy.";
        $this->sendMessage((string) ($booking['contact_email'] ?? ''), (string) ($booking['contact_name'] ?? ''),
            'FlyHigh đã nhận yêu cầu hủy đơn ' . (string) ($booking['booking_code'] ?? ''), $html, $alt);
    }

    public function sendBookingCancelled(array $booking): bool
    {
        $code = $this->escape($booking['booking_code'] ?? '');
        $tour = $this->escape($booking['tour_name'] ?? 'Tour FlyHigh');
        $date = $this->escape($booking['departure_date'] ?? 'Đang cập nhật');
        $amount = $this->money($booking['total_amount'] ?? 0);
        $refund = $this->money($booking['refund_amount'] ?? 0);
        $html = '<p>Yêu cầu hủy đã được duyệt. Đơn tour của bạn đã được hủy thành công.</p>'
            . $this->bookingSummary($code, $tour, $date, $amount)
            . '<p>Số tiền hoàn dự kiến theo kết quả xử lý: <strong>' . $this->escape($refund) . '</strong>.</p>'
            . '<p>Nếu cần hỗ trợ, vui lòng liên hệ FlyHigh.</p>';
        $alt = "Đơn {$booking['booking_code']} đã được hủy thành công. Tour: {$booking['tour_name']}. Số tiền hoàn dự kiến: {$refund}.";
        return $this->sendMessage((string) ($booking['contact_email'] ?? ''), (string) ($booking['contact_name'] ?? ''),
            'FlyHigh xác nhận hủy đơn ' . (string) ($booking['booking_code'] ?? ''), $html, $alt);
    }

    private function bookingSummary(string $code, string $tour, string $date, string $amount): string
    {
        return '<table role="presentation" style="border-collapse:collapse;width:100%;max-width:560px">'
            . '<tr><td style="padding:8px;border-bottom:1px solid #ddd">Mã đơn</td><td style="padding:8px;border-bottom:1px solid #ddd"><strong>' . $code . '</strong></td></tr>'
            . '<tr><td style="padding:8px;border-bottom:1px solid #ddd">Tour</td><td style="padding:8px;border-bottom:1px solid #ddd">' . $tour . '</td></tr>'
            . '<tr><td style="padding:8px;border-bottom:1px solid #ddd">Khởi hành</td><td style="padding:8px;border-bottom:1px solid #ddd">' . $date . '</td></tr>'
            . '<tr><td style="padding:8px">Tổng tiền</td><td style="padding:8px"><strong>' . $this->escape($amount) . '</strong></td></tr></table>';
    }

    private function sendMessage(string $email, string $name, string $subject, string $html, string $alt): bool
    {
        $username = $this->env('SMTP_USERNAME', 'MAIL_USERNAME');
        $password = $this->env('SMTP_PASSWORD', 'MAIL_PASSWORD');
        $from = $this->env('SMTP_FROM_EMAIL', 'MAIL_FROM_ADDRESS', 'MAIL_FROM_EMAIL') ?: $username;
        $missing = [];
        if ($email === '') $missing[] = 'recipient';
        if ($username === '') $missing[] = 'SMTP_USERNAME';
        if ($password === '') $missing[] = 'SMTP_PASSWORD';
        if ($from === '') $missing[] = 'SMTP_FROM_EMAIL';
        if ($missing !== []) {
            error_log('[FlyHigh mail] Email not sent; missing configuration: ' . implode(', ', $missing) . '.');
            return false;
        }

        $host = $this->env('SMTP_HOST', 'MAIL_HOST') ?: 'smtp.gmail.com';
        $port = (int) ($this->env('SMTP_PORT', 'MAIL_PORT') ?: 587);
        $encryption = strtolower($this->env('SMTP_ENCRYPTION', 'MAIL_ENCRYPTION') ?: 'tls');
        if (!in_array($encryption, ['tls', 'starttls'], true)) {
            error_log('[FlyHigh mail] Email not sent: SMTP encryption must be STARTTLS.');
            return false;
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
            $mail->Subject = $subject;
            $mail->Body = '<div style="font-family:Arial,sans-serif;color:#173a32;line-height:1.65">'
                . '<h2 style="color:#087f79">FlyHigh</h2>' . $html . '</div>';
            $mail->AltBody = $alt;
            $mail->send();
            return true;
        } catch (Throwable $error) {
            // Include PHPMailer’s SMTP response so a rejected Gmail login or recipient
            // is diagnosable from the PHP error log without exposing credentials.
            $detail = $mail instanceof PHPMailer ? ($mail->ErrorInfo ?: $error->getMessage()) : $error->getMessage();
            $detail = preg_replace('/(?:' . preg_quote($username, '/') . '|' . preg_quote($from, '/') . ')/i', '[redacted]', (string) $detail) ?? '';
            error_log(sprintf('[FlyHigh mail] SMTP delivery failed; host=%s; port=%d; error=%s; detail=%s', $host, $port, get_class($error), substr($detail, 0, 500)));
            return false;
        }
    }

    private function money(string|int|float $amount): string
    {
        return number_format((float) $amount, 0, ',', '.') . ' ₫';
    }

    private function escape(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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
