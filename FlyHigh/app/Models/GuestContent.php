<?php
require_once __DIR__ . '/Database.php';

final class GuestContent
{
    public static function settings(): array
    {
        static $settings;
        return $settings ??= Database::connection()->query(
            'SELECT setting_key, setting_value FROM system_settings'
        )->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public static function reviews(?int $tourId = null): array
    {
        $db = Database::connection();
        $hasDate = (bool) $db->query("SHOW COLUMNS FROM reviews LIKE 'created_at'")->fetch();
        $date = $hasDate ? 'r.created_at' : 'NULL';
        $sql = "SELECT r.rating, r.content, u.full_name, $date AS created_at
                FROM reviews r JOIN bookings b ON b.id = r.booking_id
                JOIN users u ON u.id = b.user_id JOIN tour_departures td ON td.id = b.departure_id
                JOIN tours t ON t.id = td.tour_id
                WHERE r.status = 'visible' AND r.rating BETWEEN 1 AND 5 AND t.status = 'active'";
        $params = [];
        if ($tourId !== null) {
            $sql .= ' AND t.id = :id';
            $params['id'] = $tourId;
        }
        $query = $db->prepare($sql . ' ORDER BY r.id DESC' . ($tourId === null ? ' LIMIT 3' : ''));
        $query->execute($params);
        return $query->fetchAll();
    }

    public static function refundPolicies(): array
    {
        return Database::connection()->query(
            'SELECT days_before, refund_percent, applies_to FROM cancellation_policies ORDER BY days_before DESC'
        )->fetchAll();
    }

    public static function cancellationConditions(): array
    {
        return Database::connection()->query(
            "SELECT t.name, c.min_days_before, c.require_reason, c.allow_after_departure,
                    c.allowed_booking_status, c.allowed_payment_status
             FROM cancellation_conditions c JOIN tours t ON t.id = c.tour_id
             WHERE c.status = 'active' AND t.status = 'active' ORDER BY t.name, c.id"
        )->fetchAll();
    }
}