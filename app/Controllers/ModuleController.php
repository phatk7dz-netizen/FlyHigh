<?php
declare(strict_types=1);

// Danh sách bảng và trường được phép sửa trong từng màn hình quản trị.

function admin_catalog_config(string $module): array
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
    return $configs[$module];
}

function admin_catalog_index(string $module): void
{
    role_middleware_handle('admin');
    $db = db_connection();
    $cfg = admin_catalog_form_config($db, $module);
    $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
    $limit = 20;
    if ($module === 'customers') {
        [$where, $params] = admin_catalog_customer_conditions();
        $customers = " FROM users u JOIN roles r ON r.id=u.role_id$where AND r.name='customer'";
        $count = $db->prepare('SELECT COUNT(*)' . $customers);
        $sql = 'SELECT u.*' . $customers . ' ORDER BY u.id DESC';
    } else {
        [$where, $params] = admin_catalog_conditions($cfg);
        $count = $db->prepare('SELECT COUNT(*) FROM ' . $cfg['table'] . $where);
        $sql = 'SELECT * FROM ' . $cfg['table'] . $where . ' ORDER BY id DESC';
        if ($module === 'tours') {
            [$tourWhere] = admin_catalog_conditions($cfg, 't.');
            $sql = 'SELECT t.*,c.name category_name,d.name destination_name FROM tours t LEFT JOIN categories c ON c.id=t.category_id LEFT JOIN destinations d ON d.id=t.destination_id'
                . $tourWhere . ' ORDER BY t.id DESC';
        }
    }
    $count->execute($params);
    $total = (int) $count->fetchColumn();
    $pages = max(1, (int) ceil($total / $limit));
    $page = min($page, $pages);
    $offset = ($page - 1) * $limit;
    $query = $db->prepare($sql . " LIMIT $limit OFFSET $offset");
    $query->execute($params);
    $rows = $query->fetchAll();
    $id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $detail = $id ? admin_catalog_find_record($module, $db, $cfg, $id) : null;
    $tourImages = [];
    if ($module === 'tours' && $detail) {
        $hasPrimaryImage = admin_catalog_has_column($db, 'tour_images', 'is_primary');
        $imageOrder = $hasPrimaryImage ? 'is_primary DESC, id' : 'id';
        $imageQuery = $db->prepare('SELECT * FROM tour_images WHERE tour_id = ? ORDER BY ' . $imageOrder);
        $imageQuery->execute([(int) $detail['id']]);
        $tourImages = $imageQuery->fetchAll();
    }
    $options = [];
    foreach (admin_catalog_reference_tables() as $type => $table) {
        foreach ($cfg['fields'] as $field) {
            if ($field[1] === $type) {
                $options[$type] = $db->query("SELECT id,name FROM $table ORDER BY name")->fetchAll();
                break;
            }
        }
    }
    $moduleKey = $module;
    $departureMinDate = $module === 'departures' && !$detail ? (string) $db->query('SELECT CURDATE()')->fetchColumn() : null;
    view('modules/admin', compact('cfg', 'rows', 'page', 'pages', 'total', 'detail', 'options', 'moduleKey', 'tourImages', 'departureMinDate'));
}

function admin_catalog_form_config(PDO $db, string $module): array
{
    $cfg = admin_catalog_config($module);
    if ($module === 'images' && !admin_catalog_has_column($db, 'tour_images', 'is_primary')) {
        unset($cfg['fields']['is_primary']);
    }
    return $cfg;
}

function admin_catalog_reference_tables(): array
{
    return ['category' => 'categories', 'destination' => 'destinations', 'tour' => 'tours'];
}

function admin_catalog_record(string $module): void
{
    role_middleware_handle('admin');
    $id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $row = $id ? admin_catalog_find_record($module, db_connection(), admin_catalog_config($module), $id) : null;
    if (!$row) {
        admin_catalog_json(['ok' => false, 'message' => 'Không tìm thấy bản ghi.'], 404);
    }
    admin_catalog_json(['ok' => true, 'record' => $row]);
}

function admin_catalog_find_record(string $module, PDO $db, array $cfg, int $id): ?array
{
    $sql = $module === 'customers'
        ? "SELECT u.id,u.full_name,u.email,u.phone,u.birth_date,u.gender,u.address,u.status FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND r.name='customer'"
        : 'SELECT * FROM '.$cfg['table'].' WHERE id=?';
    $query = $db->prepare($sql);
    $query->execute([$id]);
    return $query->fetch() ?: null;
}

function admin_catalog_save(string $module): void
{
    role_middleware_handle('admin');
    admin_catalog_csrf();
    $db = db_connection();
    $cfg = admin_catalog_form_config($db, $module);
    $id = filter_var($_POST['id'] ?? '0', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    $tourImageEditor = $module === 'images' && isset($_POST['tour_image_editor']);
    $tourEditPath = '/admin/tours?id=' . (int) input_text($_POST, 'tour_id');
    $returnPath = '/admin/' . $module;
    $uploadedImage = null;

    try {
        if ($id === false) {
            throw new InvalidArgumentException('Mã bản ghi không hợp lệ.');
        }
        $input = $_POST;
        if ($module === 'images') {
            $uploadedImage = admin_catalog_store_tour_image();
            if ($uploadedImage !== null) {
                $input['image_url'] = $uploadedImage;
            }
        }
        if ($id && !admin_catalog_find_record($module, $db, $cfg, $id)) {
            throw new RuntimeException('Không tìm thấy bản ghi.');
        }

        $data = admin_catalog_validate_fields($db, $cfg, $input);
        if (in_array($module, ['categories', 'destinations', 'tours'], true)
            && admin_catalog_has_column($db, $cfg['table'], 'slug')) {
            $data['slug'] = admin_catalog_slug($db, $cfg['table'], $data['name'], $id);
        }
        if ($module === 'customers') {
            $role = $db->query("SELECT id FROM roles WHERE name='customer'")->fetchColumn();
            if (!$role) {
                throw new RuntimeException('Thiếu role customer.');
            }
            $password = input_text($input, 'password', false);
            if (isset($input['password']) && !is_string($input['password'])) {
                throw new InvalidArgumentException('Mật khẩu không hợp lệ.');
            }
            if (!$id) {
                if ($password === '') {
                    throw new InvalidArgumentException('Mật khẩu ban đầu là bắt buộc.');
                }
                $data['role_id'] = (int) $role;
                $data['email_verified_at'] = null;
            }
            if ($password !== '') {
                if (($error = new_password_error($password)) !== null) {
                    throw new FormInputException('password', $error);
                }
                $data['password'] = password_hash($password, PASSWORD_ARGON2ID);
            }
        }

        if ($module === 'departures' && !$id && $data['departure_date'] < (string) $db->query('SELECT CURDATE()')->fetchColumn()) {
            throw new FormInputException('departure_date', 'Lịch mới phải khởi hành từ hôm nay trở đi.');
        }
        if ($module === 'departures' && $id) {
            $db->beginTransaction();
            $query = $db->prepare('SELECT tour_id, booked_seats FROM tour_departures WHERE id=? FOR UPDATE');
            $query->execute([$id]);
            $departure = $query->fetch();
            if (!$departure) {
                throw new InvalidArgumentException('Không tìm thấy lịch khởi hành.');
            }
            if ((int) $data['capacity'] < (int) $departure['booked_seats']) {
                throw new FormInputException('capacity', 'Sức chứa phải bằng hoặc lớn hơn số chỗ đã đặt.');
            }
            if ((int) $departure['booked_seats'] > 0 && $data['tour_id'] !== (int) $departure['tour_id']) {
                throw new FormInputException('tour_id', 'Lịch đã có khách đặt. Vui lòng giữ nguyên tour.');
            }
        }
        if ($module === 'itineraries') {
            $duration = $db->prepare('SELECT duration_days FROM tours WHERE id=?');
            $duration->execute([$data['tour_id']]);
            if ((int) $data['day_number'] > (int) $duration->fetchColumn()) {
                throw new FormInputException('day_number', 'Ngày trong lịch trình vượt quá số ngày của tour.');
            }
        }
        if ($module === 'images') {
            $id = admin_catalog_save_tour_image($db, $id, $data, $tourImageEditor);
            $uploadedImage = null;
        } else {
            $id = admin_catalog_write_record($db, $cfg['table'], $id, $data);
            if ($db->inTransaction()) $db->commit();
        }

        if (admin_catalog_wants_json()) {
            $row = admin_catalog_find_record($module, $db, $cfg, $id);
            admin_catalog_json(['ok' => true, 'message' => 'Đã lưu thành công.', 'record' => $row]);
        }
        flash('success', 'Đã lưu ' . $cfg['label'] . ' thành công.');
        if ($tourImageEditor) {
            $returnPath = $tourEditPath;
        }
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        if ($uploadedImage !== null) {
            unlink(__DIR__ . '/../../public' . $uploadedImage);
        }
        $message = $error->getMessage();
        $field = $error instanceof FormInputException ? $error->field : null;
        if ($error instanceof PDOException && $error->getCode() === '23000') {
            $message = 'Dữ liệu trùng hoặc đang được sử dụng.';
            $field = match ($module) {
                'categories', 'destinations', 'tours' => 'name',
                'customers' => 'email',
                default => null,
            };
        }
        $errors = $field !== null ? [$field => $message] : [];
        if (admin_catalog_wants_json()) {
            admin_catalog_json(['ok' => false, 'message' => $message, 'errors' => $errors], 422);
        }
        form_remember_errors($errors);
        flash('error', $message);
        if ($tourImageEditor) {
            $returnPath = $tourEditPath . '&image_id=' . (int) $id;
        } elseif ($id) {
            $returnPath .= '?id=' . $id;
        }
    }
    redirect($returnPath);
}

function admin_catalog_text_limit(string $table, string $field, string $type): ?int
{
    return match ($field) {
        'name' => $table === 'tours' ? 255 : 150,
        'title' => 200,
        'full_name' => 100,
        'email' => 190,
        'phone' => 10,
        'image', 'image_url', 'address' => 255,
        default => $type === 'textarea' ? 12000 : null,
    };
}

function admin_catalog_integer_max(string $field): int
{
    return $field === 'capacity' ? 4294967295 : 65535;
}

function admin_catalog_validate_fields(PDO $db, array $cfg, array $input): array
{
    $data = [];
    $referenceTables = admin_catalog_reference_tables();
    $statuses = [
        'tour_status' => ['active', 'inactive', 'draft'],
        'departure_status' => ['open', 'full', 'cancelled', 'completed'],
        'user_status' => ['active', 'inactive'],
    ];

    foreach ($cfg['fields'] as $key => $field) {
        [$label, $type, $required] = $field;
        if (array_key_exists($key, $input) && !is_string($input[$key])) {
            throw new FormInputException($key, $label . ' không hợp lệ.');
        }
        if ($type === 'checkbox') {
            if (isset($input[$key]) && $input[$key] !== '1') {
                throw new FormInputException($key, $label . ' không hợp lệ.');
            }
            $data[$key] = isset($input[$key]) ? 1 : 0;
            continue;
        }
        $value = input_text($input, $key, !in_array($key, ['email', 'phone'], true));
        if ($value === '') {
            if ($required) {
                throw new FormInputException($key, $label . ' là bắt buộc.');
            }
            $data[$key] = null;
            continue;
        }
        $limit = admin_catalog_text_limit($cfg['table'], $key, $type);
        if ($limit !== null && !text_fits($value, $limit)) {
            throw new FormInputException($key, $label . ' vượt quá ' . $limit . ' ký tự hoặc chứa ký tự không hợp lệ.');
        }
        if ($type === 'number' && (!ctype_digit($value) || (int) $value < 1 || (int) $value > admin_catalog_integer_max($key))) {
            throw new FormInputException($key, $label . ' phải là số nguyên từ 1 đến ' . admin_catalog_integer_max($key) . '.');
        }
        if ($type === 'decimal' && (!preg_match('/\A\d{1,10}(?:\.\d{1,2})?\z/', $value) || (float) $value <= 0)) {
            throw new FormInputException($key, $label . ' phải lớn hơn 0, tối đa 9.999.999.999,99 và có tối đa 2 chữ số thập phân.');
        }
        if ($type === 'email' && !valid_email($value)) {
            throw new FormInputException($key, 'Email không hợp lệ.');
        }
        if (isset($referenceTables[$type])) {
            if (filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                throw new FormInputException($key, $label . ' không hợp lệ.');
            }
            $table = $referenceTables[$type];
            $query = $db->prepare("SELECT 1 FROM $table WHERE id=?");
            $query->execute([(int) $value]);
            if (!$query->fetchColumn()) {
                throw new FormInputException($key, $label . ' không tồn tại.');
            }
            $value = (int) $value;
        }
        if ($type === 'date' && (!valid_iso_date($value) || ($key === 'birth_date' && $value > date('Y-m-d')))) {
            throw new FormInputException($key, $label . ' không hợp lệ.');
        }
        if ($key === 'return_date' && !empty($input['departure_date']) && $value < $input['departure_date']) {
            throw new FormInputException($key, 'Ngày về phải sau ngày khởi hành.');
        }
        if ($key === 'image' && !valid_http_url($value)) {
            throw new FormInputException($key, 'Đường dẫn ảnh không hợp lệ.');
        }
        if ($key === 'phone' && !valid_phone($value)) {
            throw new FormInputException($key, 'Số điện thoại phải có 10 chữ số, bắt đầu bằng 03, 05, 07, 08 hoặc 09.');
        }
        if ($key === 'full_name' && !valid_person_name($value)) {
            throw new FormInputException($key, 'Họ tên cần từ 2 đến 100 ký tự, gồm chữ cái, dấu cách hoặc gạch nối.');
        }
        if ($key === 'name' && $cfg['table'] === 'tours' && !preg_match('/\A.{5,}\z/us', $value)) {
            throw new FormInputException($key, 'Tên tour cần từ 5 đến 255 ký tự.');
        }
        if ($key === 'address' && !preg_match('/\A.{5,}\z/us', $value)) {
            throw new FormInputException($key, 'Địa chỉ cần từ 5 đến 255 ký tự.');
        }
        if ($key === 'gender' && !in_array($value, ['male', 'female', 'other'], true)) {
            throw new FormInputException($key, 'Giới tính không hợp lệ.');
        }
        if (isset($statuses[$type]) && !in_array($value, $statuses[$type], true)) {
            throw new FormInputException($key, 'Trạng thái không hợp lệ.');
        }
        $data[$key] = $value;
    }
    return $data;
}

function admin_catalog_write_record(PDO $db, string $table, int $id, array $data): int
{
    // Tên bảng và cột lấy từ danh mục khai báo ở đầu file. Giá trị do người dùng nhập đi qua PDO.
    $columns = array_keys($data);
    $values = array_values($data);
    if ($id) {
        $assignments = [];
        foreach ($columns as $column) {
            $assignments[] = $column . '=?';
        }
        $values[] = $id;
        $sql = "UPDATE $table SET " . implode(',', $assignments) . ' WHERE id=?';
        $db->prepare($sql)->execute($values);
        return $id;
    }

    $fields = implode(',', $columns);
    $placeholders = implode(',', array_fill(0, count($columns), '?'));
    $db->prepare("INSERT INTO $table ($fields) VALUES ($placeholders)")->execute($values);
    return (int) $db->lastInsertId();
}

function admin_catalog_save_tour_image(PDO $db, int $id, array $data, bool $sameTourOnly): int
{
    $imageUrl = client_image_url($data['image_url']);
    if ($imageUrl === null) {
        throw new FormInputException('image_url', 'Hãy tải ảnh lên hoặc nhập đường dẫn ảnh HTTPS hợp lệ.');
    }
    $oldImage = null;
    if ($id) {
        $query = $db->prepare('SELECT * FROM tour_images WHERE id=?');
        $query->execute([$id]);
        $oldImage = $query->fetch();
    }
    $tourId = (int) $data['tour_id'];
    $tourIds = array_unique(array_filter([(int) ($oldImage['tour_id'] ?? 0), $tourId]));
    sort($tourIds);

    // Khóa các tour theo thứ tự ID trước khi đổi ảnh đại diện.
    $db->beginTransaction();
    $lock = $db->prepare('SELECT id FROM tours WHERE id=? FOR UPDATE');
    foreach ($tourIds as $lockedTourId) {
        $lock->execute([$lockedTourId]);
    }
    if ($id) {
        $currentImage = $db->prepare('SELECT * FROM tour_images WHERE id=? FOR UPDATE');
        $currentImage->execute([$id]);
        $current = $currentImage->fetch();
        if (!$oldImage || !$current || (int) $current['tour_id'] !== (int) $oldImage['tour_id']) {
            throw new DomainException('Ảnh đã thay đổi. Hãy tải lại trang và thử lại.');
        }
        $oldImage = $current;
        if ($sameTourOnly) {
            if ((int) $oldImage['tour_id'] !== $tourId) {
                throw new DomainException('Ảnh này không thuộc tour đang sửa.');
            }
            if (isset($data['is_primary'])) {
                $data['is_primary'] = (int) $oldImage['is_primary'];
            }
        }
    }

    $images = $db->prepare('SELECT id, image_url FROM tour_images WHERE tour_id=?');
    $images->execute([$tourId]);
    $tourImages = $images->fetchAll();
    $addsImage = !$oldImage || (int) $oldImage['tour_id'] !== $tourId;
    if ($addsImage && count($tourImages) >= TOUR_IMAGE_LIMIT) {
        throw new DomainException('Tour đã có đủ ' . TOUR_IMAGE_LIMIT . ' ảnh. Hãy sửa một ảnh hiện có.');
    }
    if ($addsImage || client_image_url($oldImage['image_url']) !== $imageUrl) {
        foreach ($tourImages as $image) {
            if ((int) $image['id'] !== $id && client_image_url($image['image_url']) === $imageUrl) {
                throw new FormInputException('image_url', 'Ảnh này đã có trong tour.');
            }
        }
    }

    $id = admin_catalog_write_record($db, 'tour_images', $id, $data);
    if (!isset($data['is_primary'])) {
        $db->commit();
        return $id;
    }
    if ((int) ($data['is_primary'] ?? 0) === 1) {
        $db->prepare('UPDATE tour_images SET is_primary=0 WHERE tour_id=? AND id<>?')->execute([$tourId, $id]);
    }
    $primary = $db->prepare('SELECT id FROM tour_images WHERE tour_id=? AND is_primary=1 LIMIT 1');
    $primary->execute([$tourId]);
    if (!$primary->fetchColumn()) {
        $db->prepare('UPDATE tour_images SET is_primary=1 WHERE id=?')->execute([$id]);
    }
    if ($oldImage && (int) $oldImage['tour_id'] !== $tourId && (int) $oldImage['is_primary'] === 1) {
        $next = $db->prepare('SELECT id FROM tour_images WHERE tour_id=? ORDER BY is_primary DESC,id LIMIT 1');
        $next->execute([(int) $oldImage['tour_id']]);
        $nextId = $next->fetchColumn();
        if (!$nextId) {
            throw new DomainException('Mỗi tour cần có ít nhất một ảnh đại diện.');
        }
        $db->prepare('UPDATE tour_images SET is_primary=1 WHERE id=?')->execute([(int) $nextId]);
    }
    $db->commit();
    return $id;
}

function admin_catalog_delete(string $module): void
{
    role_middleware_handle('admin');
    admin_catalog_csrf();
    $cfg = admin_catalog_config($module);
    $id = filter_var(input_text($_POST, 'id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $db = db_connection();
    try {
        if (!$id) {
            throw new InvalidArgumentException('Mã bản ghi không hợp lệ.');
        }
        if ($module === 'images') {
            admin_catalog_delete_tour_image($db, $id);
        } elseif ($module === 'customers') {
            $query = $db->prepare("UPDATE users u JOIN roles r ON r.id=u.role_id SET u.status='inactive' WHERE u.id=? AND r.name='customer'");
            $query->execute([$id]);
        } else {
            $query = $db->prepare('DELETE FROM ' . $cfg['table'] . ' WHERE id=?');
            $query->execute([$id]);
            if (!$query->rowCount()) {
                throw new RuntimeException('Không tìm thấy bản ghi.');
            }
        }
        if (admin_catalog_wants_json()) {
            admin_catalog_json(['ok' => true, 'message' => 'Đã xóa bản ghi.', 'id' => $id]);
        }
        flash('success', 'Đã xóa bản ghi.');
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $message = $error->getMessage();
        if ($error instanceof PDOException && $error->getCode() === '23000') {
            $message = 'Không thể xóa vì dữ liệu đang được bản ghi khác tham chiếu.';
        }
        if (admin_catalog_wants_json()) {
            admin_catalog_json(['ok' => false, 'message' => $message], 422);
        }
        flash('error', $message);
    }
    redirect('/admin/' . $module);
}

function admin_catalog_delete_tour_image(PDO $db, int $id): void
{
    $db->beginTransaction();
    $query = $db->prepare('SELECT tour_id,is_primary FROM tour_images WHERE id=? FOR UPDATE');
    $query->execute([$id]);
    $image = $query->fetch();
    if (!$image) {
        throw new RuntimeException('Image record not found.');
    }
    $tourId = (int) $image['tour_id'];
    $lock = $db->prepare('SELECT id FROM tours WHERE id=? FOR UPDATE');
    $lock->execute([$tourId]);
    if ((int) $image['is_primary'] === 1) {
        $next = $db->prepare('SELECT id FROM tour_images WHERE tour_id=? AND id<>? ORDER BY id LIMIT 1');
        $next->execute([$tourId, $id]);
        $nextId = $next->fetchColumn();
        if (!$nextId) {
            throw new DomainException('Each tour must keep at least one image.');
        }
        $db->prepare('UPDATE tour_images SET is_primary=1 WHERE id=?')->execute([(int) $nextId]);
    }
    $db->prepare('DELETE FROM tour_images WHERE id=?')->execute([$id]);
    $db->commit();
}

function admin_catalog_conditions(array $cfg, string $prefix = ''): array
{
    $parts = [];
    $params = [];
    $search = search_text();
    if ($search !== '' && $cfg['search']) {
        $searchParts = [];
        foreach ($cfg['search'] as $field) {
            $searchParts[] = $prefix . $field . ' LIKE ?';
            $params[] = "%$search%";
        }
        $parts[] = '(' . implode(' OR ', $searchParts) . ')';
    }
    foreach ($cfg['filter'] ?? [] as $field) {
        $value = input_text($_GET, $field);
        if ($value !== '') {
            $parts[] = $prefix . $field . '=?';
            $params[] = $value;
        }
    }
    return [$parts ? ' WHERE ' . implode(' AND ', $parts) : '', $params];
}

function admin_catalog_customer_conditions(): array
{
    $parts = ['1=1'];
    $params = [];
    $search = search_text();
    if ($search !== '') {
        $parts[] = '(u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
        $params = array_fill(0, 3, "%$search%");
    }
    $status = input_text($_GET, 'status', false);
    if ($status !== '') {
        $parts[] = 'u.status=?';
        $params[] = $status;
    }
    return [' WHERE ' . implode(' AND ', $parts), $params];
}

function admin_catalog_store_tour_image(): ?string
{
    $file = $_FILES['image_file'] ?? null;
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $temporaryPath = $file['tmp_name'] ?? null;
    $size = $file['size'] ?? null;
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($temporaryPath) || !is_uploaded_file($temporaryPath)
        || !is_int($size) || $size < 1 || $size > 5 * 1024 * 1024) {
        throw new FormInputException('image_file', 'Ảnh tải lên không hợp lệ hoặc vượt quá 5 MB.');
    }

    $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($fileInfo, $temporaryPath);
    finfo_close($fileInfo);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $originalName = $file['name'] ?? '';
    $extension = is_string($originalName) ? strtolower(pathinfo($originalName, PATHINFO_EXTENSION)) : '';
    if ($extension === 'jpeg') $extension = 'jpg';
    if (!isset($extensions[$mime]) || $extension !== $extensions[$mime] || @getimagesize($temporaryPath) === false) {
        throw new FormInputException('image_file', 'Chọn ảnh JPG, JPEG, PNG hoặc WEBP có phần mở rộng khớp định dạng thực.');
    }
    $directory = __DIR__ . '/../../public/uploads/tours';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Không tạo được thư mục lưu ảnh tour.');
    }
    $name = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($temporaryPath, $directory . '/' . $name)) {
        throw new RuntimeException('Không lưu được ảnh đã tải lên.');
    }
    return '/uploads/tours/' . $name;
}

function admin_catalog_has_column(PDO $db, string $table, string $column): bool
{
    $query = $db->query("SHOW COLUMNS FROM $table");
    return in_array($column, $query->fetchAll(PDO::FETCH_COLUMN), true);
}

function admin_catalog_slug(PDO $db, string $table, string $name, int $id): string
{
    $ascii = strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name) ?: $name);
    $base = trim((string) preg_replace('/[^a-z0-9]+/', '-', $ascii), '-') ?: 'danh-muc';
    $base = rtrim(substr($base, 205), '-') ?: 'danh-muc';
    $slug = $base;
    $suffix = 2;
    $query = $db->prepare("SELECT 1 FROM $table WHERE slug=? AND id<>? LIMIT 1");
    while (true) {
        $query->execute([$slug, $id]);
        if (!$query->fetchColumn()) {
            return $slug;
        }
        $slug = $base . '-' . $suffix;
        $suffix++;
    }
}

function admin_catalog_csrf(): void
{
    if (csrf_is_valid()) {
        verify_scalar_form();
        return;
    }
    if (admin_catalog_wants_json()) {
        admin_catalog_json(['ok' => false, 'message' => 'Phiên bảo mật hết hạn. Tải lại trang rồi thử lại.'], 403);
    }
    verify_csrf();
}

function admin_catalog_wants_json(): bool
{
    return strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'fetch';
}

function admin_catalog_json(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
