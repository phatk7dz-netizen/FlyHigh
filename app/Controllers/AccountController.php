<?php
declare(strict_types=1);
require_once __DIR__ . '/../Models/User.php';

final class AccountController extends ModuleController
{
    public function index(): void
    {
        AuthMiddleware::handle();
        try {
            $account = (new User(Database::connection()))->findForGoogleLink((int) $_SESSION['user']['id']);
        } catch (Throwable $e) {
            error_log(sprintf('Account page lookup failed [%s].', get_class($e)));
            flash('error', 'Không thể tải thông tin tài khoản. Vui lòng thử lại sau.');
            redirect('/tours');
        }
        if ($account === null) redirect('/login');
        view('auth/account-google', ['account' => $account]);
    }
}
