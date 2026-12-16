<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/Payment.php';

function payment_controller_index(?string $bookingId = null): void
{
    auth_middleware_handle();
    $userId = (int) $_SESSION['user']['id'];
    $mockMode = payment_mock_enabled();
    if (!$mockMode) {
        $bankBin = trim((string) (getenv('FLYHIGH_BANK_BIN') ?: ''));
        $bankAccount = trim((string) (getenv('FLYHIGH_BANK_ACCOUNT') ?: ''));
        if (!preg_match('/^\d{6,12}$/D', $bankBin) || !preg_match('/^\d{6,20}$/D', $bankAccount)) {
            flash('error', 'Thanh toán trực tuyến chưa được cấu hình. Vui lòng liên hệ FlyHigh để được hỗ trợ.');
            redirect('/bookings');
        }
    }

    $db = db_connection();
    if ($bookingId === null) {
        $bookingId = payment_latest_payable_booking($db, $userId);
    }
    if ($bookingId === null || !ctype_digit($bookingId)) {
        redirect('/bookings');
    }
    $id = (int) $bookingId;
    try {
        if ($mockMode) {
            $type = input_text($_GET, 'type') ?: 'auto';
            $data = payment_mock_checkout($db, $userId, $id, $type);
        } else {
            $data = payment_checkout($db, $userId, $id);
        }
    } catch (OutOfBoundsException) {
        error_controller_not_found();
        return;
    } catch (DomainException $error) {
        flash('error', $error->getMessage());
        redirect('/bookings/' . $id);
    }

    $payment = $data['payment'];
    if ($mockMode) {
        $reference = rawurlencode((string) $payment['transaction_code']);
        $mockPath = '/payments/mock/' . (int) $payment['id'] . '/' . $reference;
        $data['mockMode'] = true;
        $data['mockUrl'] = payment_controller_absolute_url($mockPath);
    } else {
        $data['bankBin'] = $bankBin;
        $data['bankAccount'] = $bankAccount;
        $qrQuery = http_build_query([
            'acc' => $bankAccount,
            'bank' => $bankBin,
            'amount' => (int) $payment['amount'],
            'des' => $payment['transfer_content'],
            'template' => 'compact',
        ]);
        $data['qrUrl'] = 'https://vietqr.app/img?' . $qrQuery;
    }
    view('payments/index', $data);
}

function payment_controller_status(string $bookingId): void
{
    auth_middleware_handle();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, private');
    try {
        $state = payment_status(db_connection(), (int) $_SESSION['user']['id'], (int) $bookingId);
        $state['success_url'] = base_url('/bookings/' . (int) $bookingId);
        echo json_encode($state, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    } catch (OutOfBoundsException) {
        http_response_code(404);
        echo json_encode(['error' => 'not_found']);
    }
}

function payment_controller_mock(string $paymentId, string $reference): void
{
    if (!payment_mock_enabled() || !ctype_digit($paymentId)) {
        error_controller_not_found();
        return;
    }
    try {
        $payment = payment_mock_transaction(db_connection(), (int) $paymentId, $reference);
    } catch (OutOfBoundsException) {
        error_controller_not_found();
        return;
    }
    view('payments/mock', ['payment' => $payment, 'reference' => $reference]);
}

function payment_controller_mock_result(string $paymentId, string $reference): void
{
    if (!payment_mock_enabled() || !ctype_digit($paymentId)) {
        error_controller_not_found();
        return;
    }
    verify_csrf();
    $mockPath = '/payments/mock/' . (int) $paymentId . '/' . rawurlencode($reference);
    try {
        $result = payment_apply_mock_result(db_connection(), (int) $paymentId, $reference, input_text($_POST, 'result'));
    } catch (OutOfBoundsException) {
        error_controller_not_found();
        return;
    } catch (DomainException $error) {
        flash('error', $error->getMessage());
        redirect($mockPath);
    }

    $status = $result['status'];
    $bookingId = (int) $result['bookingId'];
    if ($status === 'awaiting_review') {
        flash('success', 'Đã gửi chứng từ thanh toán giả lập. Đơn tour sẽ được xác nhận sau khi nhân viên kiểm tra và chấp nhận.');
        redirect('/bookings/' . $bookingId);
    }
    if ($status === 'success') {
        if (($result['paymentType'] ?? '') === 'deposit' && (float) ($result['remainingAmount'] ?? 0) > 0) {
            redirect('/payments/' . $bookingId . '?type=balance');
        }
        redirect('/bookings/' . $bookingId);
    }
    if ($status === 'failed') {
        flash('error', 'Giao dịch thử nghiệm thất bại. Bạn có thể quay lại đơn hàng để tạo giao dịch mới.');
    } else {
        flash('success', 'Giao dịch thử nghiệm đã hết hạn. Bạn có thể quay lại đơn hàng để tạo giao dịch mới.');
    }
    redirect($mockPath);
}

function payment_controller_absolute_url(string $path): string
{
    $appUrl = trim((string) (getenv('APP_URL') ?: ''));
    if ($appUrl !== '') {
        return rtrim($appUrl, '/') . base_url($path);
    }
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    if (!preg_match('/^[a-z0-9.-]+(?::[0-9]{1,5})?$/iD', $host)) {
        $host = 'localhost';
    }
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (int) ($_SERVER['SERVER_PORT'] ?? 80) === 443;
    $scheme = $isHttps ? 'https' : 'http';
    return $scheme . '://' . $host . base_url($path);
}

function payment_controller_webhook(): void
{
    header('Content-Type: application/json; charset=utf-8');
    $secret = (string) (getenv('SEPAY_WEBHOOK_SECRET') ?: '');
    $raw = file_get_contents('php://input') ?: '';
    $signature = $_SERVER['HTTP_X_SEPAY_SIGNATURE'] ?? '';
    $timestamp = (int) ($_SERVER['HTTP_X_SEPAY_TIMESTAMP'] ?? 0);

    // Kiểm tra chữ ký trên nội dung gốc và từ chối thông báo đã quá hạn.
    $expected = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $raw, $secret);
    if ($secret === '' || abs(time() - $timestamp) > 300 || !hash_equals($expected, $signature)) {
        http_response_code(401);
        echo json_encode(['success' => false]);
        return;
    }

    $event = json_decode($raw, true);
    if (!is_array($event) || !isset($event['id'], $event['transferAmount'], $event['accountNumber'], $event['content'], $event['transferType'])) {
        http_response_code(400);
        echo json_encode(['success' => false]);
        return;
    }
    try {
        payment_receive(db_connection(), $event);
        echo json_encode(['success' => true]);
    } catch (Throwable $error) {
        error_log('SePay webhook error: ' . $error->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false]);
    }
}
