<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/Payment.php';

final class PaymentController
{
    public function index(?string $bookingId = null): void
    {
        AuthMiddleware::handle();
        if (Payment::mockEnabled()) {
            if ($bookingId === null) {
                $q=Database::connection()->prepare("SELECT b.id FROM bookings b WHERE b.user_id=? AND b.status IN ('pending','pending_confirmation','confirmed')
                    AND b.payment_status IN ('unpaid','pending','partial','partially_paid')
                    AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.booking_id=b.id AND p.method='cash'
                        AND p.payment_type IN ('full','balance')) ORDER BY b.id DESC LIMIT 1");
                $q->execute([(int)$_SESSION['user']['id']]); $bookingId=(string)($q->fetchColumn() ?: '');
            }
            if (!ctype_digit((string)$bookingId)) { redirect('/bookings'); }
            try {
                $data=(new Payment(Database::connection()))->mockCheckout((int)$_SESSION['user']['id'],(int)$bookingId,input_text($_GET,'type') ?: 'auto');
            } catch (OutOfBoundsException) { (new ErrorController())->notFound(); return; }
            catch (DomainException $e) { flash('error',$e->getMessage()); redirect('/bookings/'.(int)$bookingId); }
            $data['mockMode']=true;
            $data['mockUrl']=$this->absoluteUrl('/payments/mock/'.(int)$data['payment']['id'].'/'.rawurlencode((string)$data['payment']['transaction_code']));
            view('payments/index',$data);
            return;
        }
        $bankBin = trim((string) (getenv('FLYHIGH_BANK_BIN') ?: ''));
        $bankAccount = trim((string) (getenv('FLYHIGH_BANK_ACCOUNT') ?: ''));
        if (!preg_match('/^\d{6,12}$/D', $bankBin) || !preg_match('/^\d{6,20}$/D', $bankAccount)) {
            flash('error', 'Thanh toán trực tuyến chưa được cấu hình. Vui lòng liên hệ FlyHigh để được hỗ trợ.');
            redirect('/bookings');
        }
        if ($bookingId === null) {
            $q=Database::connection()->prepare("SELECT b.id FROM bookings b WHERE b.user_id=? AND b.status IN ('pending','pending_confirmation','confirmed')
                AND b.payment_status IN ('unpaid','pending','partial','partially_paid')
                AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.booking_id=b.id AND p.method='cash'
                    AND p.payment_type IN ('full','balance')) ORDER BY b.id DESC LIMIT 1");
            $q->execute([(int)$_SESSION['user']['id']]); $bookingId=(string)($q->fetchColumn() ?: '');
        }
        if (!ctype_digit((string)$bookingId)) { redirect('/bookings'); }
        try { $data=(new Payment(Database::connection()))->checkout((int)$_SESSION['user']['id'],(int)$bookingId); }
        catch (OutOfBoundsException) { (new ErrorController())->notFound(); return; }
        catch (DomainException $e) { flash('error',$e->getMessage()); redirect('/bookings/'.(int)$bookingId); }
        $data['bankBin']=$bankBin;
        $data['bankAccount']=$bankAccount;
        $qrQuery=http_build_query(['acc'=>$data['bankAccount'],'bank'=>$data['bankBin'],'amount'=>(int)$data['payment']['amount'],'des'=>$data['payment']['transfer_content'],'template'=>'compact']);
        $data['qrUrl']='https://vietqr.app/img?'.$qrQuery;
        view('payments/index',$data);
    }

    public function status(string $bookingId): void
    {
        AuthMiddleware::handle(); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store, private');
        try {
            $state=(new Payment(Database::connection()))->status((int)$_SESSION['user']['id'],(int)$bookingId);
            $state['success_url']=base_url('/bookings/'.(int)$bookingId);
            echo json_encode($state,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        }
        catch (OutOfBoundsException) { http_response_code(404); echo json_encode(['error'=>'not_found']); }
    }

    public function mock(string $paymentId, string $reference): void
    {
        if (!Payment::mockEnabled() || !ctype_digit($paymentId)) { http_response_code(404); (new ErrorController())->notFound(); return; }
        try { $payment=(new Payment(Database::connection()))->mockTransaction((int)$paymentId,$reference); }
        catch (OutOfBoundsException) { http_response_code(404); (new ErrorController())->notFound(); return; }
        view('payments/mock', ['payment'=>$payment,'reference'=>$reference]);
    }

    public function mockResult(string $paymentId, string $reference): void
    {
        if (!Payment::mockEnabled() || !ctype_digit($paymentId)) { http_response_code(404); (new ErrorController())->notFound(); return; }
        verify_csrf();
        try {
            $result=(new Payment(Database::connection()))->applyMockResult((int)$paymentId,$reference,input_text($_POST,'result'));
        } catch (OutOfBoundsException) { http_response_code(404); (new ErrorController())->notFound(); return; }
        catch (DomainException $error) { http_response_code(409); flash('error',$error->getMessage()); redirect('/payments/mock/'.(int)$paymentId.'/'.rawurlencode($reference)); }
        if ($result['status'] === 'awaiting_review') {
            flash('success', 'Đã gửi chứng từ thanh toán giả lập. Đơn tour sẽ được xác nhận sau khi nhân viên kiểm tra và chấp nhận.');
            redirect('/bookings/' . (int) $result['bookingId']);
        }
        if ($result['status']==='success') {
            if (($result['paymentType'] ?? '') === 'deposit' && (float) ($result['remainingAmount'] ?? 0) > 0) {
                redirect('/payments/' . (int) $result['bookingId'] . '?type=balance');
            }
            redirect('/bookings/'.(int)$result['bookingId']);
        }
        flash($result['status']==='failed'?'error':'success', $result['status']==='failed'?'Giao dịch thử nghiệm thất bại. Bạn có thể quay lại đơn hàng để tạo giao dịch mới.':'Giao dịch thử nghiệm đã hết hạn. Bạn có thể quay lại đơn hàng để tạo giao dịch mới.');
        redirect('/payments/mock/'.(int)$paymentId.'/'.rawurlencode($reference));
    }

    private function absoluteUrl(string $path): string
    {
        $appUrl=trim((string)(getenv('APP_URL') ?: ''));
        if ($appUrl !== '') return rtrim($appUrl,'/').base_url($path);
        $host=(string)($_SERVER['HTTP_HOST'] ?? 'localhost');
        if (!preg_match('/^[a-z0-9.-]+(?::[0-9]{1,5})?$/iD',$host)) $host='localhost';
        $scheme=(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off') || (int)($_SERVER['SERVER_PORT']??80)===443 ? 'https' : 'http';
        return $scheme.'://'.$host.base_url($path);
    }

    public function webhook(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $secret=(string)(getenv('SEPAY_WEBHOOK_SECRET') ?: ''); $raw=file_get_contents('php://input') ?: '';
        $sig=$_SERVER['HTTP_X_SEPAY_SIGNATURE'] ?? ''; $ts=(int)($_SERVER['HTTP_X_SEPAY_TIMESTAMP'] ?? 0);
        if ($secret==='' || abs(time()-$ts)>300 || !hash_equals('sha256='.hash_hmac('sha256',$ts.'.'.$raw,$secret),$sig)) { http_response_code(401); echo json_encode(['success'=>false]); return; }
        $event=json_decode($raw,true);
        if (!is_array($event) || !isset($event['id'],$event['transferAmount'],$event['accountNumber'],$event['content'],$event['transferType'])) { http_response_code(400); echo json_encode(['success'=>false]); return; }
        try { (new Payment(Database::connection()))->receive($event); echo json_encode(['success'=>true]); }
        catch (Throwable $e) { error_log('SePay webhook error: '.$e->getMessage()); http_response_code(500); echo json_encode(['success'=>false]); }
    }
}
