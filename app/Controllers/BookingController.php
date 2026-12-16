<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/Booking.php';
require_once __DIR__ . '/../Models/Account.php';
require_once __DIR__ . '/../Models/Tour.php';
require_once __DIR__ . '/../Services/OtpMailer.php';

function booking_controller_index(): void
{
    auth_middleware_handle();
    view('bookings/index', ['bookings' => booking_for_user(db_connection(), booking_controller_user_id())]);
}

function booking_controller_show(string $id): void
{
    auth_middleware_handle();
    $booking = ctype_digit($id) ? booking_detail(db_connection(), booking_controller_user_id(), (int)$id) : null;
    if (!$booking) {
        error_controller_not_found();
        return;
    }
    view('bookings/show', ['booking' => $booking]);
}

function booking_controller_form(string $id): void
{
    booking_controller_checkout($id);
}

function booking_controller_store(string $id): void
{
    booking_controller_checkout($id, true);
}

function booking_controller_checkout(string $id, bool $submit = false): void
{
    if ($submit) {
        auth_middleware_handle();
    } elseif (auth_middleware_current_user() === null) {
        if (ctype_digit($id)) $_SESSION['checkout_departure'] = $id;
        unset($_SESSION['user']);
        redirect('/login');
    }
    if ($submit) {
        verify_csrf();
    }
    $db = db_connection();
    $departure = ctype_digit($id) ? tour_departure($db, (int)$id) : null;
    $account = account_find($db, booking_controller_user_id());
    if (!$departure || !$account) {
        error_controller_not_found();
        return;
    }

    $nonce = $submit ? input_text($_POST, 'nonce') : bin2hex(random_bytes(12));
    $signature = hash_hmac('sha256', $id . ':' . $nonce, csrf_token());
    $contactName = $submit ? input_text($_POST, 'contact_name') : $account['full_name'];
    $email = $submit ? input_text($_POST, 'contact_email', false) : $account['email'];
    $phone = $submit ? input_text($_POST, 'contact_phone', false) : ($account['phone'] ?? '');
    $adults = $submit ? input_text($_POST, 'adult_count') : '1';
    $children = $submit ? input_text($_POST, 'child_count') : '0';
    $paymentMethod = $submit && array_key_exists('payment_method', $_POST) ? input_text($_POST, 'payment_method') : 'qr';
    $vehicleFields = array_fill_keys(['vehicle_type_id', 'pickup_location', 'dropoff_location', 'pickup_time'], '');
    if ($submit) {
        foreach ($vehicleFields as $field => $value) $vehicleFields[$field] = input_text($_POST, $field);
    }
    $vehicleOptions = booking_vehicle_options($db);
    $error = null;
    if ($submit) {
        if (!preg_match('/^[a-f0-9]{24}$/D', $nonce)
            || !hash_equals($signature, input_text($_POST, 'signature'))) {
            http_response_code(400);
            $error = 'Phiên đặt tour không hợp lệ. Vui lòng mở lại trang đặt tour.';
            $nonce = bin2hex(random_bytes(12));
            $signature = hash_hmac('sha256', $id . ':' . $nonce, csrf_token());
        } elseif (!valid_person_name($contactName)) {
            http_response_code(422);
            $error = 'Họ tên người liên hệ cần từ 2 đến 100 ký tự, gồm chữ cái, dấu cách hoặc gạch nối.';
            form_remember_errors(['contact_name' => $error]);
        } elseif (!valid_phone($phone)) {
            http_response_code(422);
            $error = 'Số điện thoại phải có 10 chữ số, bắt đầu bằng 03, 05, 07, 08 hoặc 09.';
            form_remember_errors(['contact_phone' => $error]);
        } elseif (!valid_email($email)) {
            http_response_code(422);
            $error = 'Nhập địa chỉ email hợp lệ và không có khoảng trắng.';
            form_remember_errors(['contact_email' => $error]);
        } elseif (!ctype_digit($adults) || (int)$adults < 1 || (int)$adults > 50
            || !ctype_digit($children) || (int)$children > 50
            || (int)$adults + (int)$children > min(50, (int)$departure['seats_left'])) {
            http_response_code(422);
            $error = 'Mỗi đơn cần ít nhất một người lớn, tối đa 50 khách và không vượt quá số chỗ còn lại.';
            form_remember_errors([!ctype_digit($adults) || (int) $adults < 1 || (int) $adults > 50 ? 'adult_count' : 'child_count' => $error]);
        } elseif (!in_array($paymentMethod, ['qr', 'office'], true)) {
            http_response_code(422);
            $error = 'Vui lòng chọn phương thức thanh toán hợp lệ.';
            form_remember_errors(['payment_method' => $error]);
        } else {
            try {
                $vehicle = booking_controller_parse_vehicle($vehicleFields);
                $representative = [['name' => $contactName, 'birth_date' => null, 'gender' => null]];
                $booking = booking_create($db, booking_controller_user_id(), (int)$id,
                    [$contactName, $phone, $email], $representative, (int)$adults, (int)$children,
                    'FH-' . strtoupper($nonce), $vehicle, $paymentMethod === 'office');
                $notification = booking_notification_details($db, $booking, booking_controller_user_id());
                if ($notification) otp_mailer_send_booking_placed($notification);
                if (booking_takes_office_payment($db, $booking)) {
                    flash('success', 'Đã gửi yêu cầu đặt tour. Nhân viên sẽ xác nhận sau khi nhận đủ tiền cọc tại văn phòng.');
                    redirect('/bookings/' . $booking);
                }
                flash('success', 'Đã gửi đơn đặt tour.');
                redirect('/payments/' . $booking);
            } catch (FormInputException $exception) {
                $field = $exception->field;
                http_response_code(in_array($field, ['vehicle_type_id', 'pickup_location', 'dropoff_location', 'pickup_time'], true) ? 422 : 409);
                $error = $exception->getMessage();
                form_remember_errors([$field => $error]);
            } catch (DomainException $exception) {
                http_response_code(409);
                $error = $exception->getMessage();
            }
        }
    }
    view('bookings/form', compact('departure', 'nonce', 'signature', 'contactName', 'email', 'phone', 'children',
        'adults', 'vehicleFields', 'vehicleOptions', 'paymentMethod', 'error'));
}

function booking_controller_parse_vehicle(array $fields): ?array
{
    if (!array_filter($fields, static fn(string $value): bool => $value !== '')) return null;
    $type = filter_var($fields['vehicle_type_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($type === false) throw new FormInputException('vehicle_type_id', 'Chọn loại xe cho yêu cầu đưa đón.');
    $pickup = $fields['pickup_location'];
    $dropoff = $fields['dropoff_location'];
    $timestamp = $fields['pickup_time'];
    if ($pickup === '' || !text_fits($pickup, 190)) throw new FormInputException('pickup_location', 'Nhập điểm đón, tối đa 190 ký tự.');
    if ($dropoff === '' || !text_fits($dropoff, 190)) throw new FormInputException('dropoff_location', 'Nhập điểm trả, tối đa 190 ký tự.');
    if (!valid_local_datetime($timestamp)) throw new FormInputException('pickup_time', 'Nhập ngày và giờ đón hợp lệ.');
    return ['type_id' => $type, 'pickup' => $pickup, 'dropoff' => $dropoff, 'time' => str_replace('T', ' ', $timestamp) . ':00'];
}

function booking_controller_cancel(string $id): void
{
    auth_middleware_handle();
    verify_csrf();
    $db = db_connection();
    if (!ctype_digit($id) || !booking_detail($db, booking_controller_user_id(), (int)$id)) {
        error_controller_not_found();
        return;
    }
    $reason = input_text($_POST, 'reason');
    if ($reason === '' || !text_fits($reason, 1000)) {
        form_error('reason', 'Vui lòng nhập lý do hủy, tối đa 1.000 ký tự.');
    } elseif (booking_request_cancellation($db, booking_controller_user_id(), (int)$id, $reason)) {
        $notification = booking_notification_details($db, (int)$id, booking_controller_user_id());
        $cancellationNoticeSent = $notification && otp_mailer_send_cancellation_request($notification);
        if (!$cancellationNoticeSent) {
            flash('error', 'Cancellation request was submitted, but its email could not be sent. Check the PHP mail log.');
        }
        flash('success', 'Đã gửi yêu cầu hủy. Bạn có thể theo dõi kết quả tại đây.');
    } else {
        flash('error', 'Đơn này hiện không thể gửi thêm yêu cầu hủy.');
    }
    redirect('/bookings/' . (int)$id);
}

function booking_controller_review(string $id): void
{
    role_middleware_handle('customer');
    verify_csrf();
    if (!ctype_digit($id)) {
        error_controller_not_found();
        return;
    }
    $rating = input_text($_POST, 'rating');
    $content = input_text($_POST, 'content');
    $redirect = '/bookings/' . (int) $id;
    if (!in_array($rating, ['1', '2', '3', '4', '5'], true)) {
        form_error('rating', 'Chọn số sao từ 1 đến 5.');
    } elseif ($content === '' || !text_fits($content, 1000)) {
        form_error('content', 'Nhập bình luận, tối đa 1.000 ký tự.');
    } elseif (booking_submit_review(db_connection(), booking_controller_user_id(), (int) $id, (int) $rating, $content)) {
        flash('success', 'Cảm ơn bạn đã gửi đánh giá.');
    } else {
        flash('error', 'Chỉ đơn của bạn đã hoàn tất và chưa được đánh giá mới có thể gửi đánh giá.');
    }
    redirect($redirect);
}

function booking_controller_user_id(): int
{
    return (int)$_SESSION['user']['id'];
}
