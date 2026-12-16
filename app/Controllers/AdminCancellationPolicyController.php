<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/CancellationPolicy.php';

const ADMIN_CANCELLATION_POLICY_CONTROLLER_PATH = '/admin/manage/policies';

function admin_cancellation_policy_controller_index(): void
{
    role_middleware_handle('admin');
    $db = db_connection();
    $rows = cancellation_policy_all($db);
    $editId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $requests = cancellation_policy_pending_paid_requests($db);
    foreach ($requests as &$request) {
        $request['matched_policy'] = $request['departure_passed']
            ? null
            : cancellation_policy_applicable($rows, (int) $request['days_at_request'], true);
    }
    unset($request);
    view('admin/cancellation-policies', [
        'rows' => $rows,
        'detail' => $editId ? cancellation_policy_find($db, $editId) : null,
        'requests' => $requests,
        'submitted' => $_SESSION['_cancellation_policy_input'] ?? [],
    ]);
    unset($_SESSION['_cancellation_policy_input']);
}

function admin_cancellation_policy_controller_save(): void
{
    role_middleware_handle('admin');
    verify_csrf();
    $fields = [];
    $invalidField = false;
    foreach (['days_before','refund_percent','applies_to','status','description'] as $field) {
        $invalidField = $invalidField || (isset($_POST[$field]) && !is_string($_POST[$field]));
        $fields[$field] = input_text($_POST, $field);
    }
    $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    $days = filter_var($fields['days_before'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
    $scope = $fields['applies_to'] ?: 'paid';
    $status = $fields['status'] ?: 'inactive';
    $percent = $scope === 'unpaid' ? '0' : str_replace(',', '.', $fields['refund_percent']);
    try {
        if ($invalidField || $id === false) throw new DomainException('Thông tin chính sách không hợp lệ.');
        if ($days === false) throw new FormInputException('days_before', 'Số ngày phải là số nguyên không âm.');
        if (!in_array($scope, ['unpaid', 'paid'], true)) throw new FormInputException('applies_to', 'Chọn nhóm đơn hợp lệ.');
        if (!in_array($status, ['active', 'inactive'], true)) throw new FormInputException('status', 'Chọn trạng thái hợp lệ.');
        if (!preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D', $percent) || (float) $percent > 100) {
            throw new FormInputException('refund_percent', 'Nhập tỷ lệ hoàn từ 0 đến 100%, tối đa hai chữ số thập phân.');
        }
        if (!text_fits($fields['description'], 500)) throw new FormInputException('description', 'Ghi chú tối đa 500 ký tự.');
        $savedId = cancellation_policy_save(db_connection(), $id, $days, $percent, $scope, $status, $fields['description']);
        admin_cancellation_policy_controller_respond(true, $status === 'active' ? 'Đã lưu và áp dụng chính sách.' : 'Đã lưu chính sách chưa áp dụng.', $savedId);
    } catch (Throwable $error) {
        if (!admin_cancellation_policy_controller_wants_json()) {
            $_SESSION['_cancellation_policy_input'] = $fields;
            if ($error instanceof FormInputException) form_remember_errors([$error->field => $error->getMessage()]);
        }
        admin_cancellation_policy_controller_respond(false, $error instanceof PDOException ? 'Không thể lưu chính sách.' : $error->getMessage(), $id ?: null);
    }
}

function admin_cancellation_policy_controller_state(): void
{
    role_middleware_handle('admin');
    verify_csrf();
    $id = admin_cancellation_policy_controller_policy_id();
    $status = input_text($_POST, 'state');
    if (!in_array($status, ['active', 'inactive'], true)) admin_cancellation_policy_controller_respond(false, 'Trạng thái không hợp lệ.');
    try {
        cancellation_policy_set_state(db_connection(), $id, $status);
        admin_cancellation_policy_controller_respond(true, $status === 'active' ? 'Đã áp dụng chính sách.' : 'Đã ngừng áp dụng chính sách.', $id);
    } catch (Throwable $error) {
        admin_cancellation_policy_controller_respond(false, $error instanceof PDOException ? 'Không thể cập nhật chính sách.' : $error->getMessage());
    }
}

function admin_cancellation_policy_controller_delete(): void
{
    role_middleware_handle('admin');
    verify_csrf();
    try {
        cancellation_policy_delete_draft(db_connection(), admin_cancellation_policy_controller_policy_id());
        admin_cancellation_policy_controller_respond(true, 'Đã xóa chính sách.');
    } catch (Throwable $error) {
        admin_cancellation_policy_controller_respond(false, $error instanceof PDOException ? 'Chính sách này đã được sử dụng. Hãy giữ lại ở trạng thái ngừng áp dụng.' : $error->getMessage());
    }
}

function admin_cancellation_policy_controller_policy_id(): int
{
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$id) admin_cancellation_policy_controller_respond(false, 'Không tìm thấy chính sách.');
    return $id;
}

function admin_cancellation_policy_controller_wants_json(): bool
{
    return strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'fetch';
}

function admin_cancellation_policy_controller_respond(bool $ok, string $message, ?int $id = null): never
{
    if (admin_cancellation_policy_controller_wants_json()) {
        http_response_code($ok ? 200 : 422);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => $ok, 'message' => $message, 'id' => $id], JSON_UNESCAPED_UNICODE);
        exit;
    }
    flash($ok ? 'success' : 'error', $message);
    redirect(ADMIN_CANCELLATION_POLICY_CONTROLLER_PATH . (!$ok && $id ? '?id=' . $id . '#policy-form' : ''));
}
