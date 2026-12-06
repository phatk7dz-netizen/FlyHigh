<?php
declare(strict_types=1);

final class PaymentController
{
    public function index(?string $bookingId = null): void
    {
        AuthMiddleware::handle();
        if ($bookingId === null) {
            $q=Database::connection()->prepare("SELECT id FROM bookings WHERE user_id=? AND payment_status IN ('unpaid','partial') ORDER BY id DESC LIMIT 1");
            $q->execute([(int)$_SESSION['user']['id']]); $bookingId=(string)($q->fetchColumn() ?: '');
        }
        if (!ctype_digit((string)$bookingId)) { redirect('/bookings'); }
        try { $data=(new Payment(Database::connection()))->checkout((int)$_SESSION['user']['id'],(int)$bookingId); }
        catch (OutOfBoundsException) { (new ErrorController())->notFound(); return; }
        catch (DomainException $e) { flash('error',$e->getMessage()); redirect('/bookings/'.(int)$bookingId); }
        $data['bankBin']=getenv('FLYHIGH_BANK_BIN') ?: '';
        $data['bankAccount']=getenv('FLYHIGH_BANK_ACCOUNT') ?: '';
        $qrQuery=http_build_query(['acc'=>$data['bankAccount'],'bank'=>$data['bankBin'],'amount'=>(int)$data['payment']['amount'],'des'=>$data['payment']['transfer_content'],'template'=>'compact']);
        $data['qrUrl']='https://vietqr.app/img?'.$qrQuery;
        view('payments/index',$data);
    }

    public function status(string $bookingId): void
    {
        AuthMiddleware::handle(); header('Content-Type: application/json; charset=utf-8');
        try { echo json_encode((new Payment(Database::connection()))->status((int)$_SESSION['user']['id'],(int)$bookingId)); }
        catch (OutOfBoundsException) { http_response_code(404); echo json_encode(['error'=>'not_found']); }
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
