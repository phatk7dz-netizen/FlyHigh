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

    public function index(): void
    {
        if ($this->module() === '') { (new ErrorController())->notFound(); return; }
        $this->adminIndex();
    }
    protected function adminIndex(): void
    {
        RoleMiddleware::handle('admin'); $cfg=$this->config(); $db=Database::connection();
        if ($this->module()==='images' && !$this->hasColumn($db,'tour_images','is_primary')) unset($cfg['fields']['is_primary']);
        $page=max(1,(int)($_GET['page']??1)); $limit=20; [$where,$params]=$this->conditions($cfg);
        if ($this->module()==='customers') {
            [$where,$params]=$this->customerConditions();
            $count=$db->prepare("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id$where AND r.name='customer'"); $count->execute($params); $total=(int)$count->fetchColumn();
            $sql="SELECT u.* FROM users u JOIN roles r ON r.id=u.role_id$where AND r.name='customer' ORDER BY u.id DESC";
        } else {
            $count=$db->prepare('SELECT COUNT(*) FROM '.$cfg['table'].$where); $count->execute($params); $total=(int)$count->fetchColumn();
            $sql='SELECT * FROM '.$cfg['table'].$where.' ORDER BY id DESC';
            if ($this->module() === 'tours') {
                [$tourWhere] = $this->conditions($cfg, 't.');
                $sql = 'SELECT t.*,c.name category_name,d.name destination_name FROM tours t LEFT JOIN categories c ON c.id=t.category_id LEFT JOIN destinations d ON d.id=t.destination_id'
                    . $tourWhere . ' ORDER BY t.id DESC';
            }
        }
        $pages=max(1,(int)ceil($total/$limit)); $page=min($page,$pages);
        $stmt=$db->prepare($sql.' LIMIT '.$limit.' OFFSET '.(($page-1)*$limit)); $stmt->execute($params); $rows=$stmt->fetchAll();
        $id=(int)($_GET['id']??0); $detail=$id ? $this->findRecord($db, $cfg, $id) : null;
        $options=[]; foreach(['category'=>'categories','destination'=>'destinations','tour'=>'tours'] as $type=>$table){foreach($cfg['fields'] as $f)if($f[1]===$type){$options[$type]=$db->query("SELECT id,name FROM $table ORDER BY name")->fetchAll();break;}}
        view('modules/admin',compact('cfg','rows','page','pages','total','detail','options')+['moduleKey'=>$this->module()]);
    }

    protected function adminRecord(): void
    {
        RoleMiddleware::handle('admin'); $id=(int)($_GET['id']??0); $cfg=$this->config(); $db=Database::connection();
        $row=$this->findRecord($db, $cfg, $id);
        if(!$row)$this->json(['ok'=>false,'message'=>'Không tìm thấy bản ghi.'],404); $this->json(['ok'=>true,'record'=>$row]);
    }

    private function findRecord(PDO $db, array $cfg, int $id): ?array
    {
        $sql = $this->module() === 'customers'
            ? "SELECT u.id,u.full_name,u.email,u.phone,u.birth_date,u.gender,u.address,u.status FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND r.name='customer'"
            : 'SELECT * FROM '.$cfg['table'].' WHERE id=?';
        $query = $db->prepare($sql);
        $query->execute([$id]);
        return $query->fetch() ?: null;
    }

    protected function adminSave(): void
    {
        RoleMiddleware::handle('admin'); $this->csrf(); $cfg=$this->config();$db=Database::connection();
        if($this->module()==='images'&&!$this->hasColumn($db,'tour_images','is_primary'))unset($cfg['fields']['is_primary']);
        $id=(int)($_POST['id']??0);$data=[];
        try {
            $uploadedImage=$this->module()==='images'?$this->storeTourImage():null;if($uploadedImage!==null)$_POST['image_url']=$uploadedImage;
            if($id && !$this->findRecord($db, $cfg, $id)) throw new RuntimeException('Không tìm thấy bản ghi.');
            foreach($cfg['fields'] as $key=>$field){$type=$field[1];$v=$_POST[$key]??'';if($type==='checkbox'){$data[$key]=isset($_POST[$key])?1:0;continue;}$v=is_string($v)?trim($v):'';if($field[2]&&$v==='')throw new InvalidArgumentException($field[0].' là bắt buộc.');if($v===''&&!$field[2]){$data[$key]=null;continue;}
                if($type==='number'&&(!ctype_digit($v)||(int)$v<1))throw new InvalidArgumentException($field[0].' phải là số nguyên dương.');if($type==='decimal'&&(!is_numeric($v)||(float)$v<0))throw new InvalidArgumentException($field[0].' không hợp lệ.');if($type==='email'&&!filter_var($v,FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Email không hợp lệ.');
                if(in_array($type,['category','destination','tour'],true)){$t=['category'=>'categories','destination'=>'destinations','tour'=>'tours'][$type];$s=$db->prepare("SELECT 1 FROM $t WHERE id=?");$s->execute([(int)$v]);if(!$s->fetchColumn())throw new InvalidArgumentException($field[0].' không tồn tại.');$v=(int)$v;}
                if($key==='return_date'&&!empty($_POST['departure_date'])&&$v<$_POST['departure_date'])throw new InvalidArgumentException('Ngày về phải sau ngày khởi hành.');if($key==='image'&&$v!==''&&!filter_var($v,FILTER_VALIDATE_URL))throw new InvalidArgumentException('Đường dẫn ảnh không hợp lệ.');
                if(in_array($this->module(),['categories','destinations','tours'],true)&&$key==='name'&&$this->hasColumn($db,$cfg['table'],'slug'))$data['slug']=$this->slug($db,$cfg['table'],$v,$id);
                $allowed=match($type){'tour_status'=>['active','inactive','draft'],'departure_status'=>['open','full','cancelled','completed'],'user_status'=>['active','inactive'],default=>[]};if($allowed&&!in_array($v,$allowed,true))throw new InvalidArgumentException('Trạng thái không hợp lệ.');$data[$key]=$v;
            }
            if($this->module()==='customers'){$role=$db->query("SELECT id FROM roles WHERE name='customer'")->fetchColumn();if(!$role)throw new RuntimeException('Thiếu role customer.');if(!$id){if(empty($_POST['password']))throw new InvalidArgumentException('Mật khẩu ban đầu là bắt buộc.');$data['role_id']=(int)$role;$data['password']=password_hash($_POST['password'],PASSWORD_DEFAULT);$data['email_verified_at']=null;}elseif(!empty($_POST['password'])){$data['password']=password_hash($_POST['password'],PASSWORD_DEFAULT);}}
            $imageMode=$this->module()==='images'&&$this->hasColumn($db,'tour_images','is_primary');
            $oldImage=null;
            if($imageMode){if($id){$oldQuery=$db->prepare('SELECT tour_id,is_primary FROM tour_images WHERE id=?');$oldQuery->execute([$id]);$oldImage=$oldQuery->fetch();}$db->beginTransaction();
                $tourIds=array_values(array_unique(array_filter([(int)($oldImage['tour_id']??0),(int)($_POST['tour_id']??0)])));sort($tourIds);foreach($tourIds as $lockTour){$lock=$db->prepare('SELECT id FROM tours WHERE id=? FOR UPDATE');$lock->execute([$lockTour]);}
            }
            if($id){$sql='UPDATE '.$cfg['table'].' SET '.implode(',',array_map(fn($k)=>"$k=?",array_keys($data))).' WHERE id=?';$vals=array_values($data);$vals[]=$id;$db->prepare($sql)->execute($vals);}else{$keys=array_keys($data);$db->prepare('INSERT INTO '.$cfg['table'].' ('.implode(',',$keys).') VALUES ('.implode(',',array_fill(0,count($keys),'?')).')')->execute(array_values($data));$id=(int)$db->lastInsertId();}            if($imageMode){
                $tourId=(int)$data['tour_id'];
                if((int)($data['is_primary']??0)===1)$db->prepare('UPDATE tour_images SET is_primary=0 WHERE tour_id=? AND id<>?')->execute([$tourId,$id]);
                $primaryQuery=$db->prepare('SELECT id FROM tour_images WHERE tour_id=? AND is_primary=1 LIMIT 1');$primaryQuery->execute([$tourId]);
                if(!$primaryQuery->fetchColumn())$db->prepare('UPDATE tour_images SET is_primary=1 WHERE id=?')->execute([$id]);
                if($oldImage&&(int)$oldImage['tour_id']!==$tourId&&(int)$oldImage['is_primary']===1){$next=$db->prepare('SELECT id FROM tour_images WHERE tour_id=? ORDER BY is_primary DESC,id LIMIT 1');$next->execute([(int)$oldImage['tour_id']]);$nextId=$next->fetchColumn();if(!$nextId)throw new DomainException('Mỗi tour cần có ít nhất một ảnh đại diện.');$db->prepare('UPDATE tour_images SET is_primary=1 WHERE id=?')->execute([(int)$nextId]);}
                $db->commit();
            }
            if($this->wantsJson()){$this->json(['ok'=>true,'message'=>'Đã lưu thành công.','record'=>$this->findRecord($db,$cfg,$id)]);}flash('success','Đã lưu '.$cfg['label'].' thành công.');
        }catch(Throwable $e){if($db->inTransaction())$db->rollBack();$msg=$e instanceof PDOException&&$e->getCode()==='23000'?'Dữ liệu trùng hoặc đang được sử dụng.':$e->getMessage();if($this->wantsJson())$this->json(['ok'=>false,'message'=>$msg],422);flash('error',$msg);}
        redirect('/admin/'.$this->module());
    }

    protected function adminDelete(): void
    {
        RoleMiddleware::handle('admin');$this->csrf();$cfg=$this->config();$id=(int)($_POST['id']??0);$db=Database::connection();
        try{if($this->module()==='images'){$db->beginTransaction();$q=$db->prepare('SELECT tour_id,is_primary,image_url FROM tour_images WHERE id=? FOR UPDATE');$q->execute([$id]);$image=$q->fetch();if(!$image)throw new RuntimeException('Image record not found.');$lock=$db->prepare('SELECT id FROM tours WHERE id=? FOR UPDATE');$lock->execute([(int)$image['tour_id']]);if((int)$image['is_primary']===1){$next=$db->prepare('SELECT id FROM tour_images WHERE tour_id=? AND id<>? ORDER BY id LIMIT 1');$next->execute([(int)$image['tour_id'],$id]);$nextId=$next->fetchColumn();if(!$nextId)throw new DomainException('Each tour must keep at least one image.');$db->prepare('UPDATE tour_images SET is_primary=1 WHERE id=?')->execute([(int)$nextId]);}$db->prepare('DELETE FROM tour_images WHERE id=?')->execute([$id]);$db->commit();}elseif($this->module()==='customers'){$s=$db->prepare("UPDATE users u JOIN roles r ON r.id=u.role_id SET u.status='inactive' WHERE u.id=? AND r.name='customer'");$s->execute([$id]);}else{$s=$db->prepare('DELETE FROM '.$cfg['table'].' WHERE id=?');$s->execute([$id]);if(!$s->rowCount())throw new RuntimeException('Không tìm thấy bản ghi.');}if($this->wantsJson())$this->json(['ok'=>true,'message'=>'Đã xóa bản ghi.','id'=>$id]);flash('success','Đã xóa bản ghi.');}catch(Throwable $e){if($db->inTransaction())$db->rollBack();$msg=$e instanceof PDOException&&$e->getCode()==='23000'?'Không thể xóa vì dữ liệu đang được bản ghi khác tham chiếu.':$e->getMessage();if($this->wantsJson())$this->json(['ok'=>false,'message'=>$msg],422);flash('error',$msg);}redirect('/admin/'.$this->module());
    }

    private function conditions(array $cfg, string $prefix = ''): array
    {
        $parts = [];
        $params = [];
        $search = input_text($_GET, 'q');
        if ($search !== '' && $cfg['search']) {
            $parts[] = '(' . implode(' OR ', array_map(fn($field) => $prefix . $field . ' LIKE ?', $cfg['search'])) . ')';
            $params = array_fill(0, count($cfg['search']), "%$search%");
        }
        foreach ($cfg['filter'] ?? [] as $field) {
            $value = input_text($_GET, $field);
            if ($value === '') continue;
            $parts[] = $prefix . $field . '=?';
            $params[] = $value;
        }
        return [$parts ? ' WHERE ' . implode(' AND ', $parts) : '', $params];
    }
    private function customerConditions(): array {$q=trim((string)($_GET['q']??''));$parts=[];$p=[];if($q!==''){$parts[]='(u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';array_push($p,"%$q%","%$q%","%$q%");}if(($s=$_GET['status']??'')!==''){$parts[]='u.status=?';$p[]=$s;}return [$parts?' WHERE '.implode(' AND ',$parts):' WHERE 1=1',$p];}
    private function storeTourImage(): ?string
    {
        $file=$_FILES['image_file']??null;
        if(!$file||($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)return null;
        if(($file['error']??UPLOAD_ERR_OK)!==UPLOAD_ERR_OK||!is_uploaded_file((string)$file['tmp_name'])||(int)$file['size']>5*1024*1024)throw new InvalidArgumentException('Ảnh tải lên không hợp lệ hoặc vượt quá 5 MB.');
        $mime=(new finfo(FILEINFO_MIME_TYPE))->file((string)$file['tmp_name']);
        $extension=match($mime){'image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif',default=>throw new InvalidArgumentException('Chỉ nhận ảnh JPG, PNG, WEBP hoặc GIF.')};
        $directory=__DIR__.'/../../public/uploads/tours';
        if(!is_dir($directory)&&!mkdir($directory,0755,true)&&!is_dir($directory))throw new RuntimeException('Không tạo được thư mục lưu ảnh tour.');
        $name=bin2hex(random_bytes(16)).'.'.$extension;
        if(!move_uploaded_file((string)$file['tmp_name'],$directory.'/'.$name))throw new RuntimeException('Không lưu được ảnh đã tải lên.');
        return '/uploads/tours/'.$name;
    }

    private function hasColumn(PDO $db,string $table,string $column): bool { $s=$db->query("SHOW COLUMNS FROM `$table`");return in_array($column,$s->fetchAll(PDO::FETCH_COLUMN),true); }
    private function slug(PDO $db,string $table,string $name,int $id): string {$s=strtolower(iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$name)?:$name);$base=trim((string)preg_replace('/[^a-z0-9]+/','-',$s),'-')?:'danh-muc';$slug=$base;$n=2;do{$q=$db->prepare("SELECT 1 FROM `$table` WHERE slug=? AND id<>? LIMIT 1");$q->execute([$slug,$id]);if(!$q->fetchColumn())return $slug;$slug=$base.'-'.$n++;}while(true);}
    private function csrf(): void {if(!isset($_SESSION['_csrf'],$_POST['_csrf'])||!hash_equals($_SESSION['_csrf'],(string)$_POST['_csrf'])){if($this->wantsJson())$this->json(['ok'=>false,'message'=>'Phiên bảo mật hết hạn. Tải lại trang rồi thử lại.'],403);http_response_code(403);require __DIR__.'/../Views/errors/403.php';exit;}}
    private function wantsJson(): bool {return strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH']??''))==='fetch';}
    private function json(array $data,int $status=200): never {http_response_code($status);header('Content-Type: application/json; charset=utf-8');echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
}
