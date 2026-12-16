<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/Account.php';

function account_controller_index(): void
{
    auth_middleware_handle();
    $account = account_find(db_connection(), (int)$_SESSION['user']['id']);
    if (!$account) {
        error_controller_not_found();
        return;
    }
    view('account', ['account' => $account]);
}

function account_controller_update(): void
{
    auth_middleware_handle();
    verify_csrf();
    $name = input_text($_POST, 'full_name');
    $phone = input_text($_POST, 'phone', false);
    $address = input_text($_POST, 'address');
    $birthDate = input_text($_POST, 'birth_date');
    $gender = input_text($_POST, 'gender');
    $errors = [];
    if (!valid_person_name($name)) $errors['full_name'] = 'Họ tên cần từ 2 đến 100 ký tự, gồm chữ cái, dấu cách hoặc gạch nối.';
    if ($phone !== '' && !valid_phone($phone)) $errors['phone'] = 'Số điện thoại phải có 10 chữ số, bắt đầu bằng 03, 05, 07, 08 hoặc 09.';
    if ($address !== '' && (!text_fits($address, 255) || !preg_match('/\A.{5,}\z/us', $address))) {
        $errors['address'] = 'Địa chỉ cần từ 5 đến 255 ký tự.';
    }
    if ($birthDate !== '' && (!valid_iso_date($birthDate) || $birthDate > date('Y-m-d'))) $errors['birth_date'] = 'Ngày sinh phải hợp lệ và không ở tương lai.';
    if (!in_array($gender, ['', 'male', 'female', 'other'], true)) $errors['gender'] = 'Giới tính không hợp lệ.';
    if ($errors) {
        form_remember_errors($errors);
        flash('error', reset($errors));
        redirect('/account');
    }
    account_update(db_connection(), (int) $_SESSION['user']['id'], $name, $phone, $address,
        $birthDate === '' ? null : $birthDate, $gender === '' ? null : $gender);
    $_SESSION['user']['name'] = $name;
    flash('success', 'Đã cập nhật hồ sơ.');
    redirect('/account');
}
