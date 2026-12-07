<?php
final class PaymentController
{
    public function show(string $id): void
    {
        AuthMiddleware::handle();
        $booking = $this->booking((int) $id);
        if (!$booking) { http_response_code(404); exit('Không tìm thấy đơn.'); }
        $pending = Database::connection()->prepare("SELECT payment_type FROM payments WHERE booking_id=? AND status IN ('pending','processing')");
        $pending->execute([(int)$id]); $pendingTypes=$pending->fetchAll(PDO::FETCH_COLUMN);
        $canDeposit=$booking['payment_status']==='unpaid'&&!in_array('deposit',$pendingTypes,true);
        $canBalance=$booking['payment_status']==='partial'&&!in_array('balance',$pendingTypes,true);
        $showQr=$canDeposit && input_text($_GET,'show_qr')==='1';
        $pageTitle = 'Thanh toán đơn hàng';
        require __DIR__ . '/../Views/payments/form.php';
    }

    public function submit(string $id): void
    {
        AuthMiddleware::handle();
        verify_csrf();
        $booking = $this->booking((int) $id);
        if (!$booking) { http_response_code(404); exit('Không tìm thấy đơn.'); }
        $type = input_text($_POST, 'payment_type');
        $method = input_text($_POST, 'method') ?: 'bank_transfer';
        $transferContent = input_text($_POST, 'transfer_content');
        $note = input_text($_POST, 'note');
        $amount = $type === 'deposit' ? (float) $booking['deposit_amount'] : (float) $booking['remaining_amount'];
        if (!in_array($type, ['deposit', 'balance'], true) || !in_array($method, ['bank_transfer', 'cash'], true) || $amount <= 0 || ($method === 'bank_transfer' && $transferContent === '') || !text_fits($transferContent, 255) || !text_fits($note, 1000)) {
            flash('error', 'Khoản thanh toán không hợp lệ.');
            redirect('/bookings/' . (int) $id . '/payment');
        }
        $db = Database::connection();
        if (!in_array($booking['status'], ['pending','confirmed'], true)
            || ($type === 'deposit' && $booking['payment_status'] !== 'unpaid')
            || ($type === 'balance' && $booking['payment_status'] !== 'partial')) {
            flash('error', 'Khoản thanh toán này không còn áp dụng cho đơn.');
            redirect('/bookings/' . (int) $id);
        }
        if ($type === 'balance') {
            $paidDeposit = $db->prepare("SELECT COUNT(*) FROM payments WHERE booking_id = ? AND payment_type = 'deposit' AND status IN ('paid', 'confirmed', 'success')");
            $paidDeposit->execute([(int) $id]);
            if ((int) $paidDeposit->fetchColumn() === 0) {
                flash('error', 'Bạn cần hoàn tất xác nhận khoản đặt cọc trước khi thanh toán phần còn lại.');
                redirect('/bookings/' . (int) $id . '/payment');
            }
        }
        $duplicate = $db->prepare("SELECT COUNT(*) FROM payments WHERE booking_id = ? AND payment_type = ? AND status IN ('pending', 'processing')");
        $duplicate->execute([(int) $id, $type]);
        if ((int) $duplicate->fetchColumn() > 0) {
            flash('error', 'Đơn này đã có giao dịch đang chờ kiểm tra cho khoản thanh toán đã chọn.');
            redirect('/bookings/' . (int) $id);
        }
        $dueAt = $type === 'deposit' ? $booking['deposit_deadline'] : $booking['balance_deadline'];
        if ($dueAt && strtotime($dueAt) < time()) {
            flash('error', 'Khoản thanh toán đã quá hạn. Vui lòng liên hệ nhân viên.');
            redirect('/bookings/' . (int) $id);
        }
        $existing = $db->prepare('SELECT id,status FROM payments WHERE booking_id=? AND payment_type=?');
        $existing->execute([(int)$id,$type]); $previous=$existing->fetch();
        if ($previous && $previous['status'] !== 'rejected') {
            flash('error','Khoản thanh toán này đã được ghi nhận. Vui lòng xem chi tiết đơn.');
            redirect('/bookings/' . (int)$id);
        }
        $db->beginTransaction();
        try {
            if ($previous) {
                $paymentId=(int)$previous['id'];
                $db->prepare("UPDATE payments SET amount=?,method=?,status='pending',due_at=? WHERE id=? AND status='rejected'")->execute([$amount,$method,$dueAt,$paymentId]);
            } else {
                $q = $db->prepare('INSERT INTO payments (booking_id, payment_type, amount, method, status, due_at) VALUES (?, ?, ?, ?, \'pending\', ?)');
                $q->execute([(int) $id, $type, $amount, $method, $dueAt]);
                $paymentId = (int) $db->lastInsertId();
            }
            $q = $db->prepare('INSERT INTO payment_transactions (payment_id, transfer_content, note, status, submitted_at) VALUES (?, ?, ?, \'pending\', NOW())');
            $q->execute([$paymentId, $transferContent, $note]);
            $db->commit();
        } catch(Throwable $error) { $db->rollBack(); throw $error; }
        flash('success', 'Đã gửi thông tin thanh toán. Nhân viên sẽ kiểm tra và xác nhận.');
        redirect('/bookings/' . (int) $id);
    }

    private function booking(int $id): ?array
    {
        $q = Database::connection()->prepare('SELECT b.*, t.name AS tour_name, d.departure_date FROM bookings b JOIN tour_departures d ON d.id=b.departure_id JOIN tours t ON t.id=d.tour_id WHERE b.id=? AND b.user_id=?');
        $q->execute([$id, (int) $_SESSION['user']['id']]);
        return $q->fetch() ?: null;
    }
}
