<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/BaseModel.php';
require_once __DIR__ . '/../Models/StaffOperations.php';
require_once __DIR__ . '/../Helpers/staff_helpers.php';

final class StaffOperationsController
{
    private function id(string $rawId): int
    {
        $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? 0 : (int) $id;
    }

    private function search(): string
    {
        $search = trim((string) ($_GET['q'] ?? ''));
        return function_exists('mb_substr') ? mb_substr($search, 0, 120, 'UTF-8') : substr($search, 0, 120);
    }

    private function page(): int
    {
        return filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
    }

    private function records(string $title, string $description, string $activePage, string $basePath, array $fields, array $result, string $emptyText, string $status = '', array $statuses = [], bool $dateFilters = false, string $dateFrom = '', string $dateTo = ''): void
    {
        view('staff/records', [
            'title' => $title,
            'description' => $description,
            'activePage' => $activePage,
            'basePath' => $basePath,
            'fields' => $fields,
            'rows' => $result['items'],
            'total' => $result['total'],
            'page' => $result['page'],
            'pages' => $result['pages'],
            'search' => $this->search(),
            'status' => $status,
            'statuses' => $statuses,
            'dateFilters' => $dateFilters,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'emptyText' => $emptyText,
        ]);
    }

    private function listPage(string $title, string $description, string $activePage, string $basePath, array $fields, callable $fetch, ?callable $statusFetcher, string $emptyText, bool $dateFilters = false): void
    {
        StaffMiddleware::handle();
        try {
            $model = new StaffOperations(Database::connection());
            $statuses = $statusFetcher ? $statusFetcher($model) : [];
            $requestedStatus = trim((string) ($_GET['status'] ?? ''));
            $status = in_array($requestedStatus, $statuses, true) ? $requestedStatus : '';
            $dateFrom = $dateFilters ? $this->validDate((string) ($_GET['date_from'] ?? '')) : '';
            $dateTo = $dateFilters ? $this->validDate((string) ($_GET['date_to'] ?? '')) : '';
            if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) { $dateFrom = ''; $dateTo = ''; flash('error', 'Khoảng ngày không hợp lệ; đã bỏ qua bộ lọc ngày.'); }
            $result = $fetch($model, $this->search(), $status, $dateFrom, $dateTo, $this->page());
            $result['page'] = min(max(1, $result['page']), max(1, $result['pages']));
            $this->records($title, $description, $activePage, $basePath, $fields, $result, $emptyText, $status, $statuses, $dateFilters, $dateFrom, $dateTo);
        } catch (Throwable $exception) {
            $this->showDatabaseError($exception);
        }
    }

    private function validDate(string $date): string
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) return '';
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed && $parsed->format('Y-m-d') === $date ? $date : '';
    }

    public function transactions(): void
    {
        $this->transactionList(false);
    }

    public function noMoneyTransactions(): void
    {
        $this->transactionList(true);
    }

    private function transactionList(bool $noMoney): void
    {
        $this->listPage(
            $noMoney ? 'Giao dịch chưa ghi nhận tiền' : 'Giao dịch thanh toán',
            $noMoney ? 'Các giao dịch đang chờ nhưng chưa có số tiền nhận được hợp lệ.' : 'Đối chiếu khoản thanh toán với booking và chứng từ giao dịch.',
            $noMoney ? 'no-money' : 'transactions',
            $noMoney ? '/staff/transactions/no-money' : '/staff/transactions',
            [
                ['label' => 'Mã GD', 'key' => 'transaction_id'], ['label' => 'Mã booking', 'key' => 'booking_code'],
                ['label' => 'Khách hàng', 'key' => 'customer_name'], ['label' => 'Tour', 'key' => 'tour_name'],
                ['label' => 'Dự kiến', 'key' => 'expected_amount', 'format' => 'money'],
                ['label' => 'Đã nhận', 'key' => 'received_amount', 'format' => 'money'],
                ['label' => 'Trạng thái', 'key' => 'transaction_status', 'format' => 'status'],
                ['label' => 'Gửi lúc', 'key' => 'submitted_at', 'format' => 'datetime'],
            ],
            fn(StaffOperations $model, string $search, string $status, string $from, string $to, int $page) => $model->transactions($search, $status, $noMoney, $page),
            fn(StaffOperations $model) => array_values(array_unique(array_merge(['pending', 'verified', 'failed'], $model->transactionStatuses()))),
            $noMoney ? 'Không có giao dịch nào đang chờ xác minh số tiền.' : 'Chưa có giao dịch thanh toán.',
        );
    }

    public function showTransaction(string $rawId): void
    {
        $this->showDetail($rawId, 'transactions', fn(StaffOperations $model, int $id) => $model->findTransaction($id), 'staff/transaction');
    }

    public function confirmTransaction(string $rawId): void
    {
        $user = StaffMiddleware::handle();
        verify_csrf();
        $id = $this->id($rawId);
        if ($id === 0) { $this->notFound(); return; }
        try {
            $result = (new StaffOperations(Database::connection()))->confirmTransaction(
                $id, (int) $user['id'], (string) ($_POST['received_amount'] ?? ''),
                (string) ($_POST['transaction_reference'] ?? ''), (string) ($_POST['note'] ?? '')
            );
            $messages = [
                'verified' => ['success', 'Đã xác minh giao dịch và đồng bộ trạng thái thanh toán.'],
                'not_found' => ['error', 'Không tìm thấy giao dịch.'],
                'not_pending' => ['error', 'Giao dịch này đã được xử lý; không thể xác nhận lần nữa.'],
                'booking_closed' => ['error', 'Booking đã đóng/hủy; không thể xác nhận thêm thanh toán.'],
                'duplicate_reference' => ['error', 'Mã tham chiếu này đã được dùng cho giao dịch khác.'],
                'amount_mismatch' => ['error', 'Số tiền vượt quá số dư còn phải thu của khoản thanh toán.'],
            ];
            [$type, $message] = $messages[$result] ?? ['error', 'Không thể xác minh giao dịch.'];
            flash($type, $message);
        } catch (Throwable $exception) {
            $this->reportException($exception, 'Không thể xác minh giao dịch.');
        }
        redirect('/staff/transactions/' . $id);
    }

    public function markNoFunds(string $rawId): void
    {
        $user = StaffMiddleware::handle();
        verify_csrf();
        $id = $this->id($rawId);
        if ($id === 0) { $this->notFound(); return; }
        try {
            $result = (new StaffOperations(Database::connection()))->markTransactionNoFunds($id, (int) $user['id'], (string) ($_POST['reason'] ?? ''));
            $messages = [
                'failed' => ['success', 'Đã ghi nhận giao dịch không nhận được tiền; không cập nhật booking thành đã trả.'],
                'not_found' => ['error', 'Không tìm thấy giao dịch.'],
                'not_pending' => ['error', 'Giao dịch không còn ở trạng thái chờ xử lý.'],
            ];
            [$type, $message] = $messages[$result] ?? ['error', 'Không thể xử lý giao dịch.'];
            flash($type, $message);
        } catch (Throwable $exception) {
            $this->reportException($exception, 'Không thể ghi nhận kết quả giao dịch.');
        }
        redirect('/staff/transactions/' . $id);
    }

    public function cancellations(): void
    {
        $this->listPage(
            'Yêu cầu hủy tour', 'Kiểm tra yêu cầu, trạng thái booking và chính sách trước khi quyết định.',
            'cancellations', '/staff/cancellations', [
                ['label' => 'Mã yêu cầu', 'key' => 'cancellation_id'], ['label' => 'Mã booking', 'key' => 'booking_code'],
                ['label' => 'Khách hàng', 'key' => 'customer_name'], ['label' => 'Tour', 'key' => 'tour_name'],
                ['label' => 'Khởi hành', 'key' => 'departure_date', 'format' => 'date'],
                ['label' => 'Lý do', 'key' => 'reason'], ['label' => 'Ngày gửi', 'key' => 'created_at', 'format' => 'datetime'],
                ['label' => 'Trạng thái', 'key' => 'status', 'format' => 'status'],
            ],
            fn(StaffOperations $model, string $search, string $status, string $from, string $to, int $page) => $model->cancellations($search, $status, $page),
            fn(StaffOperations $model) => array_values(array_unique(array_merge(['pending', 'approved', 'rejected'], $model->cancellationStatuses()))),
            'Chưa có yêu cầu hủy tour.'
        );
    }

    public function showCancellation(string $rawId): void
    {
        $this->showDetail($rawId, 'cancellations', fn(StaffOperations $model, int $id) => $model->findCancellation($id), 'staff/cancellation');
    }

    public function approveCancellation(string $rawId): void
    {
        $user = StaffMiddleware::handle();
        verify_csrf();
        $id = $this->id($rawId);
        if ($id === 0) { $this->notFound(); return; }
        try {
            $result = (new StaffOperations(Database::connection()))->approveCancellation($id, (int) $user['id'], (string) ($_POST['note'] ?? ''));
            $messages = [
                'approved' => ['success', $result['refund_id'] ? 'Đã duyệt yêu cầu hủy và tạo đề xuất hoàn tiền chờ xử lý.' : 'Đã duyệt yêu cầu hủy theo chính sách; không phát sinh khoản hoàn dương.'],
                'not_found' => ['error', 'Không tìm thấy yêu cầu hủy.'],
                'not_pending' => ['error', 'Yêu cầu hủy đã được xử lý.'],
                'booking_missing' => ['error', 'Không tìm thấy booking liên quan.'],
                'booking_closed' => ['error', 'Booking đã hủy hoặc xử lý xong.'],
                'refund_exists' => ['error', 'Đã có đề xuất hoàn tiền cho yêu cầu này.'],
                'policy_blocked' => ['error', $result['reason'] ?? 'Không đủ điều kiện theo chính sách.'],
            ];
            [$type, $message] = $messages[$result['result']] ?? ['error', 'Không thể duyệt yêu cầu hủy.'];
            flash($type, $message);
        } catch (Throwable $exception) {
            $this->reportException($exception, 'Không thể duyệt yêu cầu hủy.');
        }
        redirect('/staff/cancellations/' . $id);
    }

    public function rejectCancellation(string $rawId): void
    {
        $user = StaffMiddleware::handle();
        verify_csrf();
        $id = $this->id($rawId);
        if ($id === 0) { $this->notFound(); return; }
        try {
            $result = (new StaffOperations(Database::connection()))->rejectCancellation($id, (int) $user['id'], (string) ($_POST['reason'] ?? ''));
            $messages = ['rejected' => 'Đã từ chối yêu cầu hủy.', 'not_found' => 'Không tìm thấy yêu cầu hủy.', 'not_pending' => 'Yêu cầu hủy đã được xử lý.'];
            flash($result === 'rejected' ? 'success' : 'error', $messages[$result] ?? 'Không thể xử lý yêu cầu.');
        } catch (Throwable $exception) { $this->reportException($exception, 'Không thể từ chối yêu cầu hủy.'); }
        redirect('/staff/cancellations/' . $id);
    }

    public function refunds(): void
    {
        $this->listPage(
            'Đề xuất hoàn tiền', 'Theo dõi đề xuất theo chính sách và ghi nhận kết quả chuyển tiền có chứng từ.',
            'refunds', '/staff/refunds', [
                ['label' => 'Mã hoàn', 'key' => 'refund_id'], ['label' => 'Mã booking', 'key' => 'booking_code'],
                ['label' => 'Khách hàng', 'key' => 'customer_name'], ['label' => 'Tour', 'key' => 'tour_name'],
                ['label' => 'Đã thanh toán', 'key' => 'paid_amount', 'format' => 'money'],
                ['label' => 'Tỷ lệ', 'key' => 'refund_percent', 'format' => 'percent'],
                ['label' => 'Đề xuất', 'key' => 'proposed_amount', 'format' => 'money'],
                ['label' => 'Thực hoàn', 'key' => 'actual_amount', 'format' => 'money'],
                ['label' => 'Trạng thái', 'key' => 'status', 'format' => 'status'],
            ],
            fn(StaffOperations $model, string $search, string $status, string $from, string $to, int $page) => $model->refunds($search, $status, $page),
            fn(StaffOperations $model) => array_values(array_unique(array_merge(['pending', 'failed', 'refunded'], $model->refundStatuses()))),
            'Chưa có đề xuất hoàn tiền.'
        );
    }

    public function showRefund(string $rawId): void
    {
        $this->showDetail($rawId, 'refunds', fn(StaffOperations $model, int $id) => $model->findRefund($id), 'staff/refund');
    }

    public function recordRefund(string $rawId): void
    {
        $user = StaffMiddleware::handle();
        verify_csrf();
        $id = $this->id($rawId);
        if ($id === 0) { $this->notFound(); return; }
        try {
            $result = (new StaffOperations(Database::connection()))->recordRefund($id, (int) $user['id'], (string) ($_POST['amount'] ?? ''), (string) ($_POST['transaction_reference'] ?? ''), (string) ($_POST['note'] ?? ''));
            $messages = ['refunded' => 'Đã ghi nhận hoàn tiền theo chứng từ.', 'not_found' => 'Không tìm thấy đề xuất.', 'already_refunded' => 'Khoản này đã được hoàn tiền, không thể ghi nhận lần nữa.', 'not_ready' => 'Đề xuất chưa ở trạng thái có thể xử lý.', 'amount_mismatch' => 'Số tiền thực hoàn phải bằng số tiền đề xuất theo chính sách.', 'duplicate_reference' => 'Mã giao dịch này đã được dùng.'];
            flash($result === 'refunded' ? 'success' : 'error', $messages[$result] ?? 'Không thể ghi nhận hoàn tiền.');
        } catch (Throwable $exception) { $this->reportException($exception, 'Không thể ghi nhận hoàn tiền.'); }
        redirect('/staff/refunds/' . $id);
    }

    public function failRefund(string $rawId): void
    {
        $user = StaffMiddleware::handle();
        verify_csrf();
        $id = $this->id($rawId);
        if ($id === 0) { $this->notFound(); return; }
        try {
            $result = (new StaffOperations(Database::connection()))->failRefund($id, (int) $user['id'], (string) ($_POST['transaction_reference'] ?? ''), (string) ($_POST['reason'] ?? ''));
            $messages = ['failed' => 'Đã lưu lần chuyển hoàn thất bại; đề xuất vẫn có thể được xử lý lại.', 'not_found' => 'Không tìm thấy đề xuất.', 'already_refunded' => 'Khoản này đã hoàn tiền thành công.', 'not_ready' => 'Đề xuất chưa ở trạng thái có thể xử lý.', 'duplicate_reference' => 'Mã giao dịch này đã được dùng.'];
            flash($result === 'failed' ? 'success' : 'error', $messages[$result] ?? 'Không thể ghi nhận kết quả.');
        } catch (Throwable $exception) { $this->reportException($exception, 'Không thể ghi nhận kết quả hoàn tiền.'); }
        redirect('/staff/refunds/' . $id);
    }

    public function departures(): void
    {
        $this->listPage(
            'Lịch khởi hành', 'Theo dõi lịch tour, số ghế và thời hạn đặt tour.',
            'departures', '/staff/departures', [
                ['label' => 'Mã lịch', 'key' => 'departure_id'], ['label' => 'Tour', 'key' => 'tour_name'],
                ['label' => 'Khởi hành', 'key' => 'departure_date', 'format' => 'date'],
                ['label' => 'Kết thúc', 'key' => 'return_date', 'format' => 'date'],
                ['label' => 'Đã đặt', 'key' => 'booked_seats'], ['label' => 'Còn chỗ', 'key' => 'seats_remaining'],
                ['label' => 'Sức chứa', 'key' => 'capacity'], ['label' => 'Trạng thái', 'key' => 'status', 'format' => 'status'],
            ],
            fn(StaffOperations $model, string $search, string $status, string $from, string $to, int $page) => $model->departures($search, $status, $from, $to, $page),
            fn(StaffOperations $model) => array_values(array_unique(array_merge(['open', 'completed'], $model->departureStatuses()))),
            'Chưa có lịch khởi hành.', true
        );
    }

    public function showDeparture(string $rawId): void
    {
        $this->showDetail($rawId, 'departures', fn(StaffOperations $model, int $id) => $model->findDeparture($id), 'staff/departure');
    }

    public function completeDeparture(string $rawId): void
    {
        $user = StaffMiddleware::handle();
        verify_csrf();
        $id = $this->id($rawId);
        if ($id === 0) { $this->notFound(); return; }
        try {
            $result = (new StaffOperations(Database::connection()))->completeDeparture($id, (int) $user['id'], (string) ($_POST['note'] ?? ''));
            $messages = ['completed' => ['success', 'Đã đánh dấu lịch tour hoàn thành và ghi lịch sử.'], 'not_found' => ['error', 'Không tìm thấy lịch khởi hành.'], 'not_open' => ['error', 'Lịch này không còn ở trạng thái mở.'], 'not_ended' => ['error', 'Chỉ đánh dấu hoàn thành sau ngày trở về đã cấu hình.']];
            [$type, $message] = $messages[$result] ?? ['error', 'Không thể hoàn thành lịch tour.'];
            flash($type, $message);
        } catch (Throwable $exception) { $this->reportException($exception, 'Không thể hoàn thành lịch tour.'); }
        redirect('/staff/departures/' . $id);
    }

    public function reviewReports(): void
    {
        $this->listPage(
            'Báo cáo đánh giá', 'Xem báo cáo của khách và xử lý mà không xóa nội dung đánh giá.',
            'reports', '/staff/review-reports', [
                ['label' => 'Mã báo cáo', 'key' => 'report_id'], ['label' => 'Mã booking', 'key' => 'booking_code'],
                ['label' => 'Người đánh giá', 'key' => 'reviewer_name'], ['label' => 'Người báo cáo', 'key' => 'reporter_name'],
                ['label' => 'Tour', 'key' => 'tour_name'], ['label' => 'Sao', 'key' => 'rating'],
                ['label' => 'Lý do', 'key' => 'reason'], ['label' => 'Ngày gửi', 'key' => 'created_at', 'format' => 'datetime'],
                ['label' => 'Trạng thái', 'key' => 'status', 'format' => 'status'],
            ],
            fn(StaffOperations $model, string $search, string $status, string $from, string $to, int $page) => $model->reviewReports($search, $status, $page),
            fn(StaffOperations $model) => array_values(array_unique(array_merge(['pending', 'resolved', 'dismissed'], $model->reportStatuses()))),
            'Chưa có báo cáo đánh giá.'
        );
    }

    public function showReviewReport(string $rawId): void
    {
        $this->showDetail($rawId, 'reports', fn(StaffOperations $model, int $id) => $model->findReviewReport($id), 'staff/review-report');
    }

    public function resolveReviewReport(string $rawId): void
    {
        $user = StaffMiddleware::handle();
        verify_csrf();
        $id = $this->id($rawId);
        if ($id === 0) { $this->notFound(); return; }
        try {
            $result = (new StaffOperations(Database::connection()))->resolveReviewReport($id, (int) $user['id'], (string) ($_POST['resolution'] ?? ''), (string) ($_POST['note'] ?? ''));
            $messages = ['resolved' => ['success', 'Đã xác nhận vi phạm và ẩn đánh giá; nội dung không bị xóa.'], 'dismissed' => ['success', 'Đã đóng báo cáo; đánh giá được giữ nguyên.'], 'not_found' => ['error', 'Không tìm thấy báo cáo.'], 'not_pending' => ['error', 'Báo cáo đã được xử lý.'], 'review_missing' => ['error', 'Không tìm thấy đánh giá liên quan.']];
            [$type, $message] = $messages[$result] ?? ['error', 'Không thể xử lý báo cáo.'];
            flash($type, $message);
        } catch (Throwable $exception) { $this->reportException($exception, 'Không thể xử lý báo cáo đánh giá.'); }
        redirect('/staff/review-reports/' . $id);
    }

    public function supportRequests(): void
    {
        $this->listPage(
            'Yêu cầu hỗ trợ', 'Tiếp nhận, phản hồi và theo dõi yêu cầu của khách hàng.',
            'support', '/staff/support-requests', [
                ['label' => 'Mã yêu cầu', 'key' => 'request_id'], ['label' => 'Khách hàng', 'key' => 'customer_name'],
                ['label' => 'Loại yêu cầu', 'key' => 'request_type'], ['label' => 'Email', 'key' => 'contact_email'],
                ['label' => 'Trạng thái', 'key' => 'status', 'format' => 'status'], ['label' => 'Nhân viên', 'key' => 'handler_name'],
                ['label' => 'Ngày gửi', 'key' => 'created_at', 'format' => 'datetime'],
            ],
            fn(StaffOperations $model, string $search, string $status, string $from, string $to, int $page) => $model->supportRequests($search, $status, $page),
            fn(StaffOperations $model) => array_values(array_unique(array_merge(['pending', 'processing', 'completed'], $model->supportStatuses()))),
            'Chưa có yêu cầu hỗ trợ.'
        );
    }

    public function showSupportRequest(string $rawId): void
    {
        $this->showDetail($rawId, 'support', fn(StaffOperations $model, int $id) => $model->findSupportRequest($id), 'staff/support-request');
    }

    public function updateSupportRequest(string $rawId): void
    {
        $user = StaffMiddleware::handle();
        verify_csrf();
        $id = $this->id($rawId);
        if ($id === 0) { $this->notFound(); return; }
        try {
            $result = (new StaffOperations(Database::connection()))->updateSupportRequest($id, (int) $user['id'], (string) ($_POST['status'] ?? ''), (string) ($_POST['response'] ?? ''));
            $messages = ['updated' => ['success', 'Đã cập nhật yêu cầu hỗ trợ.'], 'no_change' => ['error', 'Không có thay đổi để lưu.'], 'not_found' => ['error', 'Không tìm thấy yêu cầu.'], 'not_open' => ['error', 'Yêu cầu này đã hoàn tất hoặc không còn xử lý được.']];
            [$type, $message] = $messages[$result] ?? ['error', 'Không thể cập nhật yêu cầu.'];
            flash($type, $message);
        } catch (Throwable $exception) { $this->reportException($exception, 'Không thể cập nhật yêu cầu hỗ trợ.'); }
        redirect('/staff/support-requests/' . $id);
    }

    private function showDetail(string $rawId, string $list, callable $finder, string $viewName): void
    {
        StaffMiddleware::handle();
        $id = $this->id($rawId);
        if ($id === 0) { $this->notFound(); return; }
        try {
            $record = $finder(new StaffOperations(Database::connection()), $id);
            if (!$record) { $this->notFound(); return; }
            view($viewName, ['record' => $record, 'activePage' => $list]);
        } catch (Throwable $exception) { $this->showDatabaseError($exception); }
    }

    private function notFound(): void
    {
        http_response_code(404);
        view('staff/not-found');
    }

    private function showDatabaseError(Throwable $exception): void
    {
        error_log(sprintf('Staff operations failed [%s]: %s', get_class($exception), $exception->getMessage()));
        http_response_code(503);
        view('staff/error');
    }

    private function reportException(Throwable $exception, string $fallback): void
    {
        if ($exception instanceof DomainException) { flash('error', $exception->getMessage()); return; }
        error_log(sprintf('Staff operation failed [%s]: %s', get_class($exception), $exception->getMessage()));
        flash('error', $fallback);
    }
}
