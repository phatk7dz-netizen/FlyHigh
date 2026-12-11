<?php
declare(strict_types=1);

final class ClientContent
{
    public function __construct(private PDO $db) {}

    public function articles(int $limit = 24): array
    {
        return $this->db->query("SELECT p.id, p.title, p.thumbnail, p.summary,
                t.id AS tour_id, d.id AS destination_id, d.name AS destination,
                COALESCE(p.thumbnail, (SELECT image_url FROM tour_images WHERE tour_id = t.id ORDER BY is_primary DESC, id LIMIT 1), d.image) AS display_thumbnail
            FROM posts p
            LEFT JOIN tours t ON t.id = p.tour_id AND t.status = 'active'
            LEFT JOIN destinations d ON d.id = t.destination_id
            WHERE p.status = 'published' ORDER BY p.id DESC LIMIT " . max(0, $limit))->fetchAll();
    }

    public function article(int $id): ?array
    {
        $query = $this->db->prepare("SELECT id, tour_id, title, thumbnail, summary, content FROM posts
            WHERE id = ? AND status = 'published'");
        $query->execute([$id]);
        return $query->fetch() ?: null;
    }

    public function reviews(?int $tourId = null, int $limit = 24): array
    {
        $sql = "SELECT r.rating, r.content, r.created_at, u.full_name, t.name AS tour_name
            FROM reviews r
            JOIN bookings b ON b.id = r.booking_id
            JOIN users u ON u.id = b.user_id
            JOIN tour_departures d ON d.id = b.departure_id
            JOIN tours t ON t.id = d.tour_id
            WHERE r.status IN ('visible', 'published') AND r.rating BETWEEN 1 AND 5 AND t.status = 'active'";
        if ($tourId !== null) $sql .= ' AND t.id = ?';
        $query = $this->db->prepare($sql . ' ORDER BY r.id DESC LIMIT ' . max(0, $limit));
        $query->execute($tourId === null ? [] : [$tourId]);
        return $query->fetchAll();
    }

    public function policySettings(): array
    {
        return $this->db->query("SELECT setting_key, setting_value FROM system_settings
            WHERE setting_key IN ('deposit_percent', 'deposit_deadline_hours', 'balance_deadline_days_before_departure', 'minimum_booking_advance_days')")
            ->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function contactSettings(): array
    {
        return $this->db->query("SELECT setting_key, setting_value FROM system_settings
            WHERE setting_key IN ('company_phone', 'company_email', 'company_address', 'office_hours')")
            ->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function refundPolicies(): array
    {
        require_once __DIR__ . '/CancellationPolicy.php';
        return (new CancellationPolicy($this->db))->all(true);
    }

    public function cancellationConditions(): array
    {
        return $this->db->query("SELECT t.name, c.min_days_before, c.require_reason, c.allow_after_departure
            FROM cancellation_conditions c
            JOIN cancellation_policies p ON p.id = c.policy_id
            JOIN tours t ON t.id = c.tour_id
            WHERE c.status = 'active' AND p.status = 'active' AND t.status = 'active'
            ORDER BY t.name, c.id")->fetchAll();
    }

    public function supportRequests(int $userId): array
    {
        $query = $this->db->prepare('SELECT id, request_type, content, status, staff_note, created_at
            FROM support_requests WHERE user_id = ? ORDER BY id DESC LIMIT 20');
        $query->execute([$userId]);
        return $query->fetchAll();
    }

    public function requestSupport(int $userId, string $type, string $content): bool
    {
        $query = $this->db->prepare("INSERT INTO support_requests
            (user_id, request_type, content, contact_name, contact_email, contact_phone, status)
            SELECT id, ?, ?, full_name, email, phone, 'pending' FROM users WHERE id = ? AND status = 'active'");
        $query->execute([$type, $content, $userId]);
        return $query->rowCount() === 1;
    }
}
