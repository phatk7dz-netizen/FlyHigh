<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/Account.php';
require_once __DIR__ . '/../Models/Booking.php';

function client_controller_index(): void
{
    auth_middleware_handle();
    role_middleware_handle('customer');

    $userId = (int)$_SESSION['user']['id'];
    $account = account_find(db_connection(), $userId);
    if (!$account) {
        error_controller_not_found();
        return;
    }

    $bookings = booking_for_user(db_connection(), $userId);
    view('Cline/dashboard', ['account' => $account, 'bookings' => array_slice($bookings, 0, 3)]);
}
