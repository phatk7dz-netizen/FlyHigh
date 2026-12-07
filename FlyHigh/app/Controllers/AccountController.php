<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/Account.php';

final class AccountController
{
    public function index(): void
    {
        AuthMiddleware::handle();
        $account = (new Account(Database::connection()))->find((int)$_SESSION['user']['id']);
        if (!$account) {
            (new ErrorController())->notFound();
            return;
        }
        view('account', ['account' => $account]);
    }

    public function update(): void
    {
        AuthMiddleware::handle();
        verify_csrf();
        $name = input_text($_POST, 'full_name');
        $phone = input_text($_POST, 'phone');
        $address = input_text($_POST, 'address');
        $birthDate = input_text($_POST, 'birth_date');
        $gender = input_text($_POST, 'gender');
        if ($name === '' || !text_fits($name, 150) || !text_fits($address, 255)
            || ($phone !== '' && !valid_phone($phone))) {
            flash('error', 'Vui lòng kiểm tra họ tên, số điện thoại và địa chỉ.');
            redirect('/account');
        }
        if ($birthDate !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $birthDate) || $birthDate > date('Y-m-d'))) {
            flash('error', 'Ngày sinh không hợp lệ.');
            redirect('/account');
        }
        if ($gender !== '' && !in_array($gender, ['male', 'female', 'other'], true)) {
            flash('error', 'Giới tính không hợp lệ.');
            redirect('/account');
        }
        (new Account(Database::connection()))->update((int)$_SESSION['user']['id'], $name, $phone, $address, $birthDate, $gender);
        $_SESSION['user']['name'] = $name;
        flash('success', 'Đã cập nhật hồ sơ.');
        redirect('/account');
    }
}
