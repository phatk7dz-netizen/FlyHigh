<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/StaffOperations.php';
require_once __DIR__ . '/../Models/Booking.php';
require_once __DIR__ . '/../Helpers/staff_helpers.php';
require_once __DIR__ . '/../Services/OtpMailer.php';

function staff_operations_controller_id(string $rawId): int
{
    $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? 0 : (int) $id;
}

function staff_operations_controller_search(): string
{
    return search_text(120);
}

function staff_operations_controller_page(): int
{
    return filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
}

function staff_operations_controller_records(string $title, string $description, string $activePage, string $basePath, array $fields, array $result, string $emptyText, string $status = '', array $statuses = [], bool $dateFilters = false, string $dateFrom = '', string $dateTo = ''): void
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
        'search' => staff_operations_controller_search(),
        'status' => $status,
        'statuses' => $statuses,
        'dateFilters' => $dateFilters,
        'dateFrom' => $dateFrom,
        'dateTo' => $dateTo,
        'emptyText' => $emptyText,
    ]);
}

function staff_operations_controller_list_page(string $title, string $description, string $activePage, string $basePath, array $fields, callable $fetch, ?callable $statusFetcher, string $emptyText, bool $dateFilters = false): void
{
    staff_middleware_handle();
    try {
        $db = db_connection();
        $statuses = $statusFetcher ? $statusFetcher($db) : [];
        $requestedStatus = input_text($_GET, 'status');
        $status = in_array($requestedStatus, $statuses, true) ? $requestedStatus : '';
        $dateFrom = $dateFilters ? staff_operations_controller_valid_date(input_text($_GET, 'date_from')) : '';
        $dateTo = $dateFilters ? staff_operations_controller_valid_date(input_text($_GET, 'date_to')) : '';
        if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) { $dateFrom = ''; $dateTo = ''; flash('error', 'Khoảng ngày không hợp lệ; đã bỏ qua bộ lọc ngày.'); }
        $result = $fetch($db, staff_operations_controller_search(), $status, $dateFrom, $dateTo, staff_operations_controller_page());
        $result['page'] = min(max(1, $result['page']), max(1, $result['pages']));
        staff_operations_controller_records($title, $description, $activePage, $basePath, $fields, $result, $emptyText, $status, $statuses, $dateFilters, $dateFrom, $dateTo);
    } catch (Throwable $exception) {
        staff_operations_controller_show_database_error($exception);
    }
}

function staff_operations_controller_valid_date(string $date): string
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) return '';
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $parsed && $parsed->format('Y-m-d') === $date ? $date : '';
}

function staff_operations_controller_transactions(): void
{
    staff_operations_controller_transaction_list(false);
}

function staff_operations_controller_no_money_transactions(): void
{
    staff_operations_controller_transaction_list(true);
}

function staff_operations_controller_transaction_list(bool $noMoney): void
{
    staff_operations_controller_list_page(
        $noMoney ? 'Giao dịch chưa ghi nhận tiền' : 'Giao dịch thanh toán',
        $noMoney ? 'Các giao dịch đang chờ nhưng chưa có số tiền nhận được hợp lệ.' : 'Đối chiếu khoản thanh toán với booking và chứng từ giao dịch.',
        $noMoney ? 'no-money' : 'transactions',
        $noMoney ? '/staff/transactions/no-money' : '/staff/transactions',
        [
            ['label' => 'Mã GD', 'key' => 'transaction_id'], ['label' => 'Mã booking', 'key' => 'booking_code'],
            ['label' => 'Khách hàng', 'key' => 'customer_name'], ['label' => 'Tour', 'key' => 'tour_name'],
            ['label' => 'Dự kiến', 'key' => 'expected_amount', 'format' => 'money'],
            ['label' => 'Đã xác minh', 'key' => 'received_amount', 'format' => 'money'],
            ['label' => 'Webhook báo', 'key' => 'bank_reported_amount', 'format' => 'money'],
            ['label' => 'Trạng thái', 'key' => 'transaction_status', 'format' => 'status'],
            ['label' => 'Gửi lúc', 'key' => 'submitted_at', 'format' => 'datetime'],
        ],
        fn(PDO $db, string $search, string $status, string $from, string $to, int $page) => staff_operations_transactions($db, $search, $status, $noMoney, $page),
        fn(PDO $db) => array_values(array_unique(array_merge(['pending', 'verified', 'failed'], staff_operations_transaction_statuses($db)))),
        $noMoney ? 'Không có giao dịch nào đang chờ xác minh số tiền.' : 'Chưa có giao dịch thanh toán.',
    );
}

function staff_operations_controller_show_transaction(string $rawId): void
{
    staff_operations_controller_show_detail($rawId, 'transactions', fn(PDO $db, int $id) => staff_operations_find_transaction($db, $id), 'staff/transaction');
}

function staff_operations_controller_confirm_transaction(string $rawId): void
{
    $user = staff_middleware_handle();
    verify_csrf();
    $id = staff_operations_controller_id($rawId);
    if ($id === 0) { staff_operations_controller_not_found(); return; }
    try {
        $db = db_connection();
        $result = staff_operations_confirm_transaction($db,
            $id, (int) $user['id'], input_text($_POST, 'received_amount'),
            input_text($_POST, 'transaction_reference'), input_text($_POST, 'note')
        );
        $confirmationEmailSent = false;
        if ($result === 'booking_confirmed') {
            $transaction = staff_operations_find_transaction($db, $id);
            $details = $transaction ? booking_notification_details($db, (int) $transaction['booking_id']) : null;
            if ($details) $confirmationEmailSent = otp_mailer_send_booking_confirmation($details);
        }
        $messages = [
            'verified' => ['success', 'Đã xác minh giao dịch và đồng bộ trạng thái thanh toán.'],
            'booking_confirmed' => ['success', $confirmationEmailSent
                ? 'Đã xác nhận thanh toán và đơn đặt tour thành công. Email xác nhận đã được gửi cho khách.'
                : 'Đã xác nhận thanh toán và đơn đặt tour thành công. Không gửi được email; hãy kiểm tra cấu hình SMTP.'],
            'not_found' => ['error', 'Không tìm thấy giao dịch.'],
            'not_pending' => ['error', 'Giao dịch này đã được xử lý; không thể xác nhận lần nữa.'],
            'booking_closed' => ['error', 'Booking đã đóng/hủy; không thể xác nhận thêm thanh toán.'],
            'duplicate_reference' => ['error', 'Mã tham chiếu này đã được dùng cho giao dịch khác.'],
            'amount_mismatch' => ['error', 'Số tiền vượt quá số dư còn phải thu của khoản thanh toán.'],
        ];
        [$type, $message] = $messages[$result] ?? ['error', 'Không thể xác minh giao dịch.'];
        flash($type, $message);
    } catch (Throwable $exception) {
        staff_operations_controller_report_exception($exception, 'Không thể xác minh giao dịch.');
    }
    redirect('/staff/transactions/' . $id);
}

function staff_operations_controller_mark_no_funds(string $rawId): void
{
    $user = staff_middleware_handle();
    verify_csrf();
    $id = staff_operations_controller_id($rawId);
    if ($id === 0) { staff_operations_controller_not_found(); return; }
    try {
        $result = staff_operations_mark_transaction_no_funds(db_connection(), $id, (int) $user['id'], input_text($_POST, 'reason'));
        $messages = [
            'rejected' => ['success', 'Đã ghi nhận giao dịch không nhận được tiền; không cập nhật booking thành đã trả.'],
            'rejected_expired' => ['success', 'Đã ghi nhận không nhận được tiền; đơn quá hạn được chuyển sang hết hạn và giải phóng chỗ.'],
            'not_found' => ['error', 'Không tìm thấy giao dịch.'],
            'not_pending' => ['error', 'Giao dịch không còn ở trạng thái chờ xử lý.'],
        ];
        [$type, $message] = $messages[$result] ?? ['error', 'Không thể xử lý giao dịch.'];
        flash($type, $message);
    } catch (Throwable $exception) {
        staff_operations_controller_report_exception($exception, 'Không thể ghi nhận kết quả giao dịch.');
    }
    redirect('/staff/transactions/' . $id);
}

function staff_operations_controller_cancellations(): void
{
    staff_operations_controller_list_page(
        'Yêu cầu hủy tour', 'Kiểm tra yêu cầu và gửi đề xuất cho quản trị viên.',
        'cancellations', '/staff/cancellations', [
            ['label' => 'Mã yêu cầu', 'key' => 'cancellation_id'], ['label' => 'Mã booking', 'key' => 'booking_code'],
            ['label' => 'Khách hàng', 'key' => 'customer_name'], ['label' => 'Tour', 'key' => 'tour_name'],
            ['label' => 'Khởi hành', 'key' => 'departure_date', 'format' => 'date'],
            ['label' => 'Lý do', 'key' => 'reason'], ['label' => 'Ngày gửi', 'key' => 'created_at', 'format' => 'datetime'],
            ['label' => 'Trạng thái', 'key' => 'status', 'format' => 'status'],
        ],
        fn(PDO $db, string $search, string $status, string $from, string $to, int $page) => staff_operations_cancellations($db, $search, $status, $page),
        fn(PDO $db) => array_values(array_unique(array_merge(['pending', 'pending_admin', 'approved', 'rejected'], staff_operations_cancellation_statuses($db)))),
        'Chưa có yêu cầu hủy tour.'
    );
}

function staff_operations_controller_show_cancellation(string $rawId): void
{
    staff_operations_controller_show_detail($rawId, 'cancellations', fn(PDO $db, int $id) => staff_operations_find_cancellation($db, $id), 'staff/cancellation');
}

function staff_operations_controller_submit_cancellation(string $rawId): void
{
    $user = staff_middleware_handle();
    verify_csrf();
    $id = staff_operations_controller_id($rawId);
    if ($id === 0) { staff_operations_controller_not_found(); return; }
    try {
        $sent = staff_operations_submit_cancellation_for_review(db_connection(),
            $id, (int) $user['id'], input_text($_POST, 'note')
        );
        flash($sent ? 'success' : 'error', $sent
            ? 'Đã gửi đề xuất hủy cho quản trị viên.'
            : 'Yêu cầu đã được gửi hoặc đơn đã đóng.');
    } catch (Throwable $exception) {
        staff_operations_controller_report_exception($exception, 'Không thể gửi đề xuất hủy.');
    }
    redirect('/staff/cancellations/' . $id);
}

function staff_operations_controller_refunds(): void
{
    staff_operations_controller_list_page(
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
        fn(PDO $db, string $search, string $status, string $from, string $to, int $page) => staff_operations_refunds($db, $search, $status, $page),
        fn(PDO $db) => array_values(array_unique(array_merge(['pending', 'failed', 'refunded'], staff_operations_refund_statuses($db)))),
        'Chưa có đề xuất hoàn tiền.'
    );
}

function staff_operations_controller_show_refund(string $rawId): void
{
    staff_operations_controller_show_detail($rawId, 'refunds', fn(PDO $db, int $id) => staff_operations_find_refund($db, $id), 'staff/refund');
}

function staff_operations_controller_record_refund(string $rawId): void
{
    $user = staff_middleware_handle();
    verify_csrf();
    $id = staff_operations_controller_id($rawId);
    if ($id === 0) { staff_operations_controller_not_found(); return; }
    try {
        $result = staff_operations_record_refund(db_connection(), $id, (int) $user['id'], input_text($_POST, 'amount'), input_text($_POST, 'transaction_reference'), input_text($_POST, 'note'));
        $messages = ['refunded' => 'Đã ghi nhận hoàn tiền theo chứng từ.', 'not_found' => 'Không tìm thấy đề xuất.', 'already_refunded' => 'Khoản này đã được hoàn tiền, không thể ghi nhận lần nữa.', 'not_ready' => 'Đề xuất chưa ở trạng thái có thể xử lý.', 'amount_mismatch' => 'Số tiền thực hoàn phải bằng số tiền đề xuất theo chính sách.', 'duplicate_reference' => 'Mã giao dịch này đã được dùng.'];
        flash($result === 'refunded' ? 'success' : 'error', $messages[$result] ?? 'Không thể ghi nhận hoàn tiền.');
    } catch (Throwable $exception) { staff_operations_controller_report_exception($exception, 'Không thể ghi nhận hoàn tiền.'); }
    redirect('/staff/refunds/' . $id);
}

function staff_operations_controller_fail_refund(string $rawId): void
{
    $user = staff_middleware_handle();
    verify_csrf();
    $id = staff_operations_controller_id($rawId);
    if ($id === 0) { staff_operations_controller_not_found(); return; }
    try {
        $result = staff_operations_fail_refund(db_connection(), $id, (int) $user['id'], input_text($_POST, 'transaction_reference'), input_text($_POST, 'reason'));
        $messages = ['failed' => 'Đã lưu lần chuyển hoàn thất bại; đề xuất vẫn có thể được xử lý lại.', 'not_found' => 'Không tìm thấy đề xuất.', 'already_refunded' => 'Khoản này đã hoàn tiền thành công.', 'not_ready' => 'Đề xuất chưa ở trạng thái có thể xử lý.', 'duplicate_reference' => 'Mã giao dịch này đã được dùng.'];
        flash($result === 'failed' ? 'success' : 'error', $messages[$result] ?? 'Không thể ghi nhận kết quả.');
    } catch (Throwable $exception) { staff_operations_controller_report_exception($exception, 'Không thể ghi nhận kết quả hoàn tiền.'); }
    redirect('/staff/refunds/' . $id);
}

function staff_operations_controller_departures(): void
{
    staff_operations_controller_list_page(
        'Lịch khởi hành', 'Theo dõi lịch tour, số ghế và thời hạn đặt tour.',
        'departures', '/staff/departures', [
            ['label' => 'Mã lịch', 'key' => 'departure_id'], ['label' => 'Tour', 'key' => 'tour_name'],
            ['label' => 'Khởi hành', 'key' => 'departure_date', 'format' => 'date'],
            ['label' => 'Kết thúc', 'key' => 'return_date', 'format' => 'date'],
            ['label' => 'Đã đặt', 'key' => 'booked_seats'], ['label' => 'Còn chỗ', 'key' => 'seats_remaining'],
            ['label' => 'Sức chứa', 'key' => 'capacity'], ['label' => 'Trạng thái', 'key' => 'status', 'format' => 'status'],
        ],
        fn(PDO $db, string $search, string $status, string $from, string $to, int $page) => staff_operations_departures($db, $search, $status, $from, $to, $page),
        fn(PDO $db) => array_values(array_unique(array_merge(['open', 'completed'], staff_operations_departure_statuses($db)))),
        'Chưa có lịch khởi hành.', true
    );
}

function staff_operations_controller_show_departure(string $rawId): void
{
    staff_operations_controller_show_detail($rawId, 'departures', fn(PDO $db, int $id) => staff_operations_find_departure($db, $id), 'staff/departure');
}

function staff_operations_controller_complete_departure(string $rawId): void
{
    $user = staff_middleware_handle();
    verify_csrf();
    $id = staff_operations_controller_id($rawId);
    if ($id === 0) { staff_operations_controller_not_found(); return; }
    try {
        $result = staff_operations_complete_departure(db_connection(), $id, (int) $user['id'], input_text($_POST, 'note'));
        $messages = ['completed' => ['success', 'Đã đánh dấu lịch tour hoàn thành và ghi lịch sử.'], 'not_found' => ['error', 'Không tìm thấy lịch khởi hành.'], 'not_open' => ['error', 'Lịch này không còn ở trạng thái mở.'], 'not_ended' => ['error', 'Chỉ đánh dấu hoàn thành sau ngày trở về đã cấu hình.']];
        [$type, $message] = $messages[$result] ?? ['error', 'Không thể hoàn thành lịch tour.'];
        flash($type, $message);
    } catch (Throwable $exception) { staff_operations_controller_report_exception($exception, 'Không thể hoàn thành lịch tour.'); }
    redirect('/staff/departures/' . $id);
}

function staff_operations_controller_review_reports(): void
{
    staff_operations_controller_list_page(
        'Báo cáo đánh giá', 'Xem báo cáo của khách và xử lý mà không xóa nội dung đánh giá.',
        'reports', '/staff/review-reports', [
            ['label' => 'Mã báo cáo', 'key' => 'report_id'], ['label' => 'Mã booking', 'key' => 'booking_code'],
            ['label' => 'Người đánh giá', 'key' => 'reviewer_name'], ['label' => 'Người báo cáo', 'key' => 'reporter_name'],
            ['label' => 'Tour', 'key' => 'tour_name'], ['label' => 'Sao', 'key' => 'rating'],
            ['label' => 'Lý do', 'key' => 'reason'], ['label' => 'Ngày gửi', 'key' => 'created_at', 'format' => 'datetime'],
            ['label' => 'Trạng thái', 'key' => 'status', 'format' => 'status'],
        ],
        fn(PDO $db, string $search, string $status, string $from, string $to, int $page) => staff_operations_review_reports($db, $search, $status, $page),
        fn(PDO $db) => array_values(array_unique(array_merge(['pending', 'handled', 'dismissed'], staff_operations_report_statuses($db)))),
        'Chưa có báo cáo đánh giá.'
    );
}

function staff_operations_controller_show_review_report(string $rawId): void
{
    staff_operations_controller_show_detail($rawId, 'reports', fn(PDO $db, int $id) => staff_operations_find_review_report($db, $id), 'staff/review-report');
}

function staff_operations_controller_resolve_review_report(string $rawId): void
{
    $user = staff_middleware_handle();
    verify_csrf();
    $id = staff_operations_controller_id($rawId);
    if ($id === 0) { staff_operations_controller_not_found(); return; }
    try {
        $result = staff_operations_resolve_review_report(db_connection(), $id, (int) $user['id'], input_text($_POST, 'resolution'), input_text($_POST, 'note'));
        $messages = ['handled' => ['success', 'Đã xác nhận vi phạm và ẩn đánh giá; nội dung không bị xóa.'], 'dismissed' => ['success', 'Đã đóng báo cáo; đánh giá được giữ nguyên.'], 'not_found' => ['error', 'Không tìm thấy báo cáo.'], 'not_pending' => ['error', 'Báo cáo đã được xử lý.'], 'review_missing' => ['error', 'Không tìm thấy đánh giá liên quan.']];
        [$type, $message] = $messages[$result] ?? ['error', 'Không thể xử lý báo cáo.'];
        flash($type, $message);
    } catch (Throwable $exception) { staff_operations_controller_report_exception($exception, 'Không thể xử lý báo cáo đánh giá.'); }
    redirect('/staff/review-reports/' . $id);
}

function staff_operations_controller_support_requests(): void
{
    staff_operations_controller_list_page(
        'Yêu cầu hỗ trợ', 'Tiếp nhận, phản hồi và theo dõi yêu cầu của khách hàng.',
        'support', '/staff/support-requests', [
            ['label' => 'Mã yêu cầu', 'key' => 'request_id'], ['label' => 'Khách hàng', 'key' => 'customer_name'],
            ['label' => 'Loại yêu cầu', 'key' => 'request_type'], ['label' => 'Email', 'key' => 'contact_email'],
            ['label' => 'Trạng thái', 'key' => 'status', 'format' => 'status'], ['label' => 'Nhân viên', 'key' => 'handler_name'],
            ['label' => 'Ngày gửi', 'key' => 'created_at', 'format' => 'datetime'],
        ],
        fn(PDO $db, string $search, string $status, string $from, string $to, int $page) => staff_operations_support_requests($db, $search, $status, $page),
        fn(PDO $db) => array_values(array_unique(array_merge(['new', 'processing', 'resolved'], staff_operations_support_statuses($db)))),
        'Chưa có yêu cầu hỗ trợ.'
    );
}

function staff_operations_controller_show_support_request(string $rawId): void
{
    staff_operations_controller_show_detail($rawId, 'support', fn(PDO $db, int $id) => staff_operations_find_support_request($db, $id), 'staff/support-request');
}

function staff_operations_controller_update_support_request(string $rawId): void
{
    $user = staff_middleware_handle();
    verify_csrf();
    $id = staff_operations_controller_id($rawId);
    if ($id === 0) { staff_operations_controller_not_found(); return; }
    try {
        $result = staff_operations_update_support_request(db_connection(), $id, (int) $user['id'], input_text($_POST, 'status'), input_text($_POST, 'response'));
        $messages = ['updated' => ['success', 'Đã cập nhật yêu cầu hỗ trợ.'], 'no_change' => ['error', 'Không có thay đổi để lưu.'], 'not_found' => ['error', 'Không tìm thấy yêu cầu.'], 'not_open' => ['error', 'Yêu cầu này đã hoàn tất hoặc không còn xử lý được.']];
        [$type, $message] = $messages[$result] ?? ['error', 'Không thể cập nhật yêu cầu.'];
        flash($type, $message);
    } catch (Throwable $exception) { staff_operations_controller_report_exception($exception, 'Không thể cập nhật yêu cầu hỗ trợ.'); }
    redirect('/staff/support-requests/' . $id);
}

function staff_operations_controller_show_detail(string $rawId, string $list, callable $finder, string $viewName): void
{
    staff_middleware_handle();
    $id = staff_operations_controller_id($rawId);
    if ($id === 0) { staff_operations_controller_not_found(); return; }
    try {
        $record = $finder(db_connection(), $id);
        if (!$record) { staff_operations_controller_not_found(); return; }
        view($viewName, ['record' => $record, 'activePage' => $list]);
    } catch (Throwable $exception) { staff_operations_controller_show_database_error($exception); }
}

function staff_operations_controller_not_found(): void
{
    http_response_code(404);
    view('staff/not-found');
}

function staff_operations_controller_show_database_error(Throwable $exception): void
{
    error_log(sprintf('Staff operations failed [%s]: %s', get_class($exception), $exception->getMessage()));
    http_response_code(503);
    view('staff/error');
}

function staff_operations_controller_report_exception(Throwable $exception, string $fallback): void
{
    if ($exception instanceof FormInputException) { form_error($exception->field, $exception->getMessage()); return; }
    if ($exception instanceof DomainException) { flash('error', $exception->getMessage()); return; }
    error_log(sprintf('Staff operation failed [%s]: %s', get_class($exception), $exception->getMessage()));
    flash('error', $fallback);
}
