<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/Booking.php';
require_once __DIR__ . '/../Models/StaffOperations.php';
require_once __DIR__ . '/../Helpers/staff_helpers.php';
require_once __DIR__ . '/../Services/OtpMailer.php';

function staff_controller_index(): void
{
    staff_middleware_handle('/staff/dashboard');
    try {
        $db = db_connection();
        $stats = ['total' => 0, 'pending' => 0, 'confirmed' => 0, 'paid' => 0, 'cancelled' => 0];
        $recentBookings = [];
        $queues = [];
        $warnings = [];

        foreach ([
            'booking stats' => static function () use ($db, &$stats): void { $stats = booking_staff_summary($db); },
            'recent bookings' => static function () use ($db, &$recentBookings): void { $recentBookings = booking_staff_recent($db); },
            'operations queue' => static function () use ($db, &$queues): void { $queues = staff_operations_queue_summary($db); },
        ] as $section => $load) {
            try {
                $load();
            } catch (Throwable $exception) {
                error_log(sprintf('Staff dashboard %s failed [%s]: %s', $section, get_class($exception), $exception->getMessage()));
                $warnings[] = sprintf('%s: %s', $section, $exception->getMessage());
            }
        }

        view('staff/dashboard', [
            'stats' => $stats,
            'recentBookings' => $recentBookings,
            'queues' => $queues,
            'dataWarnings' => $warnings,
        ]);
    } catch (Throwable $exception) {
        staff_controller_show_database_error($exception);
    }
}

function staff_controller_bookings(): void
{
    staff_middleware_handle('/staff/bookings');
    $search = search_text();
    if (strlen($search) > 120) $search = substr($search, 0, 120);
    $requestedStatus = input_text($_GET, 'status');
    $requestedPaymentStatus = input_text($_GET, 'payment_status');
    $paymentStatuses = ['unpaid','pending','partial','partially_paid','paid','refunded','non_refundable'];
    $paymentStatus = in_array($requestedPaymentStatus, $paymentStatuses, true) ? $requestedPaymentStatus : '';
    $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;

    try {
        $db = db_connection();
        $statuses = booking_staff_statuses($db);
        $status = in_array($requestedStatus, $statuses, true) ? $requestedStatus : '';
        $result = booking_staff_paginate($db, $search, $status, $page, 10, $paymentStatus);
        $perPage = 10;
        $pages = max(1, (int) ceil($result['total'] / $perPage));
        if ($page > $pages) {
            $page = $pages;
            $result = booking_staff_paginate($db, $search, $status, $page, 10, $paymentStatus);
        }

        view('staff/bookings', [
            'bookings' => $result['items'],
            'total' => $result['total'],
            'statuses' => $statuses,
            'search' => $search,
            'status' => $status,
            'paymentStatus' => $paymentStatus,
            'paymentStatuses' => $paymentStatuses,
            'page' => $page,
            'pages' => $pages,
        ]);
    } catch (Throwable $exception) {
        staff_controller_show_database_error($exception);
    }
}

function staff_controller_overdue_bookings(): void
{
    staff_middleware_handle();
    $search = search_text();
    if (strlen($search) > 120) $search = substr($search, 0, 120);
    $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
    try {
        $result = booking_staff_overdue_paginate(db_connection(), $search, $page);
        view('staff/overdue', [
            'bookings' => $result['items'], 'total' => $result['total'],
            'page' => $result['page'], 'pages' => $result['pages'], 'search' => $search,
        ]);
    } catch (Throwable $exception) {
        staff_controller_show_database_error($exception);
    }
}

function staff_controller_show_booking(string $rawId): void
{
    $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    staff_middleware_handle($id === false ? null : '/staff/bookings/' . $id);
    if ($id === false) {
        staff_controller_show_not_found();
        return;
    }

    try {
        $db = db_connection();
        $booking = booking_staff_find($db, (int) $id);
        if (!$booking) {
            staff_controller_show_not_found();
            return;
        }

        view('staff/booking', [
            'booking' => $booking,
            'passengers' => booking_staff_passengers($db, (int) $id),
            'vehicles' => booking_staff_vehicles($db, (int) $id),
            'payments' => booking_staff_payments($db, (int) $id),
            'history' => booking_staff_status_history($db, (int) $id),
        ]);
    } catch (Throwable $exception) {
        staff_controller_show_database_error($exception);
    }
}

function staff_controller_confirm_booking(string $rawId): void
{
    $user = staff_middleware_handle();
    verify_csrf();
    $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) {
        staff_controller_show_not_found();
        return;
    }

    try {
        $cashReceived = ($_POST['office_cash_received'] ?? null) === '1';
        $depositAmount = ($_POST['cash_deposit_received'] ?? null) === '1' ? input_text($_POST, 'cash_deposit_amount') : null;
        $result = booking_staff_confirm(db_connection(), (int) $id, (int) $user['id'], $cashReceived, $depositAmount);
        if ($result === 'missing') {
            flash('error', 'Không tìm thấy đơn đặt tour.');
            redirect('/staff/bookings');
        }
        $successMessages = [
            'confirmed' => 'Đã xác nhận đơn đặt tour.',
            'cash_deposit_received' => 'Đã ghi nhận tiền cọc và xác nhận đơn đặt tour.',
            'office_balance_received' => 'Đã ghi nhận đủ số dư bằng tiền mặt.',
        ];
        $success = $successMessages[$result] ?? null;
        if ($success !== null) {
            flash('success', $success);
            if (in_array($result, ['confirmed', 'cash_deposit_received'], true)) {
                $notification = booking_notification_details(db_connection(), (int) $id);
                if (!$notification || !otp_mailer_send_booking_confirmation($notification)) {
                    flash('error', 'Đơn đã được xác nhận nhưng email không gửi được. Hãy kiểm tra cấu hình SMTP.');
                }
            }
        } else {
            $errorMessages = [
                'deposit_required' => 'Hãy đối soát chuyển khoản hoặc ghi nhận đã nhận đủ tiền cọc bằng tiền mặt.',
                'office_cash_required' => 'Hãy ghi nhận khoản tiền mặt đã nhận trước khi xác nhận đơn.',
                'office_payment_unavailable' => 'Khoản thu đã hết hạn hoặc đã được xử lý. Vui lòng kiểm tra lại đơn.',
                'cash_deposit_changed' => 'Số tiền cọc cần thu đã thay đổi. Vui lòng kiểm tra số tiền trên đơn.',
                'bank_payment_pending' => 'Đã có giao dịch chuyển khoản chờ đối soát. Hãy kiểm tra giao dịch đó trước khi thu thêm tiền mặt.',
            ];
            flash('error', $errorMessages[$result] ?? 'Đơn không còn ở trạng thái chờ xác nhận.');
        }
    } catch (Throwable $exception) {
        error_log(sprintf('Staff booking confirmation failed [%s]: %s', get_class($exception), $exception->getMessage()));
        flash('error', 'Không thể xác nhận đơn. Hãy kiểm tra lại kết nối và cấu trúc cơ sở dữ liệu.');
    }

    redirect('/staff/bookings/' . (int) $id);
}

function staff_controller_reject_booking(string $rawId): void
{
    $user = staff_middleware_handle();
    verify_csrf();
    $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false) { staff_controller_show_not_found(); return; }
    try {
        $result = booking_staff_reject(db_connection(), (int) $id, (int) $user['id'], input_text($_POST, 'reason'));
        if ($result === 'rejected') flash('success', 'Đã từ chối đơn và lưu lý do vào lịch sử.');
        elseif ($result === 'not_pending') flash('error', 'Chỉ đơn đang chờ xử lý mới có thể bị từ chối.');
        else { flash('error', 'Không tìm thấy đơn đặt tour.'); redirect('/staff/bookings'); }
    } catch (DomainException $exception) {
        if ($exception instanceof FormInputException) form_error($exception->field, $exception->getMessage());
        else flash('error', $exception->getMessage());
    } catch (Throwable $exception) {
        error_log(sprintf('Staff booking rejection failed [%s]: %s', get_class($exception), $exception->getMessage()));
        flash('error', 'Không thể từ chối đơn do lỗi cơ sở dữ liệu.');
    }
    redirect('/staff/bookings/' . (int) $id);
}

function staff_controller_show_not_found(): void
{
    http_response_code(404);
    view('staff/not-found');
}

function staff_controller_show_database_error(Throwable $exception): void
{
    error_log(sprintf('Staff module data load failed [%s]: %s', get_class($exception), $exception->getMessage()));
    http_response_code(503);
    $environment = (string) ($_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: 'local');
    view('staff/error', [
        'databaseError' => $environment === 'production' ? null : $exception->getMessage(),
    ]);
}
