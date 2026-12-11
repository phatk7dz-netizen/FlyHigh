<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/BaseModel.php';
require_once __DIR__ . '/../Models/Booking.php';
require_once __DIR__ . '/../Models/StaffOperations.php';
require_once __DIR__ . '/../Helpers/staff_helpers.php';
require_once __DIR__ . '/../Services/OtpMailer.php';

final class StaffController
{
    public function index(): void
    {
        StaffMiddleware::handle('/staff/dashboard');
        try {
            $db = Database::connection();
            $bookings = new Booking($db);
            $operations = new StaffOperations($db);
            $stats = ['total' => 0, 'pending' => 0, 'confirmed' => 0, 'paid' => 0, 'cancelled' => 0];
            $recentBookings = [];
            $queues = [];
            $warnings = [];

            foreach ([
                'booking stats' => static function () use ($bookings, &$stats): void { $stats = $bookings->staffSummary(); },
                'recent bookings' => static function () use ($bookings, &$recentBookings): void { $recentBookings = $bookings->staffRecent(); },
                'operations queue' => static function () use ($operations, &$queues): void { $queues = $operations->queueSummary(); },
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
            $this->showDatabaseError($exception);
        }
    }

    public function bookings(): void
    {
        StaffMiddleware::handle('/staff/bookings');
        $search = trim((string) ($_GET['q'] ?? ''));
        if (strlen($search) > 120) $search = substr($search, 0, 120);
        $requestedStatus = trim((string) ($_GET['status'] ?? ''));
        $requestedPaymentStatus = trim((string) ($_GET['payment_status'] ?? ''));
        $paymentStatuses = ['unpaid','pending','partial','partially_paid','paid','refunded','non_refundable'];
        $paymentStatus = in_array($requestedPaymentStatus, $paymentStatuses, true) ? $requestedPaymentStatus : '';
        $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;

        try {
            $model = new Booking(Database::connection());
            $statuses = $model->staffStatuses();
            $status = in_array($requestedStatus, $statuses, true) ? $requestedStatus : '';
            $result = $model->staffPaginate($search, $status, $page, 10, $paymentStatus);
            $perPage = 10;
            $pages = max(1, (int) ceil($result['total'] / $perPage));
            if ($page > $pages) {
                $page = $pages;
                $result = $model->staffPaginate($search, $status, $page, 10, $paymentStatus);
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
            $this->showDatabaseError($exception);
        }
    }

    public function overdueBookings(): void
    {
        StaffMiddleware::handle();
        $search = trim((string) ($_GET['q'] ?? ''));
        if (strlen($search) > 120) $search = substr($search, 0, 120);
        $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
        try {
            $result = (new Booking(Database::connection()))->staffOverduePaginate($search, $page);
            view('staff/overdue', [
                'bookings' => $result['items'], 'total' => $result['total'],
                'page' => $result['page'], 'pages' => $result['pages'], 'search' => $search,
            ]);
        } catch (Throwable $exception) {
            $this->showDatabaseError($exception);
        }
    }

    public function showBooking(string $rawId): void
    {
        $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        StaffMiddleware::handle($id === false ? null : '/staff/bookings/' . $id);
        if ($id === false) {
            $this->showNotFound();
            return;
        }

        try {
            $model = new Booking(Database::connection());
            $booking = $model->staffFind((int) $id);
            if (!$booking) {
                $this->showNotFound();
                return;
            }

            view('staff/booking', [
                'booking' => $booking,
                'passengers' => $model->staffPassengers((int) $id),
                'vehicles' => $model->staffVehicles((int) $id),
                'payments' => $model->staffPayments((int) $id),
                'history' => $model->staffStatusHistory((int) $id),
            ]);
        } catch (Throwable $exception) {
            $this->showDatabaseError($exception);
        }
    }

    public function confirmBooking(string $rawId): void
    {
        $user = StaffMiddleware::handle();
        verify_csrf();
        $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            $this->showNotFound();
            return;
        }

        try {
            $cashReceived = ($_POST['office_cash_received'] ?? null) === '1';
            $depositAmount = ($_POST['cash_deposit_received'] ?? null) === '1' ? input_text($_POST, 'cash_deposit_amount') : null;
            $result = (new Booking(Database::connection()))->staffConfirm((int) $id, (int) $user['id'], $cashReceived, $depositAmount);
            if ($result === 'missing') {
                flash('error', 'Không tìm thấy đơn đặt tour.');
                redirect('/staff/bookings');
            }
            $success = match ($result) {
                'confirmed' => 'Đã xác nhận đơn đặt tour.',
                'cash_deposit_received' => 'Đã ghi nhận tiền cọc và xác nhận đơn đặt tour.',
                'office_balance_received' => 'Đã ghi nhận đủ số dư bằng tiền mặt.',
                default => null,
            };
            if ($success !== null) {
                flash('success', $success);
                if (in_array($result, ['confirmed', 'cash_deposit_received'], true)) {
                    $notification = (new Booking(Database::connection()))->notificationDetails((int) $id);
                    if (!$notification || !(new OtpMailer())->sendBookingConfirmation($notification)) {
                        flash('error', 'Đơn đã được xác nhận nhưng email không gửi được. Hãy kiểm tra cấu hình SMTP.');
                    }
                }
            } else {
                flash('error', match ($result) {
                    'deposit_required' => 'Hãy đối soát chuyển khoản hoặc ghi nhận đã nhận đủ tiền cọc bằng tiền mặt.',
                    'office_cash_required' => 'Hãy ghi nhận khoản tiền mặt đã nhận trước khi xác nhận đơn.',
                    'office_payment_unavailable' => 'Khoản thu đã hết hạn hoặc đã được xử lý. Vui lòng kiểm tra lại đơn.',
                    'cash_deposit_changed' => 'Số tiền cọc cần thu đã thay đổi. Vui lòng kiểm tra số tiền trên đơn.',
                    'bank_payment_pending' => 'Đã có giao dịch chuyển khoản chờ đối soát. Hãy kiểm tra giao dịch đó trước khi thu thêm tiền mặt.',
                    default => 'Đơn không còn ở trạng thái chờ xác nhận.',
                });
            }
        } catch (Throwable $exception) {
            error_log(sprintf('Staff booking confirmation failed [%s]: %s', get_class($exception), $exception->getMessage()));
            flash('error', 'Không thể xác nhận đơn. Hãy kiểm tra lại kết nối và cấu trúc cơ sở dữ liệu.');
        }

        redirect('/staff/bookings/' . (int) $id);
    }

    public function rejectBooking(string $rawId): void
    {
        $user = StaffMiddleware::handle();
        verify_csrf();
        $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) { $this->showNotFound(); return; }
        try {
            $result = (new Booking(Database::connection()))->staffReject((int) $id, (int) $user['id'], (string) ($_POST['reason'] ?? ''));
            if ($result === 'rejected') flash('success', 'Đã từ chối đơn và lưu lý do vào lịch sử.');
            elseif ($result === 'not_pending') flash('error', 'Chỉ đơn đang chờ xử lý mới có thể bị từ chối.');
            else { flash('error', 'Không tìm thấy đơn đặt tour.'); redirect('/staff/bookings'); }
        } catch (DomainException $exception) {
            flash('error', $exception->getMessage());
        } catch (Throwable $exception) {
            error_log(sprintf('Staff booking rejection failed [%s]: %s', get_class($exception), $exception->getMessage()));
            flash('error', 'Không thể từ chối đơn do lỗi cơ sở dữ liệu.');
        }
        redirect('/staff/bookings/' . (int) $id);
    }

    private function showNotFound(): void
    {
        http_response_code(404);
        view('staff/not-found');
    }

    private function showDatabaseError(Throwable $exception): void
    {
        error_log(sprintf('Staff module data load failed [%s]: %s', get_class($exception), $exception->getMessage()));
        http_response_code(503);
        $environment = (string) ($_ENV['APP_ENV'] ?? getenv('APP_ENV') ?: 'local');
        view('staff/error', [
            'databaseError' => $environment === 'production' ? null : $exception->getMessage(),
        ]);
    }
}
