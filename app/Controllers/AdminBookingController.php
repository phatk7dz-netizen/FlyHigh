<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/Booking.php';
require_once __DIR__ . '/../Models/StaffOperations.php';
require_once __DIR__ . '/../Services/OtpMailer.php';

function admin_booking_controller_index(): void
{
    role_middleware_handle('admin');
    $db=db_connection(); $q=search_text(); $status=input_text($_GET, 'status');
    $where=[]; $params=[];
    if($q!==''){$where[]='(b.booking_code LIKE ? OR b.contact_name LIKE ? OR b.contact_email LIKE ?)';array_push($params,"%$q%","%$q%","%$q%");}
    if(in_array($status,['pending','pending_confirmation','confirmed','cancelled','canceled','rejected','completed','expired'],true)){$where[]='b.status=?';$params[]=$status;}
    $sql='SELECT b.id,b.booking_code,b.contact_name,b.contact_email,b.contact_phone,b.status,b.payment_status,b.total_amount,b.created_at FROM bookings b'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY b.id DESC LIMIT 200';
    $stmt=$db->prepare($sql);$stmt->execute($params);$bookings=$stmt->fetchAll();
    view('admin/bookings',['bookings'=>$bookings,'q'=>$q,'status'=>$status]);
}

function admin_booking_controller_show(string $rawId): void
{
    role_middleware_handle('admin');
    $id=filter_var($rawId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $db = db_connection();
    $booking=$id===false?null:booking_staff_find($db, (int)$id);
    if(!$booking){error_controller_not_found();return;}
    view('admin/booking-detail',[
        'booking'=>$booking,
        'passengers'=>booking_staff_passengers($db, (int)$id),
        'vehicles'=>booking_staff_vehicles($db, (int)$id),
        'payments'=>booking_staff_payments($db, (int)$id),
        'history'=>booking_staff_status_history($db, (int)$id),
        'cancellation'=>staff_operations_pending_cancellation_for_booking(db_connection(), (int)$id),
    ]);
}

function admin_booking_controller_confirm(string $rawId): void
{
    role_middleware_handle('admin'); verify_csrf();
    $id=filter_var($rawId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if($id===false){error_controller_not_found();return;}
    try{
        $result=booking_staff_confirm(db_connection(), (int)$id,(int)$_SESSION['user']['id']);
        if ($result === 'confirmed') {
            $notification = booking_notification_details(db_connection(), (int) $id);
            if (!$notification || !otp_mailer_send_booking_confirmation($notification)) {
                flash('error', 'Đơn đã được xác nhận nhưng email không gửi được. Hãy kiểm tra cấu hình SMTP.');
            }
        }
        $messages = [
            'confirmed' => 'Đã xác nhận đơn đặt tour.',
            'missing' => 'Không tìm thấy đơn.',
            'deposit_required' => 'Chỉ xác nhận đơn sau khi đã đối soát nhận tiền đặt cọc.',
            'office_cash_required' => 'Nhân viên cần ghi nhận đã thu tiền mặt trong khu vực nhân viên.',
        ];
        $message = $messages[$result] ?? 'Đơn không còn ở trạng thái chờ xác nhận.';
        flash($result==='confirmed'?'success':'error',$message);
    }catch(Throwable $error){error_log('Admin booking confirmation failed: '.$error->getMessage());flash('error','Không thể xác nhận đơn. Vui lòng kiểm tra kết nối và tải lại.');}
    redirect('/admin/bookings/'.(int)$id);
}

function admin_booking_controller_reject(string $rawId): void
{
    role_middleware_handle('admin'); verify_csrf();
    $id=filter_var($rawId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if($id===false){error_controller_not_found();return;}
    try{
        $result=booking_staff_reject(db_connection(), (int)$id,(int)$_SESSION['user']['id'],input_text($_POST, 'reason'));
        flash($result==='rejected'?'success':'error',$result==='rejected'?'Đã từ chối đơn và giải phóng chỗ.':($result==='missing'?'Không tìm thấy đơn.':'Đơn không còn ở trạng thái chờ xử lý.'));
    }catch(DomainException $error){
        if ($error instanceof FormInputException) form_error($error->field, $error->getMessage());
        else flash('error', $error->getMessage());
    }
    catch(Throwable $error){error_log('Admin booking rejection failed: '.$error->getMessage());flash('error','Không thể từ chối đơn do lỗi cơ sở dữ liệu.');}
    redirect('/admin/bookings/'.(int)$id);
}
