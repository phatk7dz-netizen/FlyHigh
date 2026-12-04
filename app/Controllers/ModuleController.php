<?php
declare(strict_types=1);

/** Shared CRUD implementation for the Admin catalog modules. */
abstract class ModuleController
{
    protected function module(): string { return ''; }

    protected function config(): array
    {
        $configs = [
            'categories'=>['table'=>'categories','label'=>'Danh mục','fields'=>['name'=>['Tên danh mục','text',true]],'search'=>['name']],
            'destinations'=>['table'=>'destinations','label'=>'Điểm đến','fields'=>['name'=>['Tên điểm đến','text',true],'image'=>['Đường dẫn ảnh','text',false],'description'=>['Mô tả','textarea',false]],'search'=>['name','description']],
            'tours'=>['table'=>'tours','label'=>'Tour','fields'=>['category_id'=>['Danh mục','category',true],'destination_id'=>['Điểm đến','destination',true],'name'=>['Tên tour','text',true],'duration_days'=>['Số ngày','number',true],'description'=>['Mô tả','textarea',false],'included_services'=>['Dịch vụ bao gồm','textarea',false],'excluded_services'=>['Dịch vụ không bao gồm','textarea',false],'notes'=>['Lưu ý','textarea',false],'status'=>['Trạng thái','tour_status',true]],'search'=>['name','description'],'filter'=>['category_id','destination_id','status']],
            'itineraries'=>['table'=>'tour_itineraries','label'=>'Lịch trình','fields'=>['tour_id'=>['Tour','tour',true],'day_number'=>['Ngày thứ','number',true],'title'=>['Tiêu đề','text',true],'description'=>['Mô tả','textarea',false]],'search'=>['title','description'],'filter'=>['tour_id']],
            'images'=>['table'=>'tour_images','label'=>'Ảnh tour','fields'=>['tour_id'=>['Tour','tour',true],'image_url'=>['Đường dẫn ảnh','text',true],'is_primary'=>['Ảnh đại diện','checkbox',false]],'search'=>['image_url'],'filter'=>['tour_id']],
            'departures'=>['table'=>'tour_departures','label'=>'Lịch khởi hành & giá tour','fields'=>['tour_id'=>['Tour','tour',true],'departure_date'=>['Ngày khởi hành','date',true],'return_date'=>['Ngày về','date',false],'capacity'=>['Sức chứa','number',true],'adult_price'=>['Giá người lớn','decimal',true],'child_price'=>['Giá trẻ em','decimal',true],'status'=>['Trạng thái','departure_status',true]],'search'=>[],'filter'=>['tour_id','status']],
            'customers'=>['table'=>'users','label'=>'Khách hàng','fields'=>['full_name'=>['Họ và tên','text',true],'email'=>['Email','email',true],'phone'=>['Điện thoại','text',false],'birth_date'=>['Ngày sinh','date',false],'gender'=>['Giới tính','text',false],'address'=>['Địa chỉ','text',false],'status'=>['Trạng thái','user_status',true]],'search'=>['full_name','email','phone'],'filter'=>['status']],
        ];
        return $configs[$this->module()];
    }

    public function index(): void { $this->adminIndex(); }
    protected function adminIndex(): void
    {
        RoleMiddleware::handle('admin'); $cfg=$this->config(); $db=Database::connection();
        if ($this->module()==='images' && !$this->hasColumn($db,'tour_images','is_primary')) unset($cfg['fields']['is_primary']);
        $page=max(1,(int)($_GET['page']??1)); $limit=20; [$where,$params]=$this->conditions($cfg);
        if ($this->module()==='customers') {
            [$where,$params]=$this->customerConditions();
            $count=$db->prepare("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id$where AND r.name='customer'"); $count->execute($params); $total=(int)$count->fetchColumn();
            $sql="SELECT u.* FROM users u JOIN roles r ON r.id=u.role_id$where AND r.name='customer' ORDER BY u.id DESC LIMIT $limit OFFSET ".(($page-1)*$limit);
        } else {
            $count=$db->prepare('SELECT COUNT(*) FROM '.$cfg['table'].$where); $count->execute($params); $total=(int)$count->fetchColumn();
            $sql='SELECT * FROM '.$cfg['table'].$where.' ORDER BY id DESC LIMIT '.$limit.' OFFSET '.(($page-1)*$limit);
            if($this->module()==='tours') $sql='SELECT t.*,c.name category_name,d.name destination_name FROM tours t LEFT JOIN categories c ON c.id=t.category_id LEFT JOIN destinations d ON d.id=t.destination_id'.$where.' ORDER BY t.id DESC LIMIT '.$limit.' OFFSET '.(($page-1)*$limit);
        }
        $pages=max(1,(int)ceil($total/$limit)); $page=min($page,$pages); $stmt=$db->prepare($sql); $stmt->execute($params); $rows=$stmt->fetchAll();
        $id=(int)($_GET['id']??0); $detail=null; if($id){$s=$db->prepare('SELECT * FROM '.$cfg['table'].' WHERE id=?');$s->execute([$id]);$detail=$s->fetch()?:null;}
        $options=[]; foreach(['category'=>'categories','destination'=>'destinations','tour'=>'tours'] as $type=>$table){foreach($cfg['fields'] as $f)if($f[1]===$type){$options[$type]=$db->query("SELECT id,name FROM $table ORDER BY name")->fetchAll();break;}}
        view('modules/admin',compact('cfg','rows','page','pages','total','detail','options')+['moduleKey'=>$this->module()]);
    }

    protected function adminRecord(): void
    {
        RoleMiddleware::handle('admin'); $id=(int)($_GET['id']??0); $cfg=$this->config(); $db=Database::connection();
        $sql=$this->module()==='customers'?"SELECT u.* FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND r.name='customer'":'SELECT * FROM '.$cfg['table'].' WHERE id=?';
        $s=$db->prepare($sql);$s->execute([$id]);$row=$s->fetch(); if(!$row)$this->json(['ok'=>false,'message'=>'Không tìm thấy bản ghi.'],404); $this->json(['ok'=>true,'record'=>$row]);
    }

    protected function adminSave(): void
    {
        RoleMiddleware::handle('admin'); $this->csrf(); $cfg=$this->config();$db=Database::connection();
        if($this->module()==='images'&&!$this->hasColumn($db,'tour_images','is_primary'))unset($cfg['fields']['is_primary']);
        $id=(int)($_POST['id']??0);$data=[];
        try {
            if($id){$s=$db->prepare('SELECT 1 FROM '.$cfg['table'].' WHERE id=?');$s->execute([$id]);if(!$s->fetchColumn())throw new RuntimeException('Không tìm thấy bản ghi.');}
            foreach($cfg['fields'] as $key=>$field){$type=$field[1];$v=$_POST[$key]??'';if($type==='checkbox'){$data[$key]=isset($_POST[$key])?1:0;continue;}$v=is_string($v)?trim($v):'';if($field[2]&&$v==='')throw new InvalidArgumentException($field[0].' là bắt buộc.');if($v===''&&!$field[2]){$data[$key]=null;continue;}
                if($type==='number'&&(!ctype_digit($v)||(int)$v<1))throw new InvalidArgumentException($field[0].' phải là số nguyên dương.');if($type==='decimal'&&(!is_numeric($v)||(float)$v<0))throw new InvalidArgumentException($field[0].' không hợp lệ.');if($type==='email'&&!filter_var($v,FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Email không hợp lệ.');
                if(in_array($type,['category','destination','tour'],true)){$t=['category'=>'categories','destination'=>'destinations','tour'=>'tours'][$type];$s=$db->prepare("SELECT 1 FROM $t WHERE id=?");$s->execute([(int)$v]);if(!$s->fetchColumn())throw new InvalidArgumentException($field[0].' không tồn tại.');$v=(int)$v;}
                if($key==='return_date'&&!empty($_POST['departure_date'])&&$v<$_POST['departure_date'])throw new InvalidArgumentException('Ngày về phải sau ngày khởi hành.');if($key==='image'&&$v!==''&&!filter_var($v,FILTER_VALIDATE_URL))throw new InvalidArgumentException('Đường dẫn ảnh không hợp lệ.');
                if(in_array($this->module(),['categories','destinations','tours'],true)&&$key==='name'&&$this->hasColumn($db,$cfg['table'],'slug'))$data['slug']=$this->slug($db,$cfg['table'],$v,$id);
                $allowed=match($type){'tour_status'=>['active','inactive','draft'],'departure_status'=>['open','full','cancelled','completed'],'user_status'=>['active','inactive'],default=>[]};if($allowed&&!in_array($v,$allowed,true))throw new InvalidArgumentException('Trạng thái không hợp lệ.');$data[$key]=$v;
            }
            if($this->module()==='customers'){$role=$db->query("SELECT id FROM roles WHERE name='customer'")->fetchColumn();if(!$role)throw new RuntimeException('Thiếu role customer.');if(!$id){if(empty($_POST['password']))throw new InvalidArgumentException('Mật khẩu ban đầu là bắt buộc.');$data['role_id']=(int)$role;$data['password']=password_hash($_POST['password'],PASSWORD_DEFAULT);$data['email_verified_at']=null;}elseif(!empty($_POST['password'])){$data['password']=password_hash($_POST['password'],PASSWORD_DEFAULT);}}
            if($id){$sql='UPDATE '.$cfg['table'].' SET '.implode(',',array_map(fn($k)=>"$k=?",array_keys($data))).' WHERE id=?';$vals=array_values($data);$vals[]=$id;$db->prepare($sql)->execute($vals);}else{$keys=array_keys($data);$db->prepare('INSERT INTO '.$cfg['table'].' ('.implode(',',$keys).') VALUES ('.implode(',',array_fill(0,count($keys),'?')).')')->execute(array_values($data));$id=(int)$db->lastInsertId();}
            if($this->wantsJson()){$s=$db->prepare('SELECT * FROM '.$cfg['table'].' WHERE id=?');$s->execute([$id]);$this->json(['ok'=>true,'message'=>'Đã lưu thành công.','record'=>$s->fetch()]);}flash('success','Đã lưu '.$cfg['label'].' thành công.');
        }catch(Throwable $e){$msg=$e instanceof PDOException&&$e->getCode()==='23000'?'Dữ liệu trùng hoặc đang được sử dụng.':$e->getMessage();if($this->wantsJson())$this->json(['ok'=>false,'message'=>$msg],422);flash('error',$msg);}
        redirect('/admin/'.$this->module());
    }

    protected function adminDelete(): void
    {
        RoleMiddleware::handle('admin');$this->csrf();$cfg=$this->config();$id=(int)($_POST['id']??0);$db=Database::connection();
        try{if($this->module()==='customers'){$s=$db->prepare("UPDATE users u JOIN roles r ON r.id=u.role_id SET u.status='inactive' WHERE u.id=? AND r.name='customer'");$s->execute([$id]);}else{$s=$db->prepare('DELETE FROM '.$cfg['table'].' WHERE id=?');$s->execute([$id]);if(!$s->rowCount())throw new RuntimeException('Không tìm thấy bản ghi.');}if($this->wantsJson())$this->json(['ok'=>true,'message'=>'Đã xóa bản ghi.','id'=>$id]);flash('success','Đã xóa bản ghi.');}catch(Throwable $e){$msg=$e instanceof PDOException&&$e->getCode()==='23000'?'Không thể xóa vì dữ liệu đang được bản ghi khác tham chiếu.':$e->getMessage();if($this->wantsJson())$this->json(['ok'=>false,'message'=>$msg],422);flash('error',$msg);}redirect('/admin/'.$this->module());
    }

    private function conditions(array $cfg): array {$parts=[];$params=[];$q=trim((string)($_GET['q']??''));if($q!==''&&$cfg['search']){$parts[]='('.implode(' OR ',array_map(fn($f)=>"$f LIKE ?",$cfg['search']).')');foreach($cfg['search'] as $_)$params[]="%$q%";}foreach($cfg['filter']??[] as $k){$v=trim((string)($_GET[$k]??''));if($v!==''){$parts[]="$k=?";$params[]=$v;}}return [$parts?' WHERE '.implode(' AND ',$parts):'',$params];}
    private function customerConditions(): array {$q=trim((string)($_GET['q']??''));$parts=[];$p=[];if($q!==''){$parts[]='(u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';array_push($p,"%$q%","%$q%","%$q%");}if(($s=$_GET['status']??'')!==''){$parts[]='u.status=?';$p[]=$s;}return [$parts?' WHERE '.implode(' AND ',$parts):' WHERE 1=1',$p];}
    private function hasColumn(PDO $db,string $table,string $column): bool { $s=$db->query("SHOW COLUMNS FROM `$table`");return in_array($column,$s->fetchAll(PDO::FETCH_COLUMN),true); }
    private function slug(PDO $db,string $table,string $name,int $id): string {$s=strtolower(iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$name)?:$name);$base=trim((string)preg_replace('/[^a-z0-9]+/','-',$s),'-')?:'danh-muc';$slug=$base;$n=2;do{$q=$db->prepare("SELECT 1 FROM `$table` WHERE slug=? AND id<>? LIMIT 1");$q->execute([$slug,$id]);if(!$q->fetchColumn())return $slug;$slug=$base.'-'.$n++;}while(true);}
    private function csrf(): void {if(!isset($_SESSION['_csrf'],$_POST['_csrf'])||!hash_equals($_SESSION['_csrf'],(string)$_POST['_csrf'])){if($this->wantsJson())$this->json(['ok'=>false,'message'=>'Phiên bảo mật hết hạn. Tải lại trang rồi thử lại.'],403);http_response_code(403);require __DIR__.'/../Views/errors/403.php';exit;}}
    private function wantsJson(): bool {return strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH']??''))==='fetch';}
    private function json(array $data,int $status=200): never {http_response_code($status);header('Content-Type: application/json; charset=utf-8');echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
}
