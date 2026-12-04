<?php
declare(strict_types=1);

final class BookingController
{
    public function index(): void
    {
        RoleMiddleware::handle('admin');
        $db=Database::connection();
        $q=trim((string)($_GET['q']??''));
        $status=trim((string)($_GET['status']??''));
        $where=[];$params=[];
        if($q!==''){$where[]='(b.booking_code LIKE ? OR b.contact_name LIKE ? OR b.contact_email LIKE ?)';array_push($params,"%$q%","%$q%","%$q%");}
        $allowed=['pending','confirmed','cancelled','completed'];
        if(in_array($status,$allowed,true)){$where[]='b.status=?';$params[]=$status;}
        $sql='SELECT b.id,b.booking_code,b.contact_name,b.contact_email,b.contact_phone,b.status,b.payment_status,b.total_amount,b.created_at FROM bookings b'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY b.id DESC LIMIT 200';
        $stmt=$db->prepare($sql);$stmt->execute($params);$bookings=$stmt->fetchAll();
        view('admin/bookings',['bookings'=>$bookings,'q'=>$q,'status'=>$status]);
    }
}
