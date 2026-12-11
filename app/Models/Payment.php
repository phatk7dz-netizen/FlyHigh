<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseModel.php';

final class Payment extends BaseModel
{
    public static function mockEnabled(): bool
    {
        $environment = strtolower(trim((string) (getenv('APP_ENV') ?: '')));
        return strtolower(trim((string) (getenv('PAYMENT_MODE') ?: ''))) === 'mock'
            && in_array($environment, ['development', 'testing'], true);
    }

    public function mockCheckout(int $userId, int $bookingId, string $requestedType = 'auto'): array
    {
        if (!self::mockEnabled()) throw new DomainException('Thanh toán giả lập không được bật trong môi trường này.');
        if (!in_array($requestedType, ['auto', 'deposit', 'balance', 'full'], true)) $requestedType = 'auto';
        $this->db->beginTransaction();
        try {
            $q = $this->db->prepare("SELECT b.*,t.name AS tour_name,d.departure_date FROM bookings b
                JOIN tour_departures d ON d.id=b.departure_id JOIN tours t ON t.id=d.tour_id
                WHERE b.id=? AND b.user_id=? FOR UPDATE");
            $q->execute([$bookingId, $userId]);
            $booking = $q->fetch();
            if (!$booking) throw new OutOfBoundsException();
            $expireTransactions = $this->db->prepare("UPDATE payment_transactions pt JOIN payments p ON p.id=pt.payment_id
                SET pt.status='expired',pt.transaction_status='expired',pt.verified_at=NOW(),pt.verify_note='Mock payment expired'
                WHERE p.booking_id=? AND p.method='mock' AND p.status='pending' AND p.due_at<=NOW() AND pt.transaction_status='pending'");
            $expireTransactions->execute([$bookingId]);
            $expirePayments = $this->db->prepare("UPDATE payments SET status='expired',payment_status='expired'
                WHERE booking_id=? AND method='mock' AND status='pending' AND due_at<=NOW()");
            $expirePayments->execute([$bookingId]);
            $office = $this->db->prepare("SELECT 1 FROM payments WHERE booking_id=? AND method='cash' AND payment_type IN ('full','balance') LIMIT 1");
            $office->execute([$bookingId]);
            if ($office->fetchColumn()) throw new DomainException('Đơn này được thanh toán tại văn phòng.');
            if (in_array(strtolower((string) $booking['status']), ['cancelled','canceled','rejected','completed','expired'], true)) {
                throw new DomainException('Đơn hàng đã đóng nên không thể thanh toán.');
            }

            $totalCents = $this->toCents($booking['total_amount']);
            $depositCents = $this->toCents($booking['deposit_amount']);
            if ($depositCents <= 0) $depositCents = (int) (ceil($totalCents * 0.25 / 100) * 100);
            $depositCents = min($totalCents, $depositCents);
            $receivedCents = $this->toCents($this->verifiedAmount($bookingId));
            $type = $requestedType === 'auto'
                ? ($receivedCents >= $depositCents ? 'balance' : 'deposit')
                : $requestedType;
            if ($type === 'deposit' && $receivedCents >= $depositCents) throw new DomainException('Khoản đặt cọc đã được thanh toán.');
            if ($type === 'balance' && $receivedCents < $depositCents) throw new DomainException('Bạn cần thanh toán tiền đặt cọc trước.');
            if ($type === 'full' && $receivedCents <= 0 && $totalCents <= 0) throw new DomainException('Đơn hàng không có số tiền cần thanh toán.');
            $targetCents = match ($type) {
                'deposit' => $depositCents,
                'balance', 'full' => $totalCents,
            };
            $amountCents = $targetCents - $receivedCents;
            if ($amountCents <= 0) throw new DomainException('Đơn hàng đã được thanh toán đầy đủ.');
            $deadlineColumn = $type === 'deposit' ? 'deposit_deadline' : 'balance_deadline';
            if (!empty($booking[$deadlineColumn])) {
                $deadline = $this->db->prepare('SELECT ? <= NOW()');
                $deadline->execute([$booking[$deadlineColumn]]);
                if ((bool) $deadline->fetchColumn()) throw new DomainException('Đã quá hạn thanh toán cho đơn này.');
            }
            $amount = number_format($amountCents / 100, 2, '.', '');
            $find = $this->db->prepare("SELECT p.*,pt.id AS transaction_id,pt.transaction_code AS transaction_code
                FROM payments p JOIN payment_transactions pt ON pt.payment_id=p.id
                WHERE p.booking_id=? AND p.payment_type=? AND p.amount=? AND p.method='mock'
                  AND p.status='pending' AND p.due_at>NOW() AND pt.transaction_status='pending'
                ORDER BY pt.id DESC LIMIT 1");
            $find->execute([$bookingId, $type, $amount]);
            $payment = $find->fetch();
            if (!$payment) {
                $reference = 'MOCK-' . strtoupper(bin2hex(random_bytes(12)));
                $insert = $this->db->prepare("INSERT INTO payments
                    (booking_id,payment_type,amount,method,status,due_at,payment_code,payment_method,payment_status)
                    VALUES (?,?,?,'mock','pending',LEAST(DATE_ADD(NOW(),INTERVAL 20 MINUTE),COALESCE(?,DATE_ADD(NOW(),INTERVAL 20 MINUTE))),?,'mock','pending')");
                $insert->execute([$bookingId, $type, $amount, $booking[$deadlineColumn] ?: null, $type]);
                $paymentId = (int) $this->db->lastInsertId();
                $insertTransaction = $this->db->prepare("INSERT INTO payment_transactions
                    (payment_id,transfer_content,expected_amount,status,transaction_reference,transaction_code,transaction_status,created_at)
                    VALUES (?,?,?,'pending',?,?,'pending',NOW())");
                $insertTransaction->execute([$paymentId, $reference, $amount, $reference, $reference]);
                $get = $this->db->prepare('SELECT p.*,pt.id AS transaction_id,pt.transaction_code AS transaction_code FROM payments p JOIN payment_transactions pt ON pt.payment_id=p.id WHERE p.id=?');
                $get->execute([$paymentId]);
                $payment = $get->fetch();
            }
            $payment['transfer_content'] = $payment['transaction_code'];
            $this->db->commit();
            return ['booking'=>$booking,'payment'=>$payment,'receivedAmount'=>$receivedCents / 100];
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    public function mockTransaction(int $paymentId, string $reference): array
    {
        if (!self::mockEnabled()) throw new DomainException('Thanh toán giả lập không được bật trong môi trường này.');
        $query = $this->db->prepare("SELECT p.id AS payment_id,p.booking_id,p.payment_type,p.amount,p.status AS payment_status,
            p.due_at,p.payment_method,p.method,pt.id AS transaction_id,pt.transaction_code,pt.transaction_status,
            pt.received_amount,pt.transaction_reference,
            b.booking_code,b.total_amount FROM payments p JOIN payment_transactions pt ON pt.payment_id=p.id
            JOIN bookings b ON b.id=p.booking_id WHERE p.id=? AND p.method='mock' AND pt.transaction_code=?");
        $query->execute([$paymentId, $reference]);
        $row = $query->fetch();
        if (!$row) throw new OutOfBoundsException();
        $this->expireMockTransaction((int) $row['transaction_id']);
        $query->execute([$paymentId, $reference]);
        return $query->fetch() ?: throw new OutOfBoundsException();
    }

    public function applyMockResult(int $paymentId, string $reference, string $result): array
    {
        if (!self::mockEnabled()) throw new DomainException('Thanh toán giả lập không được bật trong môi trường này.');
        if (!in_array($result, ['success','failed','expired'], true)) throw new DomainException('Kết quả thanh toán không hợp lệ.');
        $this->db->beginTransaction();
        try {
            $identity = $this->db->prepare("SELECT p.booking_id FROM payments p JOIN payment_transactions pt ON pt.payment_id=p.id
                WHERE p.id=? AND p.method='mock' AND pt.transaction_code=?");
            $identity->execute([$paymentId,$reference]);
            $bookingId=$identity->fetchColumn();
            if (!$bookingId) throw new OutOfBoundsException();
            $bookingLock=$this->db->prepare('SELECT id FROM bookings WHERE id=? FOR UPDATE');
            $bookingLock->execute([$bookingId]);
            if (!$bookingLock->fetchColumn()) throw new OutOfBoundsException();
            $query = $this->db->prepare("SELECT p.id AS payment_id,p.booking_id,p.amount,p.payment_type,p.method,p.status AS payment_status,p.due_at,
                pt.id AS transaction_id,pt.transaction_status,pt.transaction_code,pt.received_amount,
                b.total_amount,b.remaining_amount,
                b.status AS booking_status
                FROM payments p JOIN payment_transactions pt ON pt.payment_id=p.id JOIN bookings b ON b.id=p.booking_id
                WHERE p.id=? AND p.method='mock' AND pt.transaction_code=? FOR UPDATE");
            $query->execute([$paymentId, $reference]);
            $row = $query->fetch() ?: throw new OutOfBoundsException();
            $status = strtolower((string) $row['transaction_status']);
            if ($status === 'verified') {
                $this->db->commit();
                return ['status'=>'success','bookingId'=>(int)$row['booking_id'],
                    'paymentType'=>(string)$row['payment_type'],'remainingAmount'=>(float)$row['remaining_amount']];
            }
            if ($status === 'pending' && (float) ($row['received_amount'] ?? 0) > 0) {
                $this->db->commit();
                return ['status'=>'awaiting_review','bookingId'=>(int)$row['booking_id'],
                    'paymentType'=>(string)$row['payment_type']];
            }
            if (in_array($status, ['failed','expired','rejected'], true)) { $this->db->commit(); return ['status'=>$status,'bookingId'=>(int)$row['booking_id']]; }
            $isExpired = strtotime((string)$row['due_at']) <= time();
            $closed = in_array(strtolower((string)$row['booking_status']), ['cancelled','canceled','rejected','completed','expired'], true);
            if ($isExpired || $result === 'expired') $result = 'expired';
            if ($closed) throw new DomainException('Đơn hàng đã đóng, giao dịch không thể tiếp tục.');
            if ($result === 'failed') {
                $this->setMockTerminalStatus((int)$row['payment_id'],(int)$row['transaction_id'],'failed');
                $this->db->commit();
                return ['status'=>'failed','bookingId'=>(int)$row['booking_id']];
            }
            if ($result === 'expired') {
                $this->setMockTerminalStatus((int)$row['payment_id'],(int)$row['transaction_id'],'expired');
                $this->db->commit();
                return ['status'=>'expired','bookingId'=>(int)$row['booking_id']];
            }
            $amountCents = $this->toCents($row['amount']);
            $alreadyReceived = $this->toCents($this->verifiedAmount((int)$row['booking_id']));
            $totalCents = $this->toCents($row['total_amount']);
            if ($amountCents <= 0 || $alreadyReceived + $amountCents > $totalCents) throw new DomainException('Số tiền giả lập không khớp với khoản còn phải thanh toán.');
            $amount = number_format($amountCents / 100,2,'.','');
            $transaction = $this->db->prepare("UPDATE payment_transactions SET received_amount=?,amount=?,received_at=NOW(),transaction_at=NOW(),
                verify_note='Mock invoice submitted for Staff review; test only, no real money.'
                WHERE id=? AND transaction_status='pending' AND (received_amount IS NULL OR received_amount=0)");
            $transaction->execute([$amount,$amount,$row['transaction_id']]);
            if ($transaction->rowCount() !== 1) throw new DomainException('Chứng từ giả lập đã được gửi để nhân viên kiểm tra.');
            $this->db->commit();
            return ['status'=>'awaiting_review','bookingId'=>(int)$row['booking_id'],
                'paymentType'=>(string)$row['payment_type'],'amount'=>$amount];
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
    }

    private function setMockTerminalStatus(int $paymentId, int $transactionId, string $status): void
    {
        $transaction = $this->db->prepare('UPDATE payment_transactions SET status=?,transaction_status=?,verified_at=NOW(),verify_note=? WHERE id=? AND transaction_status=\'pending\'');
        $transaction->execute([$status,$status,'Mock payment: '.$status,$transactionId]);
        $payment = $this->db->prepare('UPDATE payments SET status=?,payment_status=? WHERE id=? AND method=\'mock\' AND status=\'pending\'');
        $payment->execute([$status,$status,$paymentId]);
    }

    private function expireMockTransaction(int $transactionId): void
    {
        $query = $this->db->prepare("SELECT p.id,p.due_at FROM payments p JOIN payment_transactions pt ON pt.payment_id=p.id
            WHERE pt.id=? AND p.method='mock' AND p.status='pending' AND pt.transaction_status='pending'
              AND COALESCE(pt.received_amount,0)=0");
        $query->execute([$transactionId]);
        $row = $query->fetch();
        if ($row && strtotime((string)$row['due_at']) <= time()) $this->setMockTerminalStatus((int)$row['id'],$transactionId,'expired');
    }

    private function toCents(string|int|float $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    public function checkout(int $userId, int $bookingId): array
    {
        $this->db->beginTransaction();
        try {
            $q = $this->db->prepare("SELECT b.*, t.name tour_name, d.departure_date FROM bookings b JOIN tour_departures d ON d.id=b.departure_id JOIN tours t ON t.id=d.tour_id WHERE b.id=? AND b.user_id=? FOR UPDATE");
            $q->execute([$bookingId, $userId]); $b = $q->fetch();
            if (!$b) throw new OutOfBoundsException();
            $office = $this->db->prepare("SELECT 1 FROM payments WHERE booking_id=? AND method='cash' AND payment_type IN ('full','balance') LIMIT 1");
            $office->execute([$bookingId]);
            if ($office->fetchColumn()) throw new DomainException('Đơn này thanh toán bằng tiền mặt tại văn phòng.');
            if (in_array(strtolower((string) $b['status']), ['cancelled', 'canceled', 'rejected', 'completed', 'expired'], true)) {
                throw new DomainException('Đơn hàng đã đóng nên không thể thanh toán.');
            }
            $paymentStatus = strtolower((string) $b['payment_status']);
            if ($paymentStatus === 'paid') throw new DomainException('Đơn hàng đã được thanh toán đầy đủ.');
            if (!in_array($paymentStatus, ['unpaid', 'pending', 'partial', 'partially_paid'], true)) {
                throw new DomainException('Trạng thái thanh toán của đơn chưa cho phép tạo giao dịch.');
            }
            $received = $this->verifiedAmount($bookingId);
            $total = (float) $b['total_amount'];
            $deposit = (float) $b['deposit_amount'];
            if ($deposit <= 0) {
                $percent = $this->db->query("SELECT setting_value FROM system_settings WHERE setting_key='deposit_percent'")->fetchColumn();
                $deposit = ceil($total * (is_numeric($percent) ? max(0, min(100, (float) $percent)) : 25) / 100);
            }
            $type = $received + 0.005 < $deposit ? 'deposit' : 'balance';
            $deadlineColumn = $type === 'deposit' ? 'deposit_deadline' : 'balance_deadline';
            if (!empty($b[$deadlineColumn])) {
                $deadlineCheck = $this->db->prepare('SELECT ? <= NOW()');
                $deadlineCheck->execute([$b[$deadlineColumn]]);
                if ((bool) $deadlineCheck->fetchColumn()) {
                    throw new DomainException('Đã quá hạn thanh toán cho đơn này. Vui lòng liên hệ nhân viên hỗ trợ.');
                }
            }
            $amount = (int) round(($type === 'deposit' ? $deposit : $total) - $received);
            if ($amount <= 0) throw new DomainException('Đơn hàng không còn khoản cần thanh toán.');
            $q = $this->db->prepare("SELECT * FROM payments WHERE booking_id=? AND payment_type=? AND amount=? AND status='pending' AND due_at>NOW() ORDER BY id DESC LIMIT 1");
            $q->execute([$bookingId, $type, $amount]); $p = $q->fetch();
            if (!$p) {
                $ref = 'FH' . strtoupper(bin2hex(random_bytes(6)));
                $q = $this->db->prepare("INSERT INTO payments (booking_id,payment_type,amount,method,status,due_at) VALUES (?,?,?,'sepay','pending',LEAST(DATE_ADD(NOW(), INTERVAL 30 MINUTE), COALESCE(?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))))");
                $q->execute([$bookingId, $type, $amount, $b[$deadlineColumn] ?: null]); $pid = (int) $this->db->lastInsertId();
                $q = $this->db->prepare("INSERT INTO payment_transactions (payment_id,transfer_content,expected_amount,status) VALUES (?,?,?,'pending')");
                $q->execute([$pid, $ref, $amount]);
                $p = ['id'=>$pid,'payment_type'=>$type,'amount'=>$amount,'transfer_content'=>$ref,'status'=>'pending'];
                $q = $this->db->prepare('SELECT due_at FROM payments WHERE id=?'); $q->execute([$pid]);
                $p['due_at'] = $q->fetchColumn();
            } else {
                $q = $this->db->prepare('SELECT transfer_content FROM payment_transactions WHERE payment_id=? ORDER BY id DESC LIMIT 1');
                $q->execute([$p['id']]);
                $p['transfer_content'] = $q->fetchColumn();
                if (!$p['transfer_content']) throw new DomainException('Khoản thanh toán chưa có mã chuyển khoản. Vui lòng liên hệ hỗ trợ.');
            }
            $this->db->commit();
            return ['booking'=>$b,'payment'=>$p,'receivedAmount'=>$received];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    private function verifiedAmount(int $bookingId): float
    {
        $query = $this->db->prepare("SELECT COALESCE(SUM(pt.received_amount), 0)
            FROM payment_transactions pt JOIN payments p ON p.id=pt.payment_id
            WHERE p.booking_id=? AND pt.status='verified'");
        $query->execute([$bookingId]);
        return (float) $query->fetchColumn();
    }

    public function status(int $userId,int $bookingId): array
    {
        $q=$this->db->prepare('SELECT payment_status,remaining_amount,total_amount FROM bookings WHERE id=? AND user_id=?'); $q->execute([$bookingId,$userId]);
        $booking = $q->fetch() ?: throw new OutOfBoundsException();
        $booking['outstanding_amount'] = max(0, round((float) $booking['total_amount'] - $this->verifiedAmount($bookingId), 2));
        $booking['mock_transaction']=null;
        if (self::mockEnabled()) {
            $q=$this->db->prepare("SELECT p.id AS payment_id,p.amount,p.payment_type,p.due_at,pt.id AS transaction_id,
                    pt.transaction_code,pt.transaction_status
                FROM payments p JOIN payment_transactions pt ON pt.payment_id=p.id
                WHERE p.booking_id=? AND p.method='mock' ORDER BY pt.id DESC LIMIT 1");
            $q->execute([$bookingId]);
            $transaction=$q->fetch();
            if ($transaction) {
                $this->expireMockTransaction((int)$transaction['transaction_id']);
                $q->execute([$bookingId]);
                $booking['mock_transaction']=$q->fetch() ?: null;
            }
        }
        return $booking;
    }

    public function receive(array $event): void
    {
        $this->db->beginTransaction();
        try {
            $log=$this->db->prepare("INSERT IGNORE INTO sepay_webhook_events (sepay_transaction_id,payload,processing_status) VALUES (?,?, 'received')");
            $log->execute([(string)$event['id'],json_encode($event,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
            if ($log->rowCount()===0) { $this->db->commit(); return; }
            $q=$this->db->prepare('SELECT * FROM payment_transactions WHERE sepay_transaction_id=? FOR UPDATE'); $q->execute([(string)$event['id']]);
            if ($q->fetch()) { $this->db->commit(); return; }
            if (($event['transferType']??'')!=='in' || (string)($event['accountNumber']??'')!==(string)getenv('FLYHIGH_BANK_ACCOUNT')) { $this->setEventStatus($event['id'],'ignored_wrong_account_or_direction'); $this->db->commit(); return; }
            $content=strtoupper((string)($event['content']??''));
            $q=$this->db->prepare("SELECT pt.id,pt.payment_id,p.booking_id,p.amount,b.total_amount,b.payment_status FROM payment_transactions pt JOIN payments p ON p.id=pt.payment_id JOIN bookings b ON b.id=p.booking_id WHERE p.status='pending' AND p.due_at>NOW() AND LOCATE(UPPER(pt.transfer_content),?)>0 FOR UPDATE");
            $q->execute([$content]); $row=$q->fetch(); if (!$row) { $this->setEventStatus($event['id'],'unmatched_reference'); $this->db->commit(); return; }
            // A bank webhook is evidence for the staff queue, never proof of
            // payment. Staff must compare the actual transfer and verify it.
            $q=$this->db->prepare("UPDATE payment_transactions SET sepay_transaction_id=?,amount=?,transaction_reference=?,transaction_at=? WHERE id=? AND transaction_status='pending'");
            $q->execute([(string)$event['id'],(int)$event['transferAmount'],(string)$event['id'],$event['transactionDate']??null,$row['id']]);
            $expected = (int) $row['amount'];
            $actual = (int) $event['transferAmount'];
            $this->setEventStatus($event['id'], $actual === $expected ? 'awaiting_staff_verification' : ($actual < $expected ? 'underpaid_manual_review' : 'overpaid_manual_review'));
            $this->db->commit();
        } catch(Throwable $e) { if($this->db->inTransaction())$this->db->rollBack(); throw $e; }
    }

    private function setEventStatus(string|int $id,string $status): void
    {
        $q=$this->db->prepare('UPDATE sepay_webhook_events SET processing_status=? WHERE sepay_transaction_id=?'); $q->execute([$status,(string)$id]);
    }
}
