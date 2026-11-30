<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/database.php';

final class Tour
{
    private const OPEN_DEPARTURE = "d.status IN ('open', 'available') AND d.departure_date > CURDATE()
        AND (d.booking_deadline IS NULL OR d.booking_deadline > NOW()) AND d.capacity > d.booked_seats";

    public function __construct(private PDO $db) {}

    public function all(string $search = ''): array
    {
        $sql = "SELECT t.*, destination.name AS destination,
            (SELECT MIN(d.adult_price) FROM tour_departures d WHERE d.tour_id = t.id AND " . self::OPEN_DEPARTURE . ") AS from_price
            FROM tours t JOIN destinations destination ON destination.id = t.destination_id
            WHERE t.status = 'active'";
        $params = [];
        if ($search !== '') {
            $sql .= ' AND (t.name LIKE ? OR destination.name LIKE ?)';
            $params = ["%{$search}%", "%{$search}%"];
        }
        $query = $this->db->prepare($sql . ' ORDER BY t.id DESC');
        $query->execute($params);
        return $query->fetchAll();
    }

    public function find(int $id): ?array
    {
        $query = $this->db->prepare("SELECT t.*, d.name AS destination FROM tours t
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
            FROM tour_departures d WHERE d.tour_id = ? AND ' . self::OPEN_DEPARTURE . ' ORDER BY d.departure_date, d.id');
        $query->execute([$id]);
        $tour['departures'] = $query->fetchAll();
        return $tour;
    }

    public function departure(int $id): ?array
    {
        $query = $this->db->prepare("SELECT d.*, t.name AS tour_name,
            GREATEST(CAST(d.capacity AS SIGNED) - CAST(d.booked_seats AS SIGNED), 0) AS seats_left,
            (" . self::OPEN_DEPARTURE . ") AS available
            FROM tour_departures d JOIN tours t ON t.id = d.tour_id WHERE d.id = ? AND t.status = 'active'");
        $query->execute([$id]);
        return $query->fetch() ?: null;
    }
}
