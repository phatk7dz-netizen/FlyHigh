<?php
final class ClientController
{
    public function index(): void
    {
        AuthMiddleware::handle();
        $query = Database::connection()->prepare(
            'SELECT b.id, b.booking_code, b.status, b.payment_status, b.total_amount,
                    t.name AS tour_name, d.departure_date
             FROM bookings b
             JOIN tour_departures d ON d.id = b.departure_id
             JOIN tours t ON t.id = d.tour_id
             WHERE b.user_id = ? ORDER BY b.id DESC LIMIT 5'
        );
        $query->execute([(int) $_SESSION['user']['id']]);
        $bookings = $query->fetchAll();
        $pageTitle = 'Khu vực khách hàng';
        require __DIR__ . '/../Views/client/dashboard.php';
    }
}
