<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/Account.php';
require_once __DIR__ . '/../Models/Booking.php';

final class ClientController
{
    public function index(): void
    {
        AuthMiddleware::handle();
        RoleMiddleware::handle('customer');

        $userId = (int)$_SESSION['user']['id'];
        $account = (new Account(Database::connection()))->find($userId);
        if (!$account) {
            (new ErrorController())->notFound();
            return;
        }

        $bookings = (new Booking(Database::connection()))->forUser($userId);
        view('Cline/dashboard', ['account' => $account, 'bookings' => array_slice($bookings, 0, 3)]);
    }
}
