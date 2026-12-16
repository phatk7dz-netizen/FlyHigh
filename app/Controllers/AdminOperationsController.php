<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/StaffOperations.php';
require_once __DIR__ . '/../Services/OtpMailer.php';

const ADMIN_OPERATIONS_CONTROLLER_MODULES = ['staff', 'refunds', 'posts', 'reviews', 'settings'];

function admin_operations_controller_index(string $module): void
{
    role_middleware_handle('admin');
    if (!in_array($module, ADMIN_OPERATIONS_CONTROLLER_MODULES, true)) { error_controller_not_found(); return; }
    $db = db_connection();
    $q = search_text();
    switch ($module) {
        case 'staff':
            $rows = admin_operations_controller_staff_rows($db, $q);
            break;
        case 'refunds':
            $rows = admin_operations_controller_refund_rows($db, $q);
            break;
        case 'posts':
            $rows = admin_operations_controller_search_rows($db, 'posts', ['title', 'slug'], $q);
            break;
        case 'reviews':
            $rows = admin_operations_controller_review_rows($db, $q);
            break;
        default:
            $rows = $db->query('SELECT * FROM system_settings ORDER BY setting_key')->fetchAll();
    }
    $detail = null;
    $detailId = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($detailId) {
        $table = ['staff'=>'users','refunds'=>'refunds','posts'=>'posts','reviews'=>'reviews','settings'=>'system_settings'][$module];
        $detailQuery = $module === 'staff'
            ? "SELECT u.* FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND r.name IN ('staff','employee')"
            : "SELECT * FROM `$table` WHERE id=?";
        $stmt = $db->prepare($detailQuery); $stmt->execute([$detailId]); $detail = $stmt->fetch() ?: null;
    }
    $cancellationQueue = null;
    if ($module === 'refunds') {
        $reviewPage = filter_var($_GET['review_page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
        $cancellationQueue = staff_operations_cancellations($db, $q, 'pending_admin', $reviewPage);
        $requests = [];
        foreach ($cancellationQueue['items'] as $item) {
            $request = staff_operations_find_cancellation($db, (int) $item['cancellation_id']);
            if ($request && $request['status'] === 'pending_admin') $requests[] = $request;
        }
        $cancellationQueue['items'] = $requests;
    }
    view('modules/admin_operations', [
        'module'=>$module, 'rows'=>$rows, 'detail'=>$detail, 'query'=>$q, 'activePage'=>$module,
        'cancellationQueue'=>$cancellationQueue,
    ]);
}

function admin_operations_controller_save(string $module): void
{
    role_middleware_handle('admin'); verify_csrf();
    if (!in_array($module, ADMIN_OPERATIONS_CONTROLLER_MODULES, true)) { admin_operations_controller_json(['ok'=>false,'message'=>'Module không hợp lệ.'],404); }
    try {
        $db = db_connection();
        $id = admin_operations_controller_input_id(true);
        if ($module === 'staff' && $id) {
            $staff = $db->prepare("SELECT 1 FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND r.name IN ('staff','employee')");
            $staff->execute([$id]);
            if (!$staff->fetchColumn()) throw new InvalidArgumentException('Không tìm thấy tài khoản nhân viên.');
        }
        $data=admin_operations_controller_validated_data($db,$module,$id);
        if ($module==='settings') {
            foreach ($data as $key=>$value) { $s=$db->prepare('INSERT INTO system_settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)'); $s->execute([$key,$value]); }
        } elseif ($id) {
            $table=admin_operations_controller_table($module); $pairs=implode(',',array_map(fn($key)=>"`$key`=?",array_keys($data))); $values=array_values($data); $values[]=$id;
            $db->prepare("UPDATE `$table` SET $pairs WHERE id=?")->execute($values);
        } else {
            $table=admin_operations_controller_table($module); $keys=array_keys($data); $cols=implode(',',array_map(fn($k)=>"`$k`",$keys)); $marks=implode(',',array_fill(0,count($keys),'?'));
            $db->prepare("INSERT INTO `$table` ($cols) VALUES ($marks)")->execute(array_values($data)); $id=(int)$db->lastInsertId();
        }
        admin_operations_controller_json(['ok'=>true,'message'=>'Đã lưu thành công.','id'=>$id]);
    } catch (Throwable $e) {
        $message = $e instanceof PDOException ? 'Không thể lưu dữ liệu. Vui lòng kiểm tra giá trị bị trùng.' : $e->getMessage();
        $field = $e instanceof FormInputException ? $e->field : null;
        if ($e instanceof PDOException && $e->getCode() === '23000' && $module === 'staff') $field = 'email';
        admin_operations_controller_json(['ok' => false, 'message' => $message,
            'errors' => $field !== null ? [$field => $message] : []], 422);
    }
}

function admin_operations_controller_delete(string $module): void
{
    role_middleware_handle('admin'); verify_csrf();
    try {
        $id = admin_operations_controller_input_id(); $db=db_connection();
        if ($module==='staff') { if ($id===(int)($_SESSION['user']['id']??0)) throw new RuntimeException('Không thể khóa chính tài khoản đang đăng nhập.'); $db->prepare("UPDATE users u JOIN roles r ON r.id=u.role_id SET u.status='locked' WHERE u.id=? AND r.name IN ('staff','employee')")->execute([$id]); }
        elseif ($module==='refunds') throw new RuntimeException('Bản ghi này không được xóa; hãy đổi trạng thái xử lý.');
        else { $db->prepare('DELETE FROM `'.admin_operations_controller_table($module).'` WHERE id=?')->execute([$id]); }
        admin_operations_controller_json(['ok'=>true,'message'=>$module==='staff'?'Đã khóa tài khoản nhân viên.':'Đã xóa bản ghi.','id'=>$id]);
    } catch(Throwable $e) { admin_operations_controller_json(['ok'=>false,'message'=>$e instanceof PDOException?'Không thể xóa vì dữ liệu đang được sử dụng.':$e->getMessage()],422); }
}

function admin_operations_controller_decide_refund(): void
{
    role_middleware_handle('admin'); verify_csrf();
    try {
        $id = admin_operations_controller_input_id();
        $decision = input_text($_POST, 'decision');
        $note = input_text($_POST, 'note');
        if ((isset($_POST['note']) && !is_string($_POST['note'])) || !text_fits($note, 5000)) {
            throw new InvalidArgumentException('Ghi chú tối đa 5.000 ký tự.');
        }
        if (!in_array($decision,['approved','rejected'],true)) throw new InvalidArgumentException('Quyết định không hợp lệ.');
        if ($decision==='rejected' && $note==='') throw new FormInputException('note', 'Cần nhập lý do từ chối.');
        $db=db_connection(); $db->beginTransaction();
        $s=$db->prepare('SELECT refund_status FROM refunds WHERE id=? FOR UPDATE'); $s->execute([$id]); $old=$s->fetchColumn();
        if ($old!=='pending') throw new RuntimeException('Yêu cầu này đã được xử lý hoặc không còn chờ duyệt.');
        $u=$db->prepare('UPDATE refunds SET refund_status=?, approved_by=?, note=? WHERE id=? AND refund_status=\'pending\''); $u->execute([$decision,(int)$_SESSION['user']['id'],$note,$id]);
        if ($u->rowCount()!==1) throw new RuntimeException('Yêu cầu đã được xử lý ở nơi khác.');
        $db->commit(); admin_operations_controller_json(['ok'=>true,'message'=>$decision==='approved'?'Đã phê duyệt đề nghị hoàn tiền.':'Đã từ chối đề nghị hoàn tiền.']);
    } catch(Throwable $e) {
        if (isset($db) && $db->inTransaction()) $db->rollBack();
        admin_operations_controller_json(['ok' => false, 'message' => $e->getMessage(),
            'errors' => $e instanceof FormInputException ? [$e->field => $e->getMessage()] : []], 422);
    }
}

function admin_operations_controller_decide_cancellation(): void
{
    role_middleware_handle('admin');
    verify_csrf();
    $id = filter_var($_POST['request_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $decision = input_text($_POST, 'decision');
    $note = input_text($_POST, 'note');
    try {
        if (!$id || !in_array($decision, ['approve', 'reject'], true)) {
            throw new DomainException('Yêu cầu hoặc quyết định không hợp lệ.');
        }
        $db = db_connection();
        $adminId = (int) $_SESSION['user']['id'];
        if ($decision === 'reject') {
            if (staff_operations_reject_cancellation($db, $id, $adminId, $note) !== 'rejected') {
                throw new DomainException('Yêu cầu không còn chờ quản trị viên duyệt.');
            }
            flash('success', 'Đã từ chối yêu cầu hủy.');
        } else {
            $percent = str_replace(',', '.', input_text($_POST, 'refund_percent'));
            if ($percent !== '' && (!preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D', $percent) || (float) $percent > 100)) {
                throw new FormInputException('refund_percent', 'Nhập tỷ lệ hoàn từ 0 đến 100%.');
            }
            $manualRate = $percent === '' ? null : (int) round((float) $percent * 100);
            $result = staff_operations_approve_cancellation($db, $id, $adminId, $note, $manualRate, input_text($_POST, 'quote'));
            if ($result['result'] !== 'approved') {
                throw new DomainException($result['reason'] ?? 'Yêu cầu không còn chờ duyệt hoặc đơn không thể hủy.');
            }
            $cancellationEmailSent = !empty($result['notification'])
                && otp_mailer_send_booking_cancellation($result['notification']);
            if (!$cancellationEmailSent) {
                flash('error', 'Cancellation was approved, but the email could not be sent. Check SMTP settings and the PHP error log.');
            }
            flash('success', $result['refund_id']
                ? 'Đã duyệt hủy đơn và khoản hoàn tiền. Nhân viên có thể ghi nhận giao dịch hoàn.'
                : 'Đã duyệt hủy đơn và trả chỗ với mức hoàn 0%.');
        }
    } catch (DomainException $error) {
        if ($error instanceof FormInputException) form_error($error->field, $error->getMessage());
        else flash('error', $error->getMessage());
    } catch (Throwable $error) {
        error_log('Admin cancellation decision failed: ' . $error->getMessage());
        flash('error', 'Không thể xử lý yêu cầu hủy. Vui lòng thử lại.');
    }
    redirect('/admin/manage/refunds');
}

function admin_operations_controller_set_state(string $module): void
{
    role_middleware_handle('admin'); verify_csrf();
    try { $id=admin_operations_controller_input_id(); $state=input_text($_POST, 'state'); $db=db_connection();
        if($module==='staff' && in_array($state,['active','locked'],true)){if($id===(int)($_SESSION['user']['id']??0))throw new RuntimeException('Không thể thay đổi trạng thái tài khoản đang đăng nhập.');$s=$db->prepare("UPDATE users u JOIN roles r ON r.id=u.role_id SET u.status=? WHERE u.id=? AND r.name IN ('staff','employee')");$s->execute([$state,$id]);}
        elseif($module==='posts' && in_array($state,['draft','published','hidden'],true)){$s=$db->prepare('UPDATE posts SET status=?,published_at=IF(?=\'published\',COALESCE(published_at,NOW()),published_at) WHERE id=?');$s->execute([$state,$state,$id]);}
        elseif($module==='reviews' && in_array($state,['published','hidden'],true)){$s=$db->prepare('UPDATE reviews SET status=? WHERE id=?');$s->execute([$state,$id]);}
        else throw new InvalidArgumentException('Trạng thái không hợp lệ.');
        admin_operations_controller_json(['ok'=>true,'message'=>'Đã cập nhật trạng thái.']);
    }catch(Throwable $e){admin_operations_controller_json(['ok'=>false,'message'=>$e instanceof PDOException?'Không cập nhật được trạng thái.':$e->getMessage()],422);}
}

function admin_operations_controller_input_id(bool $allowNew = false): int
{
    $id = filter_var($_POST['id'] ?? ($allowNew ? '0' : ''), FILTER_VALIDATE_INT,
        ['options' => ['min_range' => $allowNew ? 0 : 1]]);
    if ($id === false) throw new InvalidArgumentException('Mã bản ghi không hợp lệ.');
    return $id;
}

function admin_operations_controller_validated_data(PDO $db, string $module, int $id): array
{
    $read = static function (string $key, bool $trim = true): string {
        if (array_key_exists($key, $_POST) && !is_string($_POST[$key])) {
            throw new InvalidArgumentException('Biểu mẫu chứa dữ liệu không hợp lệ.');
        }
        return input_text($_POST, $key, $trim);
    };
    if ($module === 'staff') {
        $name = $read('full_name');
        $email = $read('email', false);
        $phone = $read('phone', false);
        $status = $read('status') ?: 'active';
        $password = $read('password', false);
        if (!valid_person_name($name)) throw new FormInputException('full_name', 'Họ tên cần từ 2 đến 100 ký tự, gồm chữ cái, dấu cách hoặc gạch nối.');
        if (!valid_email($email)) throw new FormInputException('email', 'Nhập email hợp lệ, tối đa 190 ký tự.');
        if ($phone !== '' && !valid_phone($phone)) throw new FormInputException('phone', 'Số điện thoại không hợp lệ.');
        if (!in_array($status, ['active', 'locked'], true)) throw new FormInputException('status', 'Trạng thái tài khoản không hợp lệ.');
        if ((!$id || $password !== '') && ($error = new_password_error($password)) !== null) {
            throw new FormInputException('password', $error);
        }
        $data = ['full_name' => $name, 'email' => $email, 'phone' => $phone !== '' ? $phone : null, 'status' => $status];
        if (!$id) {
            $role = $db->query("SELECT id FROM roles WHERE name='staff'")->fetchColumn();
            if (!$role) throw new RuntimeException('Chưa có vai trò nhân viên.');
            $data['role_id'] = (int) $role;
        }
        if ($password !== '') $data['password'] = password_hash($password, PASSWORD_ARGON2ID);
        return $data;
    }
    if ($module === 'posts') {
        $title = $read('title');
        $content = $read('content');
        $thumbnail = $read('thumbnail');
        $state = $read('status') ?: 'draft';
        if ($title === '' || !text_fits($title, 200)) throw new FormInputException('title', 'Nhập tiêu đề từ 1 đến 200 ký tự.');
        if ($content === '' || !text_fits($content, 12000)) throw new FormInputException('content', 'Nhập nội dung từ 1 đến 12.000 ký tự.');
        if ($thumbnail !== '' && (!text_fits($thumbnail, 255) || !valid_http_url($thumbnail))) {
            throw new FormInputException('thumbnail', 'Nhập đường dẫn ảnh HTTP hoặc HTTPS, tối đa 255 ký tự.');
        }
        if (!in_array($state, ['draft', 'published', 'hidden'], true)) throw new FormInputException('status', 'Trạng thái bài viết không hợp lệ.');
        $data = ['title' => $title, 'slug' => admin_catalog_slug($db, 'posts', $title, $id),
            'thumbnail' => $thumbnail ?: null, 'content' => $content, 'status' => $state,
            'published_at' => $state === 'published' ? date('Y-m-d H:i:s') : null];
        if (!$id) $data['author_id'] = (int) $_SESSION['user']['id'];
        return $data;
    }
    if ($module === 'settings') {
        $key = $read('setting_key');
        $value = $read('setting_value');
        if (!preg_match('/\A[a-z0-9_.-]{2,100}\z/i', $key)) {
            throw new FormInputException('setting_key', 'Khóa cấu hình cần 2–100 ký tự gồm chữ, số, dấu chấm, gạch ngang hoặc gạch dưới.');
        }
        if (!text_fits($value, 2000)) throw new FormInputException('setting_value', 'Giá trị cấu hình tối đa 2.000 ký tự.');
        $limits = ['deposit_deadline_hours' => [1, 720], 'minimum_booking_advance_days' => [0, 365],
            'balance_deadline_days_before_departure' => [0, 365]];
        $normalizedKey = strtolower($key);
        if (isset($limits[$normalizedKey])) {
            [$min, $max] = $limits[$normalizedKey];
            if (!ctype_digit($value) || (int) $value < $min || (int) $value > $max) {
                throw new FormInputException('setting_value', "Giá trị cấu hình phải là số nguyên từ $min đến $max.");
            }
        }
        if ($normalizedKey === 'deposit_percent' && !preg_match('/\A25(?:\.0{1,2})?\z/', $value)) {
            throw new FormInputException('setting_value', 'Tỷ lệ đặt cọc áp dụng là 25%.');
        }
        if ($value !== '' && $normalizedKey === 'company_phone' && !valid_phone($read('setting_value', false))) {
            throw new FormInputException('setting_value', 'Số điện thoại công ty không hợp lệ.');
        }
        if ($value !== '' && $normalizedKey === 'company_email' && !valid_email($read('setting_value', false))) {
            throw new FormInputException('setting_value', 'Email công ty không hợp lệ.');
        }
        return [$key => $value];
    }
    throw new InvalidArgumentException('Module không hỗ trợ thao tác này.');
}

function admin_operations_controller_staff_rows(PDO $db,string $q): array {$sql="SELECT u.id,u.full_name,u.email,u.phone,u.status,r.name role FROM users u JOIN roles r ON r.id=u.role_id WHERE r.name IN ('staff','employee')";$params=[];if($q!==''){$sql.=' AND (u.full_name LIKE ? OR u.email LIKE ?)';$params=["%$q%","%$q%"];} $sql.=' ORDER BY u.id DESC';$s=$db->prepare($sql);$s->execute($params);return $s->fetchAll();}

function admin_operations_controller_refund_rows(PDO $db,string $q): array {$sql="SELECT r.*,c.reason,b.booking_code,b.contact_name,b.contact_email,b.total_amount,b.user_id,(SELECT COALESCE(SUM(pt.amount),0) FROM payment_transactions pt JOIN payments paid_p ON paid_p.id=pt.payment_id WHERE paid_p.booking_id=b.id AND pt.transaction_status='verified') paid_amount FROM refunds r JOIN cancellation_requests c ON c.id=r.cancellation_request_id JOIN bookings b ON b.id=c.booking_id WHERE 1=1";$params=[];if($q!==''){$sql.=' AND (b.booking_code LIKE ? OR b.contact_name LIKE ? OR c.reason LIKE ?)';$params=["%$q%","%$q%","%$q%"];} $sql.=' ORDER BY r.created_at DESC';$s=$db->prepare($sql);$s->execute($params);return $s->fetchAll();}

function admin_operations_controller_review_rows(PDO $db,string $q): array {$sql='SELECT r.*,u.full_name,t.name tour_name FROM reviews r JOIN bookings b ON b.id=r.booking_id JOIN users u ON u.id=b.user_id JOIN tour_departures d ON d.id=b.departure_id JOIN tours t ON t.id=d.tour_id WHERE 1=1';$params=[];if($q!==''){$sql.=' AND (u.full_name LIKE ? OR t.name LIKE ? OR r.content LIKE ?)';$params=["%$q%","%$q%","%$q%"];} $sql.=' ORDER BY r.created_at DESC';$s=$db->prepare($sql);$s->execute($params);return $s->fetchAll();}

function admin_operations_controller_search_rows(PDO $db,string $table,array $fields,string $q): array {$sql="SELECT * FROM `$table`";$params=[];if($q!==''){$sql.=' WHERE '.implode(' OR ',array_map(fn($f)=>"`$f` LIKE ?",$fields));$params=array_fill(0,count($fields),"%$q%");}$sql.=' ORDER BY id DESC';$s=$db->prepare($sql);$s->execute($params);return $s->fetchAll();}

function admin_operations_controller_table(string $module): string {return ['staff'=>'users','refunds'=>'refunds','posts'=>'posts','reviews'=>'reviews','settings'=>'system_settings'][$module]??throw new InvalidArgumentException('Module không hợp lệ.');}

function admin_operations_controller_json(array $data, int $status = 200): never
{
    if (strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch'
        && preg_match('~(/admin/manage/[^/]+)/[^/]+$~', (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), $parts)) {
        if (!$data['ok']) form_remember_errors($data['errors'] ?? []);
        flash($data['ok'] ? 'success' : 'error', $data['message']);
        $editId = input_text($_POST, 'id');
        $edit = !$data['ok'] && ctype_digit($editId) && str_ends_with($parts[0], '/save') ? '?id=' . (int) $editId : '';
        redirect($parts[1] . $edit);
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
