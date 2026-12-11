<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/CancellationPolicy.php';

final class AdminCancellationPolicyController
{
    private const PATH = '/admin/manage/policies';

    public function index(): void
    {
        RoleMiddleware::handle('admin');
        $model = new CancellationPolicy(Database::connection());
        $rows = $model->all();
        $editId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $requests = $model->pendingPaidRequests();
        foreach ($requests as &$request) {
            $request['matched_policy'] = $request['departure_passed']
                ? null
                : CancellationPolicy::applicable($rows, (int) $request['days_at_request'], true);
        }
        unset($request);
        view('admin/cancellation-policies', [
            'rows' => $rows,
            'detail' => $editId ? $model->find($editId) : null,
            'requests' => $requests,
            'submitted' => $_SESSION['_cancellation_policy_input'] ?? [],
        ]);
        unset($_SESSION['_cancellation_policy_input']);
    }

    public function save(): void
    {
        RoleMiddleware::handle('admin');
        verify_csrf();
        $fields = [];
        foreach (['days_before','refund_percent','applies_to','status','description'] as $field) {
            $fields[$field] = input_text($_POST, $field);
        }
        $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $days = filter_var($fields['days_before'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
        $scope = $fields['applies_to'] ?: 'paid';
        $status = $fields['status'] ?: 'inactive';
        $percent = $scope === 'unpaid' ? '0' : str_replace(',', '.', $fields['refund_percent']);
        try {
            if ($id === false || $days === false || !in_array($scope, ['unpaid', 'paid'], true)
                || !in_array($status, ['active', 'inactive'], true) || !preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D', $percent)
                || (float) $percent > 100 || !text_fits($fields['description'], 500)) {
                throw new DomainException('Nhập số ngày không âm, tỷ lệ hoàn từ 0 đến 100% và ghi chú tối đa 500 ký tự.');
            }
            $savedId = (new CancellationPolicy(Database::connection()))->save($id, $days, $percent, $scope, $status, $fields['description']);
            $this->respond(true, $status === 'active' ? 'Đã lưu và áp dụng chính sách.' : 'Đã lưu chính sách chưa áp dụng.', $savedId);
        } catch (Throwable $error) {
            if (!$this->wantsJson()) $_SESSION['_cancellation_policy_input'] = $fields;
            $this->respond(false, $error instanceof PDOException ? 'Không thể lưu chính sách.' : $error->getMessage(), $id ?: null);
        }
    }

    public function state(): void
    {
        RoleMiddleware::handle('admin');
        verify_csrf();
        $id = $this->policyId();
        $status = input_text($_POST, 'state');
        if (!in_array($status, ['active', 'inactive'], true)) $this->respond(false, 'Trạng thái không hợp lệ.');
        try {
            (new CancellationPolicy(Database::connection()))->setState($id, $status);
            $this->respond(true, $status === 'active' ? 'Đã áp dụng chính sách.' : 'Đã ngừng áp dụng chính sách.', $id);
        } catch (Throwable $error) {
            $this->respond(false, $error instanceof PDOException ? 'Không thể cập nhật chính sách.' : $error->getMessage());
        }
    }

    public function delete(): void
    {
        RoleMiddleware::handle('admin');
        verify_csrf();
        try {
            (new CancellationPolicy(Database::connection()))->deleteDraft($this->policyId());
            $this->respond(true, 'Đã xóa chính sách.');
        } catch (Throwable $error) {
            $this->respond(false, $error instanceof PDOException ? 'Chính sách này đã được sử dụng. Hãy giữ lại ở trạng thái ngừng áp dụng.' : $error->getMessage());
        }
    }

    private function policyId(): int
    {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) $this->respond(false, 'Không tìm thấy chính sách.');
        return $id;
    }

    private function wantsJson(): bool
    {
        return strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'fetch';
    }

    private function respond(bool $ok, string $message, ?int $id = null): never
    {
        if ($this->wantsJson()) {
            http_response_code($ok ? 200 : 422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => $ok, 'message' => $message, 'id' => $id], JSON_UNESCAPED_UNICODE);
            exit;
        }
        flash($ok ? 'success' : 'error', $message);
        redirect(self::PATH . (!$ok && $id ? '?id=' . $id . '#policy-form' : ''));
    }
}
