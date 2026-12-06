<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/Booking.php';
require_once __DIR__ . '/../Models/Account.php';
require_once __DIR__ . '/../Models/Tour.php';

final class BookingController
{
    public function index(): void
    {
        AuthMiddleware::handle();
        view('bookings/index', ['bookings' => (new Booking(Database::connection()))->forUser($this->userId())]);
    }

    public function show(string $id): void
    {
        AuthMiddleware::handle();
        $booking = ctype_digit($id) ? (new Booking(Database::connection()))->detail($this->userId(), (int)$id) : null;
        if (!$booking) {
            (new ErrorController())->notFound();
            return;
        }
        view('bookings/show', ['booking' => $booking]);
    }

    public function form(string $id): void
    {
        $this->checkout($id);
    }

    public function store(string $id): void
    {
        $this->checkout($id, true);
    }

    private function checkout(string $id, bool $submit = false): void
    {
        if (!isset($_SESSION['user']) && !$submit && ctype_digit($id)) {
            $_SESSION['checkout_departure'] = $id;
        }
        AuthMiddleware::handle();
        if ($submit) {
            verify_csrf();
        }
        $db = Database::connection();
        $departure = ctype_digit($id) ? (new Tour($db))->departure((int)$id) : null;
        $account = (new Account($db))->find($this->userId());
        if (!$departure || !$account) {
            (new ErrorController())->notFound();
            return;
        }

        $nonce = $submit ? input_text($_POST, 'nonce') : bin2hex(random_bytes(12));
        $signature = hash_hmac('sha256', $id . ':' . $nonce, csrf_token());
        $contactName = $submit ? input_text($_POST, 'contact_name') : $account['full_name'];
        $email = $submit ? input_text($_POST, 'contact_email') : $account['email'];
        $phone = $submit ? input_text($_POST, 'contact_phone') : ($account['phone'] ?? '');
        $names = $submit ? input_text($_POST, 'passengers') : '';
        $adults = $submit ? input_text($_POST, 'adult_count') : '1';
        $error = null;
        if ($submit) {
            $passengers = array_values(array_filter(array_map('trim', preg_split('/\R/u', $names) ?: []),
                static fn(string $line): bool => $line !== ''));
            if (!preg_match('/^[a-f0-9]{24}$/D', $nonce)
                || !hash_equals($signature, input_text($_POST, 'signature'))) {
                http_response_code(400);
                $error = 'Phiên đặt tour không hợp lệ. Vui lòng mở lại trang đặt tour.';
                $nonce = bin2hex(random_bytes(12));
                $signature = hash_hmac('sha256', $id . ':' . $nonce, csrf_token());
            } elseif ($contactName === '' || !text_fits($contactName, 150) || !valid_phone($phone)
                || !text_fits($email, 190) || !filter_var($email, FILTER_VALIDATE_EMAIL)
                || !ctype_digit($adults) || (int)$adults < 1 || (int)$adults > count($passengers)
                || count($passengers) > 50 || array_filter($passengers, static fn(string $line): bool => !text_fits($line, 150))) {
                http_response_code(422);
                $error = 'Kiểm tra thông tin liên hệ và danh sách hành khách. Mỗi dòng nhập một họ tên, tối đa 50 khách và phải có ít nhất một người lớn.';
            } else {
                try {
                    $booking = (new Booking($db))->create($this->userId(), (int)$id,
                        [$contactName, $phone, $email], $passengers, (int)$adults, 'FH-' . strtoupper($nonce));
                    flash('success', 'Đã gửi đơn đặt tour.');
                    redirect('/payments/' . $booking);
                } catch (DomainException $exception) {
                    http_response_code(409);
                    $error = $exception->getMessage();
                }
            }
        }
        view('bookings/form', compact('departure', 'nonce', 'signature', 'contactName', 'email', 'phone', 'names', 'adults', 'error'));
    }

    public function cancel(string $id): void
    {
        AuthMiddleware::handle();
        verify_csrf();
        $model = new Booking(Database::connection());
        if (!ctype_digit($id) || !$model->detail($this->userId(), (int)$id)) {
            (new ErrorController())->notFound();
            return;
        }
        $reason = input_text($_POST, 'reason');
        if ($reason === '' || !text_fits($reason, 1000)) {
            flash('error', 'Vui lòng nhập lý do hủy, tối đa 1.000 ký tự.');
        } elseif ($model->requestCancellation($this->userId(), (int)$id, $reason)) {
            flash('success', 'Đã gửi yêu cầu hủy. Bạn có thể theo dõi kết quả tại đây.');
        } else {
            flash('error', 'Đơn này hiện không thể gửi thêm yêu cầu hủy.');
        }
        redirect('/bookings/' . (int)$id);
    }

    private function userId(): int
    {
        return (int)$_SESSION['user']['id'];
    }
}
