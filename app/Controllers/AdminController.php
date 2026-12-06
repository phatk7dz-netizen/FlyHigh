<?php
declare(strict_types=1);

final class AdminController
{
    public function index(): void
    {
        RoleMiddleware::handle('admin');

        $db = Database::connection();
        $stats = [
            'users' => 0,
            'tours' => 0,
            'bookings' => 0,
            'revenue' => 0,
        ];
        $recentBookings = [];
        $recentUsers = [];

        $stats['users'] = (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $stats['tours'] = (int) $db->query('SELECT COUNT(*) FROM tours')->fetchColumn();
        $stats['bookings'] = (int) $db->query('SELECT COUNT(*) FROM bookings')->fetchColumn();

        $revenueQuery = $db->prepare(
            'SELECT COALESCE(SUM(total_amount), 0)
             FROM bookings
             WHERE payment_status = :status'
        );
        $revenueQuery->execute(['status' => 'paid']);
        $stats['revenue'] = (float) $revenueQuery->fetchColumn();

        $recentBookings = $db->query(
            'SELECT b.id, b.booking_code, b.status, b.payment_status, b.total_amount, b.created_at,
                    u.full_name
             FROM bookings b
             LEFT JOIN users u ON u.id = b.user_id
             ORDER BY b.created_at DESC, b.id DESC
             LIMIT 5'
        )->fetchAll();

        $recentUsers = $db->query(
            'SELECT u.full_name, u.email, u.created_at, r.name AS role
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             ORDER BY u.created_at DESC, u.id DESC
             LIMIT 5'
        )->fetchAll();

        view('admin/dashboard', [
            'stats' => $stats,
            'recentBookings' => $recentBookings,
            'recentUsers' => $recentUsers,
        ]);
    }
}
