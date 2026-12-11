<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/BookingRules.php';

final class Tour
{
    public function __construct(private PDO $db) {}

    private function openDeparture(): string
    {
        $rules = BookingRules::load($this->db);
        return "d.status IN ('open', 'available') AND d.departure_date > CURDATE()
            AND d.departure_date >= DATE_ADD(CURDATE(), INTERVAL {$rules->advanceDays} DAY)
            AND DATE_SUB(d.departure_date, INTERVAL {$rules->balanceDays} DAY) > NOW()
            AND (d.booking_deadline IS NULL OR d.booking_deadline > NOW()) AND d.capacity > d.booked_seats";
    }

    public function all(string $search = '', ?int $limit = null, array $filters = []): array
    {
        $params = [];
        $departurePredicates = [$this->openDeparture()];
        foreach ([
            'min' => 'd.adult_price >= ?', 'max' => 'd.adult_price <= ?',
            'departure' => 'd.departure_date >= ?', 'guests' => 'd.capacity - d.booked_seats >= ?',
        ] as $key => $predicate) {
            if (($filters[$key] ?? '') === '') continue;
            $departurePredicates[] = $predicate;
            $params[] = $filters[$key];
        }
        $departureWhere = implode(' AND ', $departurePredicates);
        $sql = "SELECT t.*, destination.name AS destination, destination.image AS destination_image,
                (SELECT image_url FROM tour_images WHERE tour_id = t.id ORDER BY is_primary DESC, id LIMIT 1) AS image,
                upcoming.from_price, upcoming.next_departure
            FROM tours t JOIN destinations destination ON destination.id = t.destination_id
            LEFT JOIN (
                SELECT d.tour_id, MIN(d.adult_price) AS from_price, MIN(d.departure_date) AS next_departure
                FROM tour_departures d WHERE {$departureWhere} GROUP BY d.tour_id
            ) upcoming ON upcoming.tour_id = t.id
            WHERE t.status = 'active'";
        if (count($departurePredicates) > 1) $sql .= ' AND upcoming.tour_id IS NOT NULL';
        if ($search !== '') {
            $sql .= ' AND (t.name LIKE ? OR destination.name LIKE ?)';
            $params[] = "%{$search}%";
            $params[] = "%{$search}%";
        }
        if (($filters['destination'] ?? '') !== '') {
            $sql .= ' AND destination.id = ?';
            $params[] = $filters['destination'];
        }
        if (($filters['days'] ?? '') !== '') {
            $sql .= ' AND t.duration_days = ?';
            $params[] = $filters['days'];
        }
        $sql .= match ($filters['sort'] ?? 'date') {
            'price-asc' => ' ORDER BY upcoming.from_price IS NULL, upcoming.from_price, t.id DESC',
            'price-desc' => ' ORDER BY upcoming.from_price IS NULL, upcoming.from_price DESC, t.id DESC',
            default => ' ORDER BY upcoming.next_departure IS NULL, upcoming.next_departure, t.id DESC',
        };
        if ($limit !== null) $sql .= ' LIMIT ' . max(0, $limit);
        $query = $this->db->prepare($sql);
        $query->execute($params);
        return $query->fetchAll();
    }

    public function destinations(): array
    {
        return $this->db->query("SELECT d.id, d.name, d.image, d.description, COUNT(t.id) AS tour_count
            FROM destinations d LEFT JOIN tours t ON t.destination_id = d.id AND t.status = 'active'
            GROUP BY d.id, d.name, d.image, d.description ORDER BY tour_count DESC, d.name")->fetchAll();
    }

    public function find(int $id): ?array
    {
        $query = $this->db->prepare("SELECT t.*, d.name AS destination, d.image AS destination_image FROM tours t
            JOIN destinations d ON d.id = t.destination_id WHERE t.id = ? AND t.status = 'active'");
        $query->execute([$id]);
        $tour = $query->fetch();
        if (!$tour) {
            return null;
        }
        $tour['notes'] = $tour['notes'] ?? null;

        $query = $this->db->prepare('SELECT day_number, title, description FROM tour_itineraries WHERE tour_id = ? ORDER BY day_number, id');
        $query->execute([$id]);
        $tour['itineraries'] = $query->fetchAll();
        $query = $this->db->prepare('SELECT d.*, d.capacity - d.booked_seats AS seats_left
            FROM tour_departures d WHERE d.tour_id = ? AND ' . $this->openDeparture() . ' ORDER BY d.departure_date, d.id');
        $query->execute([$id]);
        $tour['departures'] = $query->fetchAll();
        $query = $this->db->prepare('SELECT image_url FROM tour_images WHERE tour_id = ? ORDER BY is_primary DESC, id');
        $query->execute([$id]);
        $tour['photos'] = $query->fetchAll(PDO::FETCH_COLUMN);
        return $tour;
    }

    public function departure(int $id): ?array
    {
        $query = $this->db->prepare("SELECT d.*, t.name AS tour_name, destination.name AS tour_destination,
            destination.image AS destination_image,
            (SELECT image_url FROM tour_images WHERE tour_id = t.id ORDER BY is_primary DESC, id LIMIT 1) AS tour_image,
            GREATEST(CAST(d.capacity AS SIGNED) - CAST(d.booked_seats AS SIGNED), 0) AS seats_left,
            (" . $this->openDeparture() . ") AS available
            FROM tour_departures d JOIN tours t ON t.id = d.tour_id
            JOIN destinations destination ON destination.id = t.destination_id
            WHERE d.id = ? AND t.status = 'active'");
        $query->execute([$id]);
        return $query->fetch() ?: null;
    }
}
