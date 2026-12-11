<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/Booking.php';
require_once __DIR__ . '/../Models/Account.php';
require_once __DIR__ . '/../Models/Tour.php';
require_once __DIR__ . '/../Services/OtpMailer.php';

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
        if ($submit) {
            AuthMiddleware::handle();
        } elseif (AuthMiddleware::currentUser() === null) {
            if (ctype_digit($id)) $_SESSION['checkout_departure'] = $id;
            unset($_SESSION['user']);
            redirect('/login');
        }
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
        $adults = $submit ? input_text($_POST, 'adult_count') : '1';
        $children = $submit ? input_text($_POST, 'child_count') : '0';
        $paymentMethod = $submit && array_key_exists('payment_method', $_POST) ? input_text($_POST, 'payment_method') : 'qr';
        $vehicleFields = array_fill_keys(['vehicle_type_id', 'pickup_location', 'dropoff_location', 'pickup_time'], '');
        if ($submit) {
            foreach ($vehicleFields as $field => $value) $vehicleFields[$field] = input_text($_POST, $field);
        }
        $model = new Booking($db);
        $vehicleOptions = $model->vehicleOptions();
        $error = null;
        if ($submit) {
            $vehicle = $this->parseVehicle($vehicleFields);
            if (!preg_match('/^[a-f0-9]{24}$/D', $nonce)
                || !hash_equals($signature, input_text($_POST, 'signature'))) {
                http_response_code(400);
                $error = 'Phiên đặt tour không hợp lệ. Vui lòng mở lại trang đặt tour.';
                $nonce = bin2hex(random_bytes(12));
                $signature = hash_hmac('sha256', $id . ':' . $nonce, csrf_token());
            } elseif ($contactName === '' || !text_fits($contactName, 150) || !valid_phone($phone)
                || !text_fits($email, 190) || !filter_var($email, FILTER_VALIDATE_EMAIL)
                || !ctype_digit($adults) || (int)$adults < 1
                || !ctype_digit($children) || (int)$children < 0
                || (int)$adults + (int)$children > min(50, (int)$departure['seats_left'])) {
                http_response_code(422);
                $error = 'Kiểm tra thông tin liên hệ và hành khách. Mỗi đơn cần ít nhất một người lớn và tối đa 50 khách.';
            } elseif (!in_array($paymentMethod, ['qr', 'office'], true)) {
                http_response_code(422);
                $error = 'Vui lòng chọn phương thức thanh toán hợp lệ.';
            } elseif ($vehicleFields['vehicle_type_id'] !== '' && $vehicle === null) {
                http_response_code(422);
                $error = 'Vui lòng chọn loại xe và nhập điểm đón, điểm trả, thời gian đón hợp lệ.';
            } else {
                try {
                    $representative = [['name' => $contactName, 'birth_date' => null, 'gender' => null]];
                    $booking = $model->create($this->userId(), (int)$id,
                        [$contactName, $phone, $email], $representative, (int)$adults, (int)$children,
                        'FH-' . strtoupper($nonce), $vehicle, $paymentMethod === 'office');
                    $notification = $model->notificationDetails($booking, $this->userId());
                    if ($notification) (new OtpMailer())->sendBookingPlaced($notification);
                    if ($model->takesOfficePayment($booking)) {
                        flash('success', 'Đã gửi yêu cầu đặt tour. Nhân viên sẽ xác nhận sau khi nhận đủ tiền cọc tại văn phòng.');
                        redirect('/bookings/' . $booking);
                    }
                    flash('success', 'Đã gửi đơn đặt tour.');
                    redirect('/payments/' . $booking);
                } catch (DomainException $exception) {
                    http_response_code(409);
                    $error = $exception->getMessage();
                }
            }
        }
        view('bookings/form', compact('departure', 'nonce', 'signature', 'contactName', 'email', 'phone', 'children',
            'adults', 'vehicleFields', 'vehicleOptions', 'paymentMethod', 'error'));
    }

    private function parseVehicle(array $fields): ?array
    {
        $type = filter_var($fields['vehicle_type_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($type === false) return null;
        $pickup = $fields['pickup_location'];
        $dropoff = $fields['dropoff_location'];
        $timestamp = $fields['pickup_time'];
        if ($pickup === '' || $dropoff === '' || !text_fits($pickup, 190) || !text_fits($dropoff, 190)
            || !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}$/D', $timestamp)) return null;
        $time = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $timestamp);
        if (!$time || $time->format('Y-m-d\TH:i') !== $timestamp) return null;
        return ['type_id' => $type, 'pickup' => $pickup, 'dropoff' => $dropoff, 'time' => $time->format('Y-m-d H:i:s')];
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
            $notification = $model->notificationDetails((int)$id, $this->userId());
            $cancellationNoticeSent = $notification && (new OtpMailer())->sendCancellationRequest($notification);
            if (!$cancellationNoticeSent) {
                flash('error', 'Cancellation request was submitted, but its email could not be sent. Check the PHP mail log.');
            }
            flash('success', 'Đã gửi yêu cầu hủy. Bạn có thể theo dõi kết quả tại đây.');
        } else {
            flash('error', 'Đơn này hiện không thể gửi thêm yêu cầu hủy.');
        }
        redirect('/bookings/' . (int)$id);
    }

    public function review(string $id): void
    {
        RoleMiddleware::handle('customer');
        verify_csrf();
        if (!ctype_digit($id)) {
            (new ErrorController())->notFound();
            return;
        }
        $rating = input_text($_POST, 'rating');
        $content = input_text($_POST, 'content');
        $redirect = '/bookings/' . (int) $id;
        if (!in_array($rating, ['1', '2', '3', '4', '5'], true) || $content === '' || !text_fits($content, 2000)) {
            flash('error', 'Vui lòng chọn số sao và nhập nội dung tối đa 2.000 ký tự.');
        } elseif ((new Booking(Database::connection()))->submitReview($this->userId(), (int) $id, (int) $rating, $content)) {
            flash('success', 'Cảm ơn bạn đã gửi đánh giá.');
        } else {
            flash('error', 'Chỉ đơn của bạn đã hoàn tất và chưa được đánh giá mới có thể gửi đánh giá.');
        }
        redirect($redirect);
    }

    private function userId(): int
    {
        return (int)$_SESSION['user']['id'];
    }
}
