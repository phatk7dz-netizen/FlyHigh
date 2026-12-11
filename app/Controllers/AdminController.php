<?php
declare(strict_types=1);

final class AdminController
{
    public function index(): void
    {
        RoleMiddleware::handle('admin');

        $db = Database::connection();
        $stats = ['users'=>0,'tours'=>0,'bookings'=>0,'pending'=>0,'revenue'=>0];
        $recentBookings = [];
        $recentUsers = [];

        $stats['users'] = (int) $db->query("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE r.name='customer'")->fetchColumn();
        $stats['tours'] = (int) $db->query("SELECT COUNT(*) FROM tours WHERE status='active'")->fetchColumn();
        $stats['bookings'] = (int) $db->query("SELECT COUNT(*) FROM bookings WHERE created_at >= DATE_FORMAT(CURRENT_DATE,'%Y-%m-01') AND created_at < DATE_ADD(DATE_FORMAT(CURRENT_DATE,'%Y-%m-01'), INTERVAL 1 MONTH)")->fetchColumn();
        $stats['pending'] = (int) $db->query("SELECT COUNT(*) FROM bookings WHERE status IN ('pending','pending_confirmation')")->fetchColumn();

        $revenueQuery = $db->query("SELECT
            COALESCE((SELECT SUM(pt.amount) FROM payment_transactions pt
                WHERE pt.transaction_status='verified'
                  AND COALESCE(pt.verified_at,pt.transaction_at,pt.created_at) >= DATE_FORMAT(CURRENT_DATE,'%Y-%m-01')
                  AND COALESCE(pt.verified_at,pt.transaction_at,pt.created_at) < DATE_ADD(DATE_FORMAT(CURRENT_DATE,'%Y-%m-01'), INTERVAL 1 MONTH)),0)
            - COALESCE((SELECT SUM(COALESCE(r.actual_amount,r.refund_amount)) FROM refunds r
                WHERE r.refund_status='refunded' AND r.refunded_at >= DATE_FORMAT(CURRENT_DATE,'%Y-%m-01')
                  AND r.refunded_at < DATE_ADD(DATE_FORMAT(CURRENT_DATE,'%Y-%m-01'), INTERVAL 1 MONTH)),0) AS realized_revenue");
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
