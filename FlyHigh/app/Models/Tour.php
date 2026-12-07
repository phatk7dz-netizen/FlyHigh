<?php
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/GuestContent.php';

class Tour
{
    private const OPEN_DEPARTURE = "d.status IN ('open', 'available') AND d.departure_date > CURDATE() AND (d.booking_deadline IS NULL OR d.booking_deadline > NOW()) AND d.capacity > d.booked_seats";

    public function __construct(private PDO $db) {}

    public function departure(int $id): ?array
    {
        $query = $this->db->prepare("SELECT d.*, t.name AS tour_name, GREATEST(CAST(d.capacity AS SIGNED) - CAST(d.booked_seats AS SIGNED), 0) AS seats_left, (" . self::OPEN_DEPARTURE . ") AS available FROM tour_departures d JOIN tours t ON t.id = d.tour_id WHERE d.id = ? AND t.status = 'active'");
        $query->execute([$id]);
        $departure=$query->fetch();
        if(!$departure)return null;
        $earliest=date('Y-m-d',strtotime('+'.self::minimumDays().' days'));
        if($departure['departure_date']<$earliest)$departure['available']=false;
        return $departure;
    }
    public static function all(string $keyword = '', ?int $id = null): array
    {
        $db = Database::connection();
        $query = $db->prepare(
            'SELECT t.id, t.name AS title, d.name AS location, t.duration_days AS days,
                    t.description, t.included_services, t.excluded_services, t.notes,
                    COALESCE((SELECT image_url FROM tour_images WHERE tour_id = t.id
                              ORDER BY is_primary DESC, id LIMIT 1), d.image) AS image
             FROM tours t JOIN destinations d ON t.destination_id = d.id
             WHERE t.status = :status AND (:allTours = 1 OR t.id = :id)
               AND (t.name LIKE :tourKeyword ESCAPE \'!\' OR d.name LIKE :destinationKeyword ESCAPE \'!\')
             ORDER BY t.id'
        );
        $pattern = '%' . strtr($keyword, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $query->execute(['status' => 'active', 'allTours' => $id === null ? 1 : 0, 'id' => $id,
            'tourKeyword' => $pattern, 'destinationKeyword' => $pattern]);
        $tours = $query->fetchAll();

        $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Bangkok'));
        $minDays = self::minimumDays();
        $departures = $db->prepare(
            "SELECT id, departure_date AS date, return_date AS endDate,
                    GREATEST(0, CAST(capacity AS SIGNED) - booked_seats) AS seats,
                    adult_price AS price, child_price AS childPrice
             FROM tour_departures
            WHERE tour_id = :id AND status IN ('open', 'available') AND departure_date >= :earliest
               AND (booking_deadline IS NULL OR booking_deadline >= :now)
             ORDER BY departure_date, id"
        );
        foreach ($tours as &$tour) {
            $departures->execute([
                'id' => $tour['id'],
                'earliest' => $now->modify('+' . $minDays . ' days')->format('Y-m-d'),
                'now' => $now->format('Y-m-d H:i:s'),
            ]);
            $tour['departures'] = $departures->fetchAll();
            $tour += $tour['departures'][0] ?? [];
            if (self::isOpen($tour)) {
                $tour['price'] = min(array_column($tour['departures'], 'price'));
            }
        }
        return $tours;
    }

    public static function destinations(): array
    {
        return Database::connection()->query('SELECT name AS location, image FROM destinations ORDER BY id')->fetchAll();
    }

    public static function itinerary(int $id): array
    {
        $query = Database::connection()->prepare(
            'SELECT day_number, title, description FROM tour_itineraries WHERE tour_id = :id ORDER BY day_number, id'
        );
        $query->execute(['id' => $id]);
        return $query->fetchAll();
    }

    public static function isOpen(array $tour): bool
    {
        return $tour['departures'] !== [];
    }

    public static function minimumDays(): int
    {
        $value = filter_var(GuestContent::settings()['min_booking_days_before_departure'] ?? 3,
            FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 365]]);
        return $value === false ? 3 : $value;
    }

    public static function images(int $id): array
    {
        $query = Database::connection()->prepare('SELECT image_url FROM tour_images WHERE tour_id = ? ORDER BY is_primary DESC, id');
        $query->execute([$id]);
        return $query->fetchAll(PDO::FETCH_COLUMN);
    }
}
