<?php
declare(strict_types=1);

final class Payment extends BaseModel
{
    public function checkout(int $userId, int $bookingId): array
    {
        $q = $this->db->prepare("SELECT b.*, t.name tour_name, d.departure_date FROM bookings b JOIN tour_departures d ON d.id=b.departure_id JOIN tours t ON t.id=d.tour_id WHERE b.id=? AND b.user_id=?");
        $q->execute([$bookingId, $userId]); $b = $q->fetch();
        if (!$b) throw new OutOfBoundsException();
        $type = $b['payment_status'] === 'unpaid' ? 'deposit' : 'balance';
        $q = $this->db->prepare("SELECT * FROM payments WHERE booking_id=? AND payment_type=? AND status='pending' AND due_at>NOW() ORDER BY id DESC LIMIT 1");
        $q->execute([$bookingId, $type]); $p = $q->fetch();
        if (!$p) {
            $amount = $type === 'deposit' ? (int)ceil((float)$b['total_amount'] * .25) : (int)round((float)$b['remaining_amount']);
            if ($amount <= 0) throw new DomainException('Đơn hàng không còn khoản cần thanh toán.');
            $ref = 'FH' . strtoupper(bin2hex(random_bytes(6)));
            $this->db->beginTransaction();
            try {
                $q = $this->db->prepare("INSERT INTO payments (booking_id,payment_type,amount,method,status,due_at) VALUES (?,?,?,'sepay','pending',DATE_ADD(NOW(), INTERVAL 30 MINUTE))");
                $q->execute([$bookingId,$type,$amount]); $pid=(int)$this->db->lastInsertId();
            $q=$this->db->prepare("INSERT INTO payment_transactions (payment_id,transfer_content,expected_amount,status) VALUES (?,?,?,'pending')");
                $q->execute([$pid,$ref,$amount]); $this->db->commit();
                $p=['id'=>$pid,'payment_type'=>$type,'amount'=>$amount,'transfer_content'=>$ref,'status'=>'pending','due_at'=>date('Y-m-d H:i:s',time()+1800)];
            } catch(Throwable $e) { $this->db->rollBack(); throw $e; }
        } else {
            $q=$this->db->prepare('SELECT * FROM payment_transactions WHERE payment_id=? ORDER BY id DESC LIMIT 1'); $q->execute([$p['id']]); $p=array_merge($p,$q->fetch() ?: []);
        }
        return ['booking'=>$b,'payment'=>$p];
    }

    public function status(int $userId,int $bookingId): array
    {
        $q=$this->db->prepare('SELECT payment_status,remaining_amount,total_amount FROM bookings WHERE id=? AND user_id=?'); $q->execute([$bookingId,$userId]);
        return $q->fetch() ?: throw new OutOfBoundsException();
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
            if ((int)$event['transferAmount'] !== (int)$row['amount']) { $this->setEventStatus($event['id'],(int)$event['transferAmount'] < (int)$row['amount']?'underpaid_manual_review':'overpaid_manual_review'); $this->db->commit(); return; }
            $q=$this->db->prepare("UPDATE payment_transactions SET sepay_transaction_id=?,received_amount=?,received_at=NOW(),transaction_at=?,status='verified' WHERE id=?");
            $q->execute([(string)$event['id'],(int)$event['transferAmount'],$event['transactionDate']??null,$row['id']]);
            $q=$this->db->prepare("UPDATE payments SET status='paid' WHERE id=?"); $q->execute([$row['payment_id']]);
            $typePaid= $row['payment_status']==='unpaid' ? 'partial' : 'paid';
            $q=$this->db->prepare('UPDATE bookings SET payment_status=?,remaining_amount=GREATEST(0,total_amount-(SELECT COALESCE(SUM(amount),0) FROM payments WHERE booking_id=? AND status=\'paid\')), status=IF(status=\'pending\',\'confirmed\',status) WHERE id=?');
            $q->execute([$typePaid,$row['booking_id'],$row['booking_id']]);
            $this->setEventStatus($event['id'],'matched');
            $this->db->commit();
        } catch(Throwable $e) { if($this->db->inTransaction())$this->db->rollBack(); throw $e; }
    }

    private function setEventStatus(string|int $id,string $status): void
    {
        $q=$this->db->prepare('UPDATE sepay_webhook_events SET processing_status=? WHERE sepay_transaction_id=?'); $q->execute([$status,(string)$id]);
    }
}
