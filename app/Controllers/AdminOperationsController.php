<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/StaffOperations.php';
require_once __DIR__ . '/../Services/OtpMailer.php';

final class AdminOperationsController
{
    private const MODULES = ['staff', 'refunds', 'posts', 'reviews', 'settings'];

    public function index(string $module): void
    {
        RoleMiddleware::handle('admin');
        if (!in_array($module, self::MODULES, true)) { (new ErrorController())->notFound(); return; }
        $db = Database::connection();
        $q = trim((string) ($_GET['q'] ?? ''));
        $rows = match ($module) {
            'staff' => $this->staffRows($db, $q),
            'refunds' => $this->refundRows($db, $q),
            'posts' => $this->searchRows($db, 'posts', ['title', 'slug'], $q),
            'reviews' => $this->reviewRows($db, $q),
            'settings' => $db->query('SELECT * FROM system_settings ORDER BY setting_key')->fetchAll(),
        };
        $detail = null;
        if (isset($_GET['id'])) {
            $table = ['staff'=>'users','refunds'=>'refunds','posts'=>'posts','reviews'=>'reviews','settings'=>'system_settings'][$module];
            $stmt = $db->prepare("SELECT * FROM `$table` WHERE id=?"); $stmt->execute([(int) $_GET['id']]); $detail = $stmt->fetch() ?: null;
        }
        $cancellationQueue = null;
        if ($module === 'refunds') {
            $operations = new StaffOperations($db);
            $cancellationQueue = $operations->cancellations($q, 'pending_admin', (int) ($_GET['review_page'] ?? 1));
            $requests = [];
            foreach ($cancellationQueue['items'] as $item) {
                $request = $operations->findCancellation((int) $item['cancellation_id']);
                if ($request && $request['status'] === 'pending_admin') $requests[] = $request;
            }
            $cancellationQueue['items'] = $requests;
        }
        view('modules/admin_operations', [
            'module'=>$module, 'rows'=>$rows, 'detail'=>$detail, 'query'=>$q, 'activePage'=>$module,
            'cancellationQueue'=>$cancellationQueue,
        ]);
    }

    public function save(string $module): void
    {
        RoleMiddleware::handle('admin'); verify_csrf();
        if (!in_array($module, self::MODULES, true)) { $this->json(['ok'=>false,'message'=>'Module không hợp lệ.'],404); }
        try {
            $db=Database::connection(); $id=(int)($_POST['id']??0);
            $data=$this->validatedData($db,$module,$id);
            if ($module==='settings') {
                foreach ($data as $key=>$value) { $s=$db->prepare('INSERT INTO system_settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)'); $s->execute([$key,$value]); }
            } elseif ($id) {
                $table=$this->table($module); $pairs=implode(',',array_map(fn($key)=>"`$key`=?",array_keys($data))); $values=array_values($data); $values[]=$id;
                $db->prepare("UPDATE `$table` SET $pairs WHERE id=?")->execute($values);
            } else {
                $table=$this->table($module); $keys=array_keys($data); $cols=implode(',',array_map(fn($k)=>"`$k`",$keys)); $marks=implode(',',array_fill(0,count($keys),'?'));
                $db->prepare("INSERT INTO `$table` ($cols) VALUES ($marks)")->execute(array_values($data)); $id=(int)$db->lastInsertId();
            }
            $this->json(['ok'=>true,'message'=>'Đã lưu thành công.','id'=>$id]);
        } catch (Throwable $e) { $this->json(['ok'=>false,'message'=>$e instanceof PDOException?'Không thể lưu dữ liệu. Vui lòng kiểm tra giá trị bị trùng hoặc ràng buộc database.':$e->getMessage()],422); }
    }

    public function delete(string $module): void
    {
        RoleMiddleware::handle('admin'); verify_csrf();
        try {
            $id=(int)($_POST['id']??0); $db=Database::connection();
            if ($module==='staff') { if ($id===(int)($_SESSION['user']['id']??0)) throw new RuntimeException('Không thể khóa chính tài khoản đang đăng nhập.'); $db->prepare("UPDATE users u JOIN roles r ON r.id=u.role_id SET u.status='locked' WHERE u.id=? AND r.name IN ('staff','employee')")->execute([$id]); }
            elseif ($module==='refunds') throw new RuntimeException('Bản ghi này không được xóa; hãy đổi trạng thái xử lý.');
            else { $db->prepare('DELETE FROM `'.$this->table($module).'` WHERE id=?')->execute([$id]); }
            $this->json(['ok'=>true,'message'=>$module==='staff'?'Đã khóa tài khoản nhân viên.':'Đã xóa bản ghi.','id'=>$id]);
        } catch(Throwable $e) { $this->json(['ok'=>false,'message'=>$e instanceof PDOException?'Không thể xóa vì dữ liệu đang được sử dụng.':$e->getMessage()],422); }
    }

    public function decideRefund(): void
    {
        RoleMiddleware::handle('admin'); verify_csrf();
        try {
            $id=(int)($_POST['id']??0); $decision=(string)($_POST['decision']??''); $note=trim((string)($_POST['note']??''));
            if (!in_array($decision,['approved','rejected'],true)) throw new InvalidArgumentException('Quyết định không hợp lệ.');
            if ($decision==='rejected' && $note==='') throw new InvalidArgumentException('Cần nhập lý do từ chối.');
            $db=Database::connection(); $db->beginTransaction();
            $s=$db->prepare('SELECT refund_status FROM refunds WHERE id=? FOR UPDATE'); $s->execute([$id]); $old=$s->fetchColumn();
            if ($old!=='pending') throw new RuntimeException('Yêu cầu này đã được xử lý hoặc không còn chờ duyệt.');
            $u=$db->prepare('UPDATE refunds SET refund_status=?, approved_by=?, note=? WHERE id=? AND refund_status=\'pending\''); $u->execute([$decision,(int)$_SESSION['user']['id'],$note,$id]);
            if ($u->rowCount()!==1) throw new RuntimeException('Yêu cầu đã được xử lý ở nơi khác.');
            $db->commit(); $this->json(['ok'=>true,'message'=>$decision==='approved'?'Đã phê duyệt đề nghị hoàn tiền.':'Đã từ chối đề nghị hoàn tiền.']);
        } catch(Throwable $e) { if(isset($db)&&$db->inTransaction())$db->rollBack(); $this->json(['ok'=>false,'message'=>$e->getMessage()],422); }
    }

    public function decideCancellation(): void
    {
        RoleMiddleware::handle('admin');
        verify_csrf();
        $id = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $decision = input_text($_POST, 'decision');
        $note = input_text($_POST, 'note');
        try {
            if (!$id || !in_array($decision, ['approve', 'reject'], true)) {
                throw new DomainException('Yêu cầu hoặc quyết định không hợp lệ.');
            }
            $operations = new StaffOperations(Database::connection());
            $adminId = (int) $_SESSION['user']['id'];
            if ($decision === 'reject') {
                if ($operations->rejectCancellation($id, $adminId, $note) !== 'rejected') {
                    throw new DomainException('Yêu cầu không còn chờ quản trị viên duyệt.');
                }
                flash('success', 'Đã từ chối yêu cầu hủy.');
            } else {
                $percent = str_replace(',', '.', input_text($_POST, 'refund_percent'));
                if ($percent !== '' && (!preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D', $percent) || (float) $percent > 100)) {
                    throw new DomainException('Nhập tỷ lệ hoàn từ 0 đến 100%.');
                }
                $manualRate = $percent === '' ? null : (int) round((float) $percent * 100);
                $result = $operations->approveCancellation($id, $adminId, $note, $manualRate, input_text($_POST, 'quote'));
                if ($result['result'] !== 'approved') {
                    throw new DomainException($result['reason'] ?? 'Yêu cầu không còn chờ duyệt hoặc đơn không thể hủy.');
                }
                $cancellationEmailSent = !empty($result['notification'])
                    && (new OtpMailer())->sendBookingCancellation($result['notification']);
                if (!$cancellationEmailSent) {
                    flash('error', 'Cancellation was approved, but the email could not be sent. Check SMTP settings and the PHP error log.');
                }
                flash('success', $result['refund_id']
                    ? 'Đã duyệt hủy đơn và khoản hoàn tiền. Nhân viên có thể ghi nhận giao dịch hoàn.'
                    : 'Đã duyệt hủy đơn và trả chỗ với mức hoàn 0%.');
            }
        } catch (DomainException $error) {
            flash('error', $error->getMessage());
        } catch (Throwable $error) {
            error_log('Admin cancellation decision failed: ' . $error->getMessage());
            flash('error', 'Không thể xử lý yêu cầu hủy. Vui lòng thử lại.');
        }
        redirect('/admin/manage/refunds');
    }

    public function setState(): void
    {
        RoleMiddleware::handle('admin'); verify_csrf();
        try { $module=(string)($_POST['module']??''); $id=(int)($_POST['id']??0); $state=(string)($_POST['state']??''); $db=Database::connection();
            if($module==='staff' && in_array($state,['active','locked'],true)){if($id===(int)($_SESSION['user']['id']??0))throw new RuntimeException('Không thể thay đổi trạng thái tài khoản đang đăng nhập.');$s=$db->prepare("UPDATE users u JOIN roles r ON r.id=u.role_id SET u.status=? WHERE u.id=? AND r.name IN ('staff','employee')");$s->execute([$state,$id]);}
            elseif($module==='posts' && in_array($state,['draft','published','hidden'],true)){$s=$db->prepare('UPDATE posts SET status=?,published_at=IF(?=\'published\',COALESCE(published_at,NOW()),published_at) WHERE id=?');$s->execute([$state,$state,$id]);}
            elseif($module==='reviews' && in_array($state,['published','hidden'],true)){$s=$db->prepare('UPDATE reviews SET status=? WHERE id=?');$s->execute([$state,$id]);}
            else throw new InvalidArgumentException('Trạng thái không hợp lệ.');
            $this->json(['ok'=>true,'message'=>'Đã cập nhật trạng thái.']);
        }catch(Throwable $e){$this->json(['ok'=>false,'message'=>$e instanceof PDOException?'Không cập nhật được trạng thái.':$e->getMessage()],422);}
    }

    private function validatedData(PDO $db,string $module,int $id): array
    {
        $p=fn($k)=>trim((string)($_POST[$k]??''));
        if($module==='staff'){$name=$p('full_name');$email=$p('email');if($name===''||!filter_var($email,FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Tên và email hợp lệ là bắt buộc.');$data=['full_name'=>$name,'email'=>$email,'phone'=>$p('phone')?:null,'status'=>in_array($p('status'),['active','locked'],true)?$p('status'):'active'];$role=$db->query("SELECT id FROM roles WHERE name='staff'")->fetchColumn();if(!$role)throw new RuntimeException('Chưa có vai trò staff.');$data['role_id']=(int)$role;if($p('password')!==''){$data['password']=password_hash($p('password'),PASSWORD_DEFAULT);}elseif(!$id)throw new InvalidArgumentException('Mật khẩu ban đầu là bắt buộc.');return $data;}
        if($module==='posts'){$title=$p('title');$content=trim((string)($_POST['content']??''));if($title===''||$content==='')throw new InvalidArgumentException('Tiêu đề và nội dung bài viết là bắt buộc.');$slug=trim((string)preg_replace('/-+/','-',strtolower((string)preg_replace('/[^a-z0-9]+/','-',iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$title)?:$title))),'-');$state=in_array($p('status'),['draft','published','hidden'],true)?$p('status'):'draft';$data=['title'=>$title,'slug'=>$slug,'thumbnail'=>$p('thumbnail')?:null,'content'=>$content,'status'=>$state,'published_at'=>$state==='published'?date('Y-m-d H:i:s'):null];if(!$id)$data['author_id']=(int)$_SESSION['user']['id'];return $data;}
        if($module==='settings'){$key=$p('setting_key');$value=trim((string)($_POST['setting_value']??''));if(!preg_match('/^[a-z0-9_.-]{2,150}$/i',$key))throw new InvalidArgumentException('Khóa cấu hình không hợp lệ.');if(strlen($value)>2000)throw new InvalidArgumentException('Giá trị cấu hình tối đa 2.000 ký tự.');$limits=['deposit_deadline_hours'=>[1,720],'minimum_booking_advance_days'=>[0,365],'balance_deadline_days_before_departure'=>[0,365]];if(isset($limits[$key])&&(!ctype_digit($value)||(int)$value<$limits[$key][0]||(int)$value>$limits[$key][1]))throw new InvalidArgumentException('Giá trị cấu hình phải là số nguyên hợp lệ trong phạm vi cho phép.');if($key==='deposit_percent'&&(!is_numeric($value)||(float)$value<=0||(float)$value>100))throw new InvalidArgumentException('Tỷ lệ đặt cọc phải lớn hơn 0 và tối đa 100%.');return [$key=>$value];}
        throw new InvalidArgumentException('Module không hỗ trợ thao tác này.');
    }

    private function staffRows(PDO $db,string $q): array {$sql="SELECT u.id,u.full_name,u.email,u.phone,u.status,r.name role FROM users u JOIN roles r ON r.id=u.role_id WHERE r.name IN ('staff','employee')";$params=[];if($q!==''){$sql.=' AND (u.full_name LIKE ? OR u.email LIKE ?)';$params=["%$q%","%$q%"];} $sql.=' ORDER BY u.id DESC';$s=$db->prepare($sql);$s->execute($params);return $s->fetchAll();}
    private function refundRows(PDO $db,string $q): array {$sql="SELECT r.*,c.reason,b.booking_code,b.contact_name,b.contact_email,b.total_amount,b.user_id,(SELECT COALESCE(SUM(pt.amount),0) FROM payment_transactions pt JOIN payments paid_p ON paid_p.id=pt.payment_id WHERE paid_p.booking_id=b.id AND pt.transaction_status='verified') paid_amount FROM refunds r JOIN cancellation_requests c ON c.id=r.cancellation_request_id JOIN bookings b ON b.id=c.booking_id WHERE 1=1";$params=[];if($q!==''){$sql.=' AND (b.booking_code LIKE ? OR b.contact_name LIKE ? OR c.reason LIKE ?)';$params=["%$q%","%$q%","%$q%"];} $sql.=' ORDER BY r.created_at DESC';$s=$db->prepare($sql);$s->execute($params);return $s->fetchAll();}
    private function reviewRows(PDO $db,string $q): array {$sql='SELECT r.*,u.full_name,t.name tour_name FROM reviews r JOIN bookings b ON b.id=r.booking_id JOIN users u ON u.id=b.user_id JOIN tour_departures d ON d.id=b.departure_id JOIN tours t ON t.id=d.tour_id WHERE 1=1';$params=[];if($q!==''){$sql.=' AND (u.full_name LIKE ? OR t.name LIKE ? OR r.content LIKE ?)';$params=["%$q%","%$q%","%$q%"];} $sql.=' ORDER BY r.created_at DESC';$s=$db->prepare($sql);$s->execute($params);return $s->fetchAll();}
    private function searchRows(PDO $db,string $table,array $fields,string $q): array {$sql="SELECT * FROM `$table`";$params=[];if($q!==''){$sql.=' WHERE '.implode(' OR ',array_map(fn($f)=>"`$f` LIKE ?",$fields));$params=array_fill(0,count($fields),"%$q%");}$sql.=' ORDER BY id DESC';$s=$db->prepare($sql);$s->execute($params);return $s->fetchAll();}
    private function table(string $module): string {return ['staff'=>'users','refunds'=>'refunds','posts'=>'posts','reviews'=>'reviews','settings'=>'system_settings'][$module]??throw new InvalidArgumentException('Module không hợp lệ.');}
    private function json(array $data,int $status=200): never {http_response_code($status);header('Content-Type: application/json; charset=utf-8');echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
}
