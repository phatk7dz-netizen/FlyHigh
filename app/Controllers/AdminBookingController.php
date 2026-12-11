<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/Booking.php';
require_once __DIR__ . '/../Models/BaseModel.php';
require_once __DIR__ . '/../Models/StaffOperations.php';
require_once __DIR__ . '/../Services/OtpMailer.php';

final class AdminBookingController
{
    public function index(): void
    {
        RoleMiddleware::handle('admin');
        $db=Database::connection(); $q=trim((string)($_GET['q']??'')); $status=trim((string)($_GET['status']??''));
        $where=[]; $params=[];
        if($q!==''){$where[]='(b.booking_code LIKE ? OR b.contact_name LIKE ? OR b.contact_email LIKE ?)';array_push($params,"%$q%","%$q%","%$q%");}
        if(in_array($status,['pending','pending_confirmation','confirmed','cancelled','canceled','rejected','completed','expired'],true)){$where[]='b.status=?';$params[]=$status;}
        $sql='SELECT b.id,b.booking_code,b.contact_name,b.contact_email,b.contact_phone,b.status,b.payment_status,b.total_amount,b.created_at FROM bookings b'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY b.id DESC LIMIT 200';
        $stmt=$db->prepare($sql);$stmt->execute($params);$bookings=$stmt->fetchAll();
        view('admin/bookings',['bookings'=>$bookings,'q'=>$q,'status'=>$status]);
    }

    public function show(string $rawId): void
    {
        RoleMiddleware::handle('admin');
        $id=filter_var($rawId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $model=new Booking(Database::connection());
        $booking=$id===false?null:$model->staffFind((int)$id);
        if(!$booking){(new ErrorController())->notFound();return;}
        view('admin/booking-detail',[
            'booking'=>$booking,
            'passengers'=>$model->staffPassengers((int)$id),
            'vehicles'=>$model->staffVehicles((int)$id),
            'payments'=>$model->staffPayments((int)$id),
            'history'=>$model->staffStatusHistory((int)$id),
            'cancellation'=>(new StaffOperations(Database::connection()))->pendingCancellationForBooking((int)$id),
        ]);
    }

    public function confirm(string $rawId): void
    {
        RoleMiddleware::handle('admin'); verify_csrf();
        $id=filter_var($rawId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if($id===false){(new ErrorController())->notFound();return;}
        try{
            $result=(new Booking(Database::connection()))->staffConfirm((int)$id,(int)$_SESSION['user']['id']);
            if ($result === 'confirmed') {
                $notification = (new Booking(Database::connection()))->notificationDetails((int) $id);
                if (!$notification || !(new OtpMailer())->sendBookingConfirmation($notification)) {
                    flash('error', 'Đơn đã được xác nhận nhưng email không gửi được. Hãy kiểm tra cấu hình SMTP.');
                }
            }
            $message=match($result){'confirmed'=>'Đã xác nhận đơn đặt tour.','missing'=>'Không tìm thấy đơn.','deposit_required'=>'Chỉ xác nhận đơn sau khi đã đối soát nhận tiền đặt cọc.','office_cash_required'=>'Nhân viên cần ghi nhận đã thu tiền mặt trong khu vực nhân viên.',default=>'Đơn không còn ở trạng thái chờ xác nhận.'};
            flash($result==='confirmed'?'success':'error',$message);
        }catch(Throwable $error){error_log('Admin booking confirmation failed: '.$error->getMessage());flash('error','Không thể xác nhận đơn. Vui lòng kiểm tra kết nối và tải lại.');}
        redirect('/admin/bookings/'.(int)$id);
    }

    public function reject(string $rawId): void
    {
        RoleMiddleware::handle('admin'); verify_csrf();
        $id=filter_var($rawId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if($id===false){(new ErrorController())->notFound();return;}
        try{
            $result=(new Booking(Database::connection()))->staffReject((int)$id,(int)$_SESSION['user']['id'],(string)($_POST['reason']??''));
            flash($result==='rejected'?'success':'error',$result==='rejected'?'Đã từ chối đơn và giải phóng chỗ.':($result==='missing'?'Không tìm thấy đơn.':'Đơn không còn ở trạng thái chờ xử lý.'));
        }catch(DomainException $error){flash('error',$error->getMessage());}
        catch(Throwable $error){error_log('Admin booking rejection failed: '.$error->getMessage());flash('error','Không thể từ chối đơn do lỗi cơ sở dữ liệu.');}
        catch(Throwable $error){error_log('Admin booking rejection failed: '.$error->getMessage());flash('error','Không thể từ chối đơn do lỗi cơ sở dữ liệu.');}
        redirect('/admin/bookings/'.(int)$id);
    }
}
