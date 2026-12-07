<?php
final class AdminController
{
    public function index(): void
    {
        RoleMiddleware::handle('admin','staff');
        $db = Database::connection();
        $metrics = [
            'tours' => (int)$db->query("SELECT COUNT(*) FROM tours WHERE status='active'")->fetchColumn(),
            'bookings' => (int)$db->query("SELECT COUNT(*) FROM bookings WHERE created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')")->fetchColumn(),
            'pending' => (int)$db->query("SELECT COUNT(*) FROM bookings WHERE status='pending'")->fetchColumn(),
            'overdue' => (int)$db->query("SELECT COUNT(*) FROM bookings WHERE payment_status='partial' AND balance_deadline<NOW() AND status IN ('pending','confirmed')")->fetchColumn(),
            'customers' => (int)$db->query("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE r.name='customer'")->fetchColumn(),
            'revenue' => (float)$db->query("SELECT COALESCE((SELECT SUM(COALESCE(pt.received_amount,p.amount)) FROM payments p JOIN payment_transactions pt ON pt.payment_id=p.id WHERE p.status IN ('confirmed','paid','success') AND pt.received_at>=DATE_FORMAT(CURDATE(),'%Y-%m-01')),0)-COALESCE((SELECT SUM(r.actual_amount) FROM refunds r WHERE r.status='refunded' AND r.refunded_at>=DATE_FORMAT(CURDATE(),'%Y-%m-01')),0)")->fetchColumn(),
            'payments' => (int)$db->query("SELECT COUNT(*) FROM payments WHERE status='pending'")->fetchColumn(),
            'cancellations' => (int)$db->query("SELECT COUNT(*) FROM cancellation_requests WHERE status='pending'")->fetchColumn(),
            'support' => (int)$db->query("SELECT COUNT(*) FROM support_requests WHERE status IN ('pending','new')")->fetchColumn(),
        ];
        $pageTitle = 'Quản trị hệ thống';
        require __DIR__ . '/../Views/admin/dashboard.php';
    }

    public function bookings(): void
    {
        RoleMiddleware::handle('admin', 'staff');
        $db = Database::connection();
        $this->expireUnpaidBookings($db);
        $search = trim((string)($_GET['q'] ?? ''));
        $status = trim((string)($_GET['status'] ?? ''));
        $query = $db->prepare("SELECT b.id,b.booking_code,b.status,b.payment_status,b.total_amount,b.created_at,b.deposit_deadline,b.balance_deadline,
            (b.payment_status='unpaid' AND b.deposit_deadline<NOW()) AS deposit_overdue,
            (b.payment_status='partial' AND b.balance_deadline<NOW()) AS balance_overdue,
            u.full_name,u.email,u.phone,t.name AS tour_name,d.departure_date FROM bookings b JOIN users u ON u.id=b.user_id
            JOIN tour_departures d ON d.id=b.departure_id JOIN tours t ON t.id=d.tour_id
            WHERE (:q='' OR b.booking_code LIKE :code_pattern OR u.full_name LIKE :name_pattern) AND (:status_empty='' OR b.status=:status_value)
            ORDER BY b.created_at DESC LIMIT 200");
        $query->execute(['q'=>$search,'code_pattern'=>'%'.$search.'%','name_pattern'=>'%'.$search.'%','status_empty'=>$status,'status_value'=>$status]);
        $bookings = $query->fetchAll();
        require __DIR__ . '/../Views/admin/bookings.php';
    }

    private function expireUnpaidBookings(PDO $db): void
    {
        $db->beginTransaction();
        try {
            $q=$db->query("SELECT b.id,b.departure_id,b.adult_count+b.child_count AS seats FROM bookings b WHERE b.status='pending' AND b.payment_status='unpaid' AND b.deposit_deadline<NOW() AND NOT EXISTS(SELECT 1 FROM payments p WHERE p.booking_id=b.id AND p.payment_type='deposit') FOR UPDATE");
            $rows=$q->fetchAll();
            $update=$db->prepare("UPDATE bookings SET status='expired',expired_at=NOW() WHERE id=? AND status='pending'");
            $release=$db->prepare('UPDATE tour_departures SET booked_seats=GREATEST(0,booked_seats-?) WHERE id=?');
            $history=$db->prepare("INSERT INTO booking_status_histories (booking_id,old_status,new_status,note) VALUES (?, 'pending','expired','Đặt cọc quá hạn, đã giải phóng chỗ')");
            foreach($rows as $row){$update->execute([$row['id']]);if($update->rowCount()){$release->execute([(int)$row['seats'],(int)$row['departure_id']]);$history->execute([$row['id']]);}}
            $db->commit();
        } catch(Throwable $e){$db->rollBack();throw $e;}
    }

    public function bookingDetail(string $id): void
    {
        RoleMiddleware::handle('admin','staff');
        $db=Database::connection();$q=$db->prepare('SELECT b.*,u.full_name AS account_name,u.email AS account_email,t.name AS tour_name,d.departure_date,d.return_date,d.capacity,d.booked_seats FROM bookings b JOIN users u ON u.id=b.user_id JOIN tour_departures d ON d.id=b.departure_id JOIN tours t ON t.id=d.tour_id WHERE b.id=?');
        $q->execute([(int)$id]);$booking=$q->fetch();if(!$booking){(new ErrorController())->notFound();return;}
        foreach(['passengers'=>"SELECT full_name,birth_date,gender FROM booking_passengers WHERE booking_id=? ORDER BY id",'vehicles'=>"SELECT bv.*,vt.name AS vehicle_type_name FROM booking_vehicles bv JOIN vehicle_types vt ON vt.id=bv.vehicle_type_id WHERE bv.booking_id=?",'payments'=>"SELECT p.*,pt.transfer_content,pt.note,pt.received_amount,pt.received_at,pt.verify_note,pt.transaction_at FROM payments p LEFT JOIN payment_transactions pt ON pt.payment_id=p.id WHERE p.booking_id=? ORDER BY p.id",'history'=>"SELECT h.*,u.full_name AS changed_by FROM booking_status_histories h LEFT JOIN users u ON u.id=h.changed_by WHERE h.booking_id=? ORDER BY h.id"] as $key=>$sql){$q=$db->prepare($sql);$q->execute([(int)$id]);$booking[$key]=$q->fetchAll();}
        view('admin/booking-detail',['booking'=>$booking]);
    }

    public function bookingAction(): void
    {
        RoleMiddleware::handle('admin', 'staff'); verify_csrf();
        $id=(int)input_text($_POST,'id'); $action=input_text($_POST,'action'); $note=input_text($_POST,'note'); $db=Database::connection();
        $db->beginTransaction();
        try {
            $q=$db->prepare('SELECT b.id,b.status,b.payment_status,b.departure_id,COALESCE(d.return_date,d.departure_date) AS tour_end_date,b.adult_count+b.child_count AS seats FROM bookings b JOIN tour_departures d ON d.id=b.departure_id WHERE b.id=? FOR UPDATE');
            $q->execute([$id]); $b=$q->fetch(); if (!$b) throw new DomainException('KhÃ´ng tÃ¬m tháº¥y Ä‘Æ¡n.');
            $next=match($action) {
                'confirm'=>in_array($b['payment_status'],['partial','paid'],true)&&$b['status']==='pending'?'confirmed':null,
                'reject'=>$b['status']==='pending'?'rejected':null,
                'complete'=>$b['status']==='confirmed'&&$b['tour_end_date']<date('Y-m-d')?'completed':null,
                default=>null,
            };
            if (!$next) throw new DomainException('KhÃ´ng thá»ƒ thá»±c hiá»‡n thao tÃ¡c nÃ y vá»›i tráº¡ng thÃ¡i hiá»‡n táº¡i.');
            if($action==='reject'&&trim($note)==='')throw new DomainException('Please provide a reason for rejecting the booking.');
            $db->prepare('UPDATE bookings SET status=? WHERE id=?')->execute([$next,$id]);
            $db->prepare('INSERT INTO booking_status_histories (booking_id,old_status,new_status,changed_by,note) VALUES (?,?,?,?,?)')->execute([$id,$b['status'],$next,(int)$_SESSION['user']['id'],$note]);
            if ($next==='rejected') $db->prepare('UPDATE tour_departures SET booked_seats=GREATEST(0,booked_seats-?) WHERE id=?')->execute([(int)$b['seats'],(int)$b['departure_id']]);
            $db->commit(); flash('success','ÄÃ£ cáº­p nháº­t Ä‘Æ¡n.');
        } catch(Throwable $e) { $db->rollBack(); flash('error',$e instanceof DomainException?$e->getMessage():'KhÃ´ng thá»ƒ cáº­p nháº­t Ä‘Æ¡n.'); }
        redirect('/admin/bookings');
    }

    public function support(): void
    {
        RoleMiddleware::handle('admin','staff');
        $support=Database::connection()->query("SELECT s.*,u.full_name AS account_name FROM support_requests s LEFT JOIN users u ON u.id=s.user_id ORDER BY FIELD(s.status,'pending','new','processing','resolved'),s.created_at DESC LIMIT 200")->fetchAll();
        require __DIR__ . '/../Views/admin/support.php';
    }

    public function updateSupport(): void
    {
        RoleMiddleware::handle('admin','staff'); verify_csrf(); $id=(int)input_text($_POST,'id'); $status=input_text($_POST,'status');
        if(!in_array($status,['processing','resolved'],true)){flash('error','Tráº¡ng thÃ¡i khÃ´ng há»£p lá»‡.');redirect('/admin/support');}
        $q=Database::connection()->prepare("UPDATE support_requests SET status=?,handled_by=? WHERE id=? AND status IN ('pending','new','processing')");
        $q->execute([$status,(int)$_SESSION['user']['id'],$id]); flash('success','ÄÃ£ cáº­p nháº­t yÃªu cáº§u há»— trá»£.'); redirect('/admin/support');
    }

    public function catalog(): void
    {
        RoleMiddleware::handle('admin');
        $db=Database::connection();
        $type=input_text($_GET,'type') ?: 'tours';
        $types=['categories'=>'Danh mục','destinations'=>'Điểm đến','tours'=>'Tour','departures'=>'Lịch khởi hành'];
        if(!isset($types[$type])) $type='tours';
        $categories=$db->query('SELECT id,name FROM categories ORDER BY name')->fetchAll();
        $destinations=$db->query('SELECT id,name FROM destinations ORDER BY name')->fetchAll();
        $tours=$db->query('SELECT id,name FROM tours ORDER BY name')->fetchAll();
        $fields=match($type) {
            'categories'=>[['name','Tên danh mục','text']],
            'destinations'=>[['name','Tên điểm đến','text'],['image','Ảnh đại diện (URL/đường dẫn)','text'],['description','Mô tả','textarea']],
            'tours'=>[['category_id','Danh mục','category'],['destination_id','Điểm đến','destination'],['name','Tên tour','text'],['duration_days','Số ngày','number'],['description','Mô tả','textarea'],['included_services','Dịch vụ bao gồm','textarea'],['excluded_services','Dịch vụ không bao gồm','textarea'],['notes','Lưu ý','textarea'],['itinerary','Lịch trình (mỗi dòng: Tiêu đề | Hoạt động)','textarea'],['image_urls','Ảnh tour (mỗi dòng một URL/đường dẫn)','textarea'],['status','Trạng thái','status']],
            default=>[['tour_id','Tour','tour'],['departure_date','Ngày đi','date'],['return_date','Ngày về','date'],['capacity','Sức chứa','number'],['adult_price','Giá người lớn','number'],['child_price','Giá trẻ em','number'],['status','Trạng thái','status']],
        };
        $editId=max(0,(int)($_GET['id']??0));
        $table=match($type){'categories'=>'categories','destinations'=>'destinations','tours'=>'tours',default=>'tour_departures'};
        $editRow=null;
        if($editId){$q=$db->prepare('SELECT * FROM '.$table.' WHERE id=?');$q->execute([$editId]);$editRow=$q->fetch()?:null; if($editRow&&$type==='tours'){$q=$db->prepare('SELECT title,description FROM tour_itineraries WHERE tour_id=? ORDER BY day_number');$q->execute([$editId]);$editRow['itinerary']=implode("\n",array_map(static fn($r)=>$r['title'].' | '.$r['description'],$q->fetchAll()));$q=$db->prepare('SELECT image_url FROM tour_images WHERE tour_id=? ORDER BY is_primary DESC,id');$q->execute([$editId]);$editRow['image_urls']=implode("\n",$q->fetchAll(PDO::FETCH_COLUMN));}}
        $rows=match($type) {
            'categories'=>$db->query('SELECT c.id,c.name,(SELECT COUNT(*) FROM tours t WHERE t.category_id=c.id) AS total FROM categories c ORDER BY c.id DESC')->fetchAll(),
            'destinations'=>$db->query('SELECT d.id,d.name,d.image,d.description,(SELECT COUNT(*) FROM tours t WHERE t.destination_id=d.id) AS total FROM destinations d ORDER BY d.id DESC')->fetchAll(),
            'tours'=>$db->query('SELECT t.id,t.name,t.duration_days,t.status,c.name AS category_name,d.name AS destination_name,(SELECT COUNT(*) FROM tour_departures td WHERE td.tour_id=t.id) AS total FROM tours t JOIN categories c ON c.id=t.category_id JOIN destinations d ON d.id=t.destination_id ORDER BY t.id DESC')->fetchAll(),
            default=>$db->query('SELECT d.id,t.name AS tour_name,d.departure_date,d.return_date,d.capacity,d.booked_seats,d.adult_price,d.child_price,d.status FROM tour_departures d JOIN tours t ON t.id=d.tour_id ORDER BY d.departure_date DESC LIMIT 300')->fetchAll(),
        };
        require __DIR__ . '/../Views/admin/catalog.php';
    }

    public function catalogSave(): void
    {
        RoleMiddleware::handle('admin'); verify_csrf();
        $db=Database::connection(); $type=input_text($_POST,'type'); $id=(int)input_text($_POST,'id');
        try {
            if($type==='categories') { $name=input_text($_POST,'name'); if($name==='') throw new DomainException('Tên danh mục là bắt buộc.'); $this->saveRow($db,'categories',['name'=>$name],$id); }
            elseif($type==='destinations') { $name=input_text($_POST,'name'); $image=input_text($_POST,'image'); $description=input_text($_POST,'description',false); if($name==='') throw new DomainException('Tên điểm đến là bắt buộc.'); $this->saveRow($db,'destinations',['name'=>$name,'image'=>$image?:null,'description'=>$description?:null],$id); }
            elseif($type==='tours') {
                $data=['category_id'=>(int)input_text($_POST,'category_id'),'destination_id'=>(int)input_text($_POST,'destination_id'),'name'=>input_text($_POST,'name'),'duration_days'=>(int)input_text($_POST,'duration_days'),'description'=>input_text($_POST,'description',false),'included_services'=>input_text($_POST,'included_services',false),'excluded_services'=>input_text($_POST,'excluded_services',false),'notes'=>input_text($_POST,'notes',false),'status'=>input_text($_POST,'status')];
                $imageLines=array_slice(array_values(array_filter(array_map('trim',preg_split('/\R/u',input_text($_POST,'image_urls',false))?:[]))),0,30);
                if(!$data['category_id']||!$data['destination_id']||$data['name']===''||$data['duration_days']<1||!in_array($data['status'],['active','hidden'],true)||!$imageLines||array_filter($imageLines,static fn($url)=>!preg_match('~^(https?://|/)~i',$url))) throw new DomainException('Tour cần có ảnh đại diện hợp lệ và đủ thông tin bắt buộc.');
                $tourId=$this->saveRow($db,'tours',$data,$id);
                $db->beginTransaction();
                try {
                    $db->prepare('DELETE FROM tour_itineraries WHERE tour_id=?')->execute([$tourId]);
                    $lineNo=0;$insert=$db->prepare('INSERT INTO tour_itineraries (tour_id,day_number,title,description) VALUES (?,?,?,?)');
                    foreach(preg_split('/\R/u',input_text($_POST,'itinerary',false))?:[] as $line){$line=trim($line);if($line==='')continue;$parts=array_map('trim',explode('|',$line,2));$lineNo++;$insert->execute([$tourId,$lineNo,mb_substr($parts[0],0,200),$parts[1]??'']);}
                    $db->prepare('DELETE FROM tour_images WHERE tour_id=?')->execute([$tourId]);
                    $urls=array_slice(array_values(array_filter(array_map('trim',preg_split('/\R/u',input_text($_POST,'image_urls',false))?:[]))),0,30);
                    $imageInsert=$db->prepare('INSERT INTO tour_images (tour_id,image_url,is_primary) VALUES (?,?,?)');foreach($urls as $i=>$url){$imageInsert->execute([$tourId,mb_substr($url,0,255),$i===0?1:0]);}
                    $db->commit();
                } catch(Throwable $e) {$db->rollBack();throw $e;}
            } elseif($type==='departures') {
                $data=['tour_id'=>(int)input_text($_POST,'tour_id'),'departure_date'=>input_text($_POST,'departure_date'),'return_date'=>input_text($_POST,'return_date')?:null,'capacity'=>(int)input_text($_POST,'capacity'),'adult_price'=>(float)input_text($_POST,'adult_price'),'child_price'=>(float)input_text($_POST,'child_price'),'status'=>input_text($_POST,'status')];
                if(!$data['tour_id']||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$data['departure_date'])||($data['return_date']&&(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$data['return_date'])||$data['return_date']<$data['departure_date']))||$data['capacity']<1||$data['adult_price']<0||$data['child_price']<0||!in_array($data['status'],['open','closed'],true)) throw new DomainException('Kiểm tra ngày, sức chứa và giá lịch khởi hành.');
                if($id){$q=$db->prepare('SELECT booked_seats FROM tour_departures WHERE id=?');$q->execute([$id]);$booked=(int)$q->fetchColumn();if($data['capacity']<$booked)throw new DomainException('Sức chứa không được thấp hơn số chỗ đã giữ.');}
                $this->saveRow($db,'tour_departures',$data,$id);
            } else throw new DomainException('Loại dữ liệu không hợp lệ.');
            flash('success','Đã lưu thay đổi.');
        } catch(Throwable $e) { flash('error',$e instanceof DomainException?$e->getMessage():'Không thể lưu. Kiểm tra dữ liệu có đang được tour/đơn sử dụng không.'); }
        redirect('/admin/catalog?type='.rawurlencode($type));
    }

    private function saveRow(PDO $db,string $table,array $data,int $id): int
    {
        $columns=array_keys($data);
        if($id>0) { $sql='UPDATE '.$table.' SET '.implode(',',array_map(static fn($c)=>$c.'=?',$columns)).' WHERE id=?'; $db->prepare($sql)->execute([...array_values($data),$id]); return $id; }
        $sql='INSERT INTO '.$table.' ('.implode(',',$columns).') VALUES ('.implode(',',array_fill(0,count($columns),'?')).')'; $db->prepare($sql)->execute(array_values($data)); return (int)$db->lastInsertId();
    }

    public function catalogDelete(): void
    {
        RoleMiddleware::handle('admin'); verify_csrf(); $type=input_text($_POST,'type'); $id=(int)input_text($_POST,'id'); $db=Database::connection();
        try {
            if($type==='categories') { $q=$db->prepare('DELETE FROM categories WHERE id=? AND NOT EXISTS(SELECT 1 FROM tours WHERE category_id=?)'); $q->execute([$id,$id]); }
            elseif($type==='destinations') { $q=$db->prepare('DELETE FROM destinations WHERE id=? AND NOT EXISTS(SELECT 1 FROM tours WHERE destination_id=?)'); $q->execute([$id,$id]); }
            else throw new DomainException('Chỉ có thể xóa danh mục hoặc điểm đến chưa có tour.');
            flash($q->rowCount()?'success':'error',$q->rowCount()?'Đã xóa dữ liệu.':'Không thể xóa mục đang được sử dụng.');
        } catch(Throwable $e) { flash('error','Không thể xóa mục đang được tour hoặc đơn đặt sử dụng.'); }
        redirect('/admin/catalog?type='.rawurlencode($type));
    }

    public function completeDeparture(): void
    {
        RoleMiddleware::handle('admin','staff'); verify_csrf(); $id=(int)input_text($_POST,'id'); $db=Database::connection();
        $db->beginTransaction();
        try {
            $q=$db->prepare('SELECT id,return_date,status FROM tour_departures WHERE id=? FOR UPDATE'); $q->execute([$id]); $d=$q->fetch();
            if(!$d || !$d['return_date'] || $d['return_date']>=date('Y-m-d')) throw new DomainException('Chỉ đánh dấu hoàn thành sau ngày kết thúc tour.');
            $db->prepare("UPDATE tour_departures SET status='completed' WHERE id=?")->execute([$id]);
            $q=$db->prepare("SELECT id,status FROM bookings WHERE departure_id=? AND status='confirmed' FOR UPDATE");$q->execute([$id]);
            $history=$db->prepare("INSERT INTO booking_status_histories (booking_id,old_status,new_status,changed_by,note) VALUES (?, 'confirmed','completed',?,'Lịch khởi hành đã hoàn thành')");
            $update=$db->prepare("UPDATE bookings SET status='completed' WHERE id=? AND status='confirmed'");
            foreach($q->fetchAll() as $b){$update->execute([$b['id']]);$history->execute([$b['id'],(int)$_SESSION['user']['id']]);}
            $db->commit();flash('success','Đã hoàn thành lịch và cập nhật các đơn đã xác nhận.');
        } catch(Throwable $e){$db->rollBack();flash('error',$e instanceof DomainException?$e->getMessage():'Không thể hoàn thành lịch.');}
        redirect('/admin/catalog?type=departures');
    }

    public function manage(): void
    {
        RoleMiddleware::handle('admin'); $db=Database::connection(); $type=input_text($_GET,'type')?:'settings';
        $types=['settings'=>'Cấu hình','policies'=>'Chính sách hủy/hoàn','posts'=>'Bài viết','reviews'=>'Đánh giá','customers'=>'Khách hàng','staff'=>'Nhân viên'];
        if(!isset($types[$type]))$type='settings'; $id=(int)($_GET['id']??0); $editRow=null; $settings=GuestContent::settings();
        if($type==='policies'){$rows=$db->query('SELECT * FROM cancellation_policies ORDER BY days_before DESC')->fetchAll();if($id){$q=$db->prepare('SELECT * FROM cancellation_policies WHERE id=?');$q->execute([$id]);$editRow=$q->fetch()?:null;}}
        elseif($type==='posts'){$rows=$db->query('SELECT p.*,u.full_name AS author_name FROM posts p JOIN users u ON u.id=p.author_id ORDER BY p.id DESC')->fetchAll();if($id){$q=$db->prepare('SELECT * FROM posts WHERE id=?');$q->execute([$id]);$editRow=$q->fetch()?:null;}}
        elseif($type==='reviews'){$rows=$db->query('SELECT r.id,r.rating,r.content,r.status,r.created_at,u.full_name,b.booking_code,t.name AS tour_name FROM reviews r JOIN bookings b ON b.id=r.booking_id JOIN users u ON u.id=b.user_id JOIN tour_departures d ON d.id=b.departure_id JOIN tours t ON t.id=d.tour_id ORDER BY r.id DESC LIMIT 300')->fetchAll();}
        elseif(in_array($type,['customers','staff'],true)){$role=$type==='staff'?'staff':'customer';$q=$db->prepare('SELECT u.id,u.full_name,u.email,u.phone,u.status,u.created_at,(SELECT COUNT(*) FROM bookings b WHERE b.user_id=u.id) AS bookings FROM users u JOIN roles r ON r.id=u.role_id WHERE r.name=? ORDER BY u.id DESC LIMIT 500');$q->execute([$role]);$rows=$q->fetchAll();}
        else {$rows=[];}
        require __DIR__ . '/../Views/admin/manage.php';
    }

    public function manageSave(): void
    {
        RoleMiddleware::handle('admin'); verify_csrf(); $db=Database::connection();$type=input_text($_POST,'type');$id=(int)input_text($_POST,'id');
        try {
            if($type==='settings'){
                $values=['deposit_deadline_hours'=>input_text($_POST,'deposit_deadline_hours'),'min_booking_days_before_departure'=>input_text($_POST,'min_booking_days_before_departure'),'balance_deadline_days_before_departure'=>input_text($_POST,'balance_deadline_days_before_departure')];
                foreach($values as $key=>$value){if($key==='balance_deadline_days_before_departure'&&$value===''){$db->prepare('DELETE FROM system_settings WHERE setting_key=?')->execute([$key]);continue;}if(!ctype_digit($value)||($key==='deposit_deadline_hours'&&(int)$value<1)||(int)$value>($key==='deposit_deadline_hours'?720:365))throw new DomainException('Giá trị cấu hình phải là số nguyên hợp lệ.');$q=$db->prepare('INSERT INTO system_settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');$q->execute([$key,$value]);}
            } elseif($type==='policies'){
                $days=filter_var($_POST['days_before']??null,FILTER_VALIDATE_INT);$percent=filter_var($_POST['refund_percent']??null,FILTER_VALIDATE_FLOAT);$applies=input_text($_POST,'applies_to');
                if($days===false||$days<0||$percent===false||$percent<0||$percent>100)throw new DomainException('Số ngày và tỷ lệ hoàn tiền không hợp lệ.');
                if($id)$db->prepare('UPDATE cancellation_policies SET days_before=?,refund_percent=?,applies_to=? WHERE id=?')->execute([$days,$percent,$applies?:null,$id]);else $db->prepare('INSERT INTO cancellation_policies(days_before,refund_percent,applies_to) VALUES(?,?,?)')->execute([$days,$percent,$applies?:null]);
            } elseif($type==='posts'){
                $data=[input_text($_POST,'title'),input_text($_POST,'thumbnail'),input_text($_POST,'summary',false),input_text($_POST,'content',false),input_text($_POST,'status')];
                if($data[0]===''||$data[3]===''||!in_array($data[4],['draft','published','hidden'],true))throw new DomainException('Bài viết cần tiêu đề, nội dung và trạng thái hợp lệ.');
                if($id)$db->prepare('UPDATE posts SET title=?,thumbnail=?,summary=?,content=?,status=? WHERE id=?')->execute([...$data,$id]);else $db->prepare('INSERT INTO posts(author_id,title,thumbnail,summary,content,status) VALUES(?,?,?,?,?,?)')->execute([(int)$_SESSION['user']['id'],...$data]);
            } elseif($type==='reviews'){
                $status=input_text($_POST,'status');if(!in_array($status,['visible','hidden'],true))throw new DomainException('Trạng thái đánh giá không hợp lệ.');$db->prepare('UPDATE reviews SET status=? WHERE id=?')->execute([$status,$id]);
            } elseif($type==='customers'||$type==='staff'){
                $action=input_text($_POST,'action');
                if($action==='create'&&$type==='staff'){$name=input_text($_POST,'full_name');$email=strtolower(input_text($_POST,'email'));$password=input_text($_POST,'password');if($name===''||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($password)<12)throw new DomainException('Nhân viên cần tên, email hợp lệ và mật khẩu tạm ít nhất 12 ký tự.');$db->prepare("INSERT INTO users(role_id,full_name,email,password,status,email_verified_at) SELECT id,?,?,?,'active',NOW() FROM roles WHERE name='staff'")->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT)]);}
                else{$state=input_text($_POST,'status');if(!in_array($state,['active','locked'],true))throw new DomainException('Trạng thái tài khoản không hợp lệ.');$q=$db->prepare('UPDATE users u JOIN roles r ON r.id=u.role_id SET u.status=? WHERE u.id=? AND r.name=?');$q->execute([$state,$id,$type==='staff'?'staff':'customer']);}
            } else throw new DomainException('Mục quản lý không hợp lệ.');
            flash('success','Đã lưu thay đổi.');
        } catch(Throwable $e){flash('error',$e instanceof DomainException?$e->getMessage():'Không thể lưu dữ liệu; hãy kiểm tra email đã tồn tại và các trường bắt buộc.');}
        redirect('/admin/manage?type='.rawurlencode($type));
    }

    public function manageDelete(): void
    {
        RoleMiddleware::handle('admin');verify_csrf();$type=input_text($_POST,'type');$id=(int)input_text($_POST,'id');$db=Database::connection();
        if($type==='policies')$q=$db->prepare('DELETE FROM cancellation_policies WHERE id=? AND NOT EXISTS(SELECT 1 FROM refunds WHERE applied_policy_id=?)');
        elseif($type==='posts')$q=$db->prepare('DELETE FROM posts WHERE id=?');
        elseif($type==='reviews')$q=$db->prepare('DELETE FROM reviews WHERE id=?');
        else{flash('error','Không hỗ trợ xóa mục này.');redirect('/admin/manage?type='.rawurlencode($type));}
        $q->execute($type==='policies'?[$id,$id]:[$id]);flash($q->rowCount()?'success':'error',$q->rowCount()?'Đã xóa.':'Không thể xóa dữ liệu đang được tham chiếu.');redirect('/admin/manage?type='.rawurlencode($type));
    }

    public function payments(): void
    {
        RoleMiddleware::handle('admin', 'staff');
        $query = Database::connection()->query("SELECT p.id, p.booking_id, p.payment_type, p.amount, p.method, p.status, p.due_at, b.booking_code, u.full_name, t.name AS tour_name,pt.transfer_content,pt.note AS customer_note,pt.submitted_at,pt.verify_note FROM payments p JOIN bookings b ON b.id = p.booking_id JOIN users u ON u.id = b.user_id JOIN tour_departures d ON d.id = b.departure_id JOIN tours t ON t.id = d.tour_id LEFT JOIN payment_transactions pt ON pt.payment_id=p.id AND pt.id=(SELECT MAX(pt2.id) FROM payment_transactions pt2 WHERE pt2.payment_id=p.id) ORDER BY p.id DESC LIMIT 100");
        $payments = $query->fetchAll();
        require __DIR__ . '/../Views/admin/payments.php';
    }

    public function confirmPayment(?string $id = null): void
    {
        RoleMiddleware::handle('admin', 'staff');
        verify_csrf();
        $id = $id ?: input_text($_POST, 'id');
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $query = $db->prepare("SELECT p.id, p.booking_id, p.payment_type, p.amount, pt.id AS transaction_id FROM payments p LEFT JOIN payment_transactions pt ON pt.payment_id=p.id AND pt.id=(SELECT MAX(pt2.id) FROM payment_transactions pt2 WHERE pt2.payment_id=p.id) WHERE p.id = ? AND p.status='pending' FOR UPDATE");
            $query->execute([(int)$id]);
            $payment = $query->fetch();
            if (!$payment) { $db->rollBack(); http_response_code(404); exit('Không tìm thấy giao dịch.'); }
            $received = filter_var($_POST['received_amount'] ?? null, FILTER_VALIDATE_FLOAT);
            $note = input_text($_POST, 'verify_note');
            $transactionRaw=input_text($_POST,'transaction_at');
            $transactionDate=$transactionRaw!==''?DateTime::createFromFormat('Y-m-d\\TH:i',$transactionRaw):new DateTime();
            if ($received === false || $received < (float)$payment['amount'] || !text_fits($note, 1000) || !$payment['transaction_id'] || !$transactionDate || ($transactionRaw!==''&&$transactionDate->format('Y-m-d\\TH:i')!==$transactionRaw) || $transactionDate->getTimestamp()>time()+300) {
                $db->rollBack(); flash('error', 'Chá»‰ xÃ¡c nháº­n khi Ä‘Ã£ Ä‘á»‘i soÃ¡t Ä‘á»§ sá»‘ tiá»n thá»±c nháº­n.'); redirect('/admin/payments');
            }
            $db->prepare("UPDATE payments SET status = 'confirmed' WHERE id = ? AND status = 'pending'")->execute([(int)$id]);
            $db->prepare("UPDATE payment_transactions SET status = 'confirmed', verified_by = ?, received_amount=?, verify_note=?, transaction_at=?, received_at = NOW() WHERE payment_id = ? AND status = 'pending'")->execute([(int)$_SESSION['user']['id'], $received, $note, $transactionDate->format('Y-m-d H:i:s'), (int)$id]);
            $newStatus = $payment['payment_type'] === 'balance' ? 'paid' : 'partial';
            $db->prepare('UPDATE bookings SET payment_status = ? WHERE id = ?')->execute([$newStatus, (int)$payment['booking_id']]);
            $db->commit();
            flash('success', 'Đã xác nhận giao dịch.');
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
        redirect('/admin/payments');
    }

    public function cancellations(): void
    {
        RoleMiddleware::handle('admin', 'staff');
        $query = Database::connection()->query("SELECT c.id,c.booking_id,c.reason,c.status,c.requested_by,c.created_at,c.reviewed_at,c.reject_reason,
            b.booking_code,b.total_amount,b.payment_status,u.full_name,t.name AS tour_name,d.departure_date,
            COALESCE((SELECT SUM(COALESCE(pt.received_amount,p.amount)) FROM payments p LEFT JOIN payment_transactions pt ON pt.payment_id=p.id WHERE p.booking_id=b.id AND p.status IN ('confirmed','paid','success')),0) AS paid_amount,
            (SELECT COUNT(*) FROM payments p WHERE p.booking_id=b.id AND p.status IN ('pending','processing')) AS pending_transactions
            FROM cancellation_requests c JOIN bookings b ON b.id=c.booking_id JOIN users u ON u.id=b.user_id
            JOIN tour_departures d ON d.id=b.departure_id JOIN tours t ON t.id=d.tour_id ORDER BY c.id DESC LIMIT 100");
        $cancellations = $query->fetchAll();
        require __DIR__ . '/../Views/admin/cancellations.php';
    }

    public function rejectPayment(): void
    {
        RoleMiddleware::handle('admin','staff'); verify_csrf();
        $id=(int)input_text($_POST,'id'); $reason=input_text($_POST,'verify_note');
        if($reason===''||!text_fits($reason,1000)){flash('error','Ghi rõ kết quả đối soát khi không tìm thấy tiền.');redirect('/admin/payments');}
        $db=Database::connection();$db->beginTransaction();
        try{
            $q=$db->prepare("SELECT id FROM payments WHERE id=? AND status='pending' FOR UPDATE");$q->execute([$id]);
            if(!$q->fetchColumn()){$db->rollBack();flash('error','Giao dịch không còn chờ đối soát.');redirect('/admin/payments');}
            $db->prepare("UPDATE payments SET status='rejected' WHERE id=? AND status='pending'")->execute([$id]);
            $db->prepare("UPDATE payment_transactions SET status='rejected',verified_by=?,verify_note=?,received_amount=NULL,received_at=NULL WHERE payment_id=? AND status='pending'")->execute([(int)$_SESSION['user']['id'],$reason,$id]);
            $db->commit();flash('success','Đã ghi nhận giao dịch không tìm thấy tiền. Khách có thể gửi lại thông tin thanh toán.');
        }catch(Throwable $e){$db->rollBack();throw $e;}
        redirect('/admin/payments');
    }

    public function reviewCancellation(): void
    {
        RoleMiddleware::handle('admin', 'staff');
        verify_csrf();
        $id = (int) input_text($_POST, 'id');
        $decision = input_text($_POST, 'decision');
        $reason = input_text($_POST, 'reason');
        if (!in_array($decision,['approve','reject'],true) || ($decision==='reject' && ($reason==='' || !text_fits($reason,1000)))) {
            flash('error','Cần chọn kết quả và ghi lý do nếu từ chối.'); redirect('/admin/cancellations');
        }
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $q = $db->prepare("SELECT c.id, c.booking_id, b.status AS booking_status,b.total_amount,b.payment_status,d.departure_date,DATEDIFF(d.departure_date,CURDATE()) AS days_before, COALESCE((SELECT SUM(COALESCE(pt.received_amount,p.amount)) FROM payments p LEFT JOIN payment_transactions pt ON pt.payment_id=p.id WHERE p.booking_id=b.id AND p.status IN ('confirmed','paid','success')), 0) AS paid_amount,(SELECT COUNT(*) FROM payments p WHERE p.booking_id=b.id AND p.status IN ('pending','processing')) AS pending_transactions FROM cancellation_requests c JOIN bookings b ON b.id=c.booking_id JOIN tour_departures d ON d.id=b.departure_id WHERE c.id=? AND c.status='pending' FOR UPDATE");
            $q->execute([$id]); $row = $q->fetch();
            if (!$row) { $db->rollBack(); flash('error', 'Yêu cầu hủy không còn chờ xử lý.'); redirect('/admin/cancellations'); }
            if ($decision === 'reject') {
                $db->prepare("UPDATE cancellation_requests SET status='rejected', reviewed_by=?, reviewed_at=NOW(), reject_reason=? WHERE id=?")->execute([(int)$_SESSION['user']['id'], $reason, $id]);
            } else {
                if ($row['departure_date'] <= date('Y-m-d') || !in_array($row['booking_status'],['pending','confirmed'],true)) {
                    $db->rollBack(); flash('error','Đơn không còn đủ điều kiện hủy trước ngày khởi hành.'); redirect('/admin/cancellations');
                }
                if((int)$row['pending_transactions']>0){$db->rollBack();flash('error','Đơn còn giao dịch chờ đối soát. Hãy xác nhận đã nhận tiền hoặc ghi nhận không tìm thấy tiền trước khi duyệt hủy.');redirect('/admin/cancellations');}
                $days = max(0,(int)$row['days_before']);
                $paid = (float)$row['paid_amount'];
                $policy = $db->prepare('SELECT id, refund_percent FROM cancellation_policies WHERE days_before <= ? ORDER BY days_before DESC LIMIT 1');
                $policy->execute([$days]); $policyRow = $policy->fetch();
                if ($paid > 0 && !$policyRow) { $db->rollBack(); flash('error','Chưa có chính sách hoàn tiền áp dụng; hãy cấu hình chính sách trước khi duyệt.'); redirect('/admin/cancellations'); }
                $percent = $policyRow ? (float)$policyRow['refund_percent'] : 0.0;
                $proposedAmount=round($paid*$percent/100,2);
                $db->prepare("UPDATE cancellation_requests SET status='approved', reviewed_by=?, reviewed_at=NOW() WHERE id=?")->execute([(int)$_SESSION['user']['id'], $id]);
                if ($paid > 0 && $proposedAmount > 0) {
                    $db->prepare('INSERT INTO refunds (cancellation_request_id, paid_amount, refund_percent, proposed_amount, proposed_by, applied_policy_id, status) VALUES (?, ?, ?, ?, ?, ?, \'pending\')')->execute([$id, $paid, $percent, $proposedAmount, (int)$_SESSION['user']['id'], $policyRow['id'] ?? null]);
                    $db->prepare("UPDATE bookings SET payment_status='refund_pending' WHERE id=?")->execute([(int)$row['booking_id']]);
                } else {
                    $db->prepare("UPDATE bookings SET payment_status='not_refundable' WHERE id=?")->execute([(int)$row['booking_id']]);
                }
                $db->prepare("UPDATE bookings SET status='cancelled' WHERE id=?")->execute([(int)$row['booking_id']]);
                $db->prepare('UPDATE tour_departures d JOIN bookings b ON b.departure_id=d.id SET d.booked_seats=GREATEST(0,d.booked_seats-(b.adult_count+b.child_count)) WHERE b.id=?')->execute([(int)$row['booking_id']]);
                $db->prepare("INSERT INTO booking_status_histories (booking_id,old_status,new_status,changed_by,note) VALUES (?,?,'cancelled',?,'Yêu cầu hủy tour được chấp nhận')")->execute([(int)$row['booking_id'],$row['booking_status'],(int)$_SESSION['user']['id']]);
            }
            $db->commit(); flash('success', 'Đã xử lý yêu cầu hủy.');
        } catch (Throwable $error) { $db->rollBack(); throw $error; }
        redirect('/admin/cancellations');
    }

    public function refunds(): void
    {
        RoleMiddleware::handle('admin', 'staff');
        $refunds = Database::connection()->query("SELECT r.*, c.booking_id, b.booking_code, u.full_name FROM refunds r JOIN cancellation_requests c ON c.id=r.cancellation_request_id JOIN bookings b ON b.id=c.booking_id JOIN users u ON u.id=b.user_id ORDER BY r.id DESC LIMIT 100")->fetchAll();
        require __DIR__ . '/../Views/admin/refunds.php';
    }

    public function confirmRefund(): void
    {
        RoleMiddleware::handle('admin', 'staff');
        verify_csrf();
        $id = (int) input_text($_POST, 'id');
        $amount = filter_var(input_text($_POST, 'actual_amount'), FILTER_VALIDATE_FLOAT);
        if ($amount === false || $amount < 0) { flash('error', 'Số tiền hoàn không hợp lệ.'); redirect('/admin/refunds'); }
        $db = Database::connection();
        $q = $db->prepare("UPDATE refunds SET status='refunded', actual_amount=?, refunded_at=NOW() WHERE id=? AND status='approved' AND ?<=proposed_amount");
        $q->execute([$amount, $id, $amount]);
        $updated = $q->rowCount() === 1;
        if ($updated) {
            $db->prepare("UPDATE bookings b JOIN cancellation_requests c ON c.booking_id=b.id SET b.payment_status='refunded' WHERE c.id=(SELECT cancellation_request_id FROM refunds WHERE id=?)")->execute([$id]);
        }
        flash($updated ? 'success' : 'error', $updated ? 'Đã ghi nhận hoàn tiền.' : 'Khoản hoàn tiền không còn chờ xử lý.');
        redirect('/admin/refunds');
    }

    public function refundDecision(): void
    {
        RoleMiddleware::handle('admin'); verify_csrf();
        $id=(int)input_text($_POST,'id'); $decision=input_text($_POST,'decision'); $reason=input_text($_POST,'reason');
        if (!in_array($decision,['approve','reject'],true) || ($decision==='reject' && ($reason==='' || !text_fits($reason,1000)))) {
            flash('error','Ghi rõ lý do nếu từ chối đề xuất.'); redirect('/admin/refunds');
        }
        $status=$decision==='approve'?'approved':'rejected';
        $q=Database::connection()->prepare("UPDATE refunds SET status=?,approved_by=?,approved_at=NOW(),reject_reason=? WHERE id=? AND status='pending'");
        $q->execute([$status,(int)$_SESSION['user']['id'],$decision==='reject'?$reason:null,$id]);
        if($q->rowCount()===1&&$decision==='reject'){$db=Database::connection();$db->prepare("UPDATE bookings b JOIN cancellation_requests c ON c.booking_id=b.id SET b.payment_status='not_refundable' WHERE c.id=(SELECT cancellation_request_id FROM refunds WHERE id=?)")->execute([$id]);}
        flash($q->rowCount()===1?'success':'error',$q->rowCount()===1?'Đã ghi nhận quyết định hoàn tiền.':'Đề xuất không còn chờ duyệt.'); redirect('/admin/refunds');
    }
}
