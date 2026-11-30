<?php
declare(strict_types=1);

final class Booking
{
    public function __construct(private PDO $db) {}

    public function create(int $userId, int $departureId, array $contact, array $passengers, int $adults, string $code): int
    {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare("SELECT d.*, t.status AS tour_status
                FROM tour_departures d JOIN tours t ON t.id = d.tour_id
                WHERE d.id = ? FOR UPDATE");
            $query->execute([$departureId]);
            $departure = $query->fetch();
            if (!$departure) {
                throw new DomainException('Đợt khởi hành không tồn tại.');
            }

            $existing = $this->db->prepare('SELECT id, departure_id FROM bookings WHERE booking_code = ? AND user_id = ?');
            $existing->execute([$code, $userId]);
            $booking = $existing->fetch();
            if ($booking && (int)$booking['departure_id'] === $departureId) {
                $this->db->commit();
                return (int)$booking['id'];
            }

            $count = count($passengers);
            $children = $count - $adults;
            $query = $this->db->prepare("UPDATE tour_departures SET booked_seats = booked_seats + ?
                WHERE id = ? AND status IN ('open', 'available') AND departure_date > CURDATE()
                AND (booking_deadline IS NULL OR booking_deadline > NOW())
                AND capacity >= booked_seats + ?");
            $query->execute([$count, $departureId, $count]);
            if ($departure['tour_status'] !== 'active' || $query->rowCount() !== 1) {
                throw new DomainException('Đợt khởi hành đã đóng hoặc không còn đủ chỗ.');
            }

            $query = $this->db->prepare('INSERT INTO bookings
                (booking_code, user_id, departure_id, contact_name, contact_phone, contact_email,
                 adult_count, child_count, adult_price, child_price, total_amount, remaining_amount)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                    CAST(? AS DECIMAL(15,2)) * ? + CAST(? AS DECIMAL(15,2)) * ?,
                    CAST(? AS DECIMAL(15,2)) * ? + CAST(? AS DECIMAL(15,2)) * ?)');
            $adultPrice = $departure['adult_price'];
            $childPrice = $departure['child_price'];
            $price = [$adultPrice, $adults, $childPrice, $children];
            $query->execute([$code, $userId, $departureId, ...$contact, $adults, $children,
                $adultPrice, $childPrice, ...$price, ...$price]);
            $id = (int)$this->db->lastInsertId();

            $query = $this->db->prepare('INSERT INTO booking_passengers (booking_id, full_name) VALUES (?, ?)');
            foreach ($passengers as $name) {
                $query->execute([$id, $name]);
            }
            $query = $this->db->prepare("INSERT INTO booking_status_histories (booking_id, new_status, changed_by)
                VALUES (?, 'pending', ?)");
            $query->execute([$id, $userId]);
            $this->db->commit();
            return $id;
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    public function forUser(int $userId): array
    {
        $query = $this->db->prepare('SELECT b.*, t.name AS tour_name, d.departure_date
            FROM bookings b JOIN tour_departures d ON d.id = b.departure_id
            JOIN tours t ON t.id = d.tour_id WHERE b.user_id = ? ORDER BY b.id DESC');
        $query->execute([$userId]);
        return $query->fetchAll();
    }

    public function detail(int $userId, int $id): ?array
    {
        $query = $this->db->prepare("SELECT b.*, t.name AS tour_name, t.id AS tour_id, d.departure_date,
            (d.departure_date > CURDATE() AND b.status IN ('pending', 'confirmed')) AS cancellable
            FROM bookings b JOIN tour_departures d ON d.id = b.departure_id
            JOIN tours t ON t.id = d.tour_id WHERE b.user_id = ? AND b.id = ?");
        $query->execute([$userId, $id]);
        $booking = $query->fetch();
        if (!$booking) {
            return null;
        }

        $query = $this->db->prepare('SELECT full_name FROM booking_passengers WHERE booking_id = ? ORDER BY id');
        $query->execute([$id]);
        $booking['passengers'] = $query->fetchAll(PDO::FETCH_COLUMN);

        $query = $this->db->prepare('SELECT status, reason, reject_reason FROM cancellation_requests
            WHERE booking_id = ? ORDER BY id DESC');
        $query->execute([$id]);
        $booking['cancellations'] = $query->fetchAll();
        return $booking;
    }

    public function requestCancellation(int $userId, int $id, string $reason): bool
    {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare('SELECT id FROM bookings WHERE id = ? AND user_id = ? FOR UPDATE');
            $query->execute([$id, $userId]);
            if (!$query->fetchColumn()) {
                $this->db->rollBack();
                return false;
            }

            $query = $this->db->prepare("INSERT INTO cancellation_requests
                (booking_id, requested_by, reason, cancel_source)
                SELECT b.id, b.user_id, ?, 'customer' FROM bookings b
                JOIN tour_departures d ON d.id = b.departure_id
                WHERE b.id = ? AND b.user_id = ? AND b.status IN ('pending', 'confirmed')
                AND d.departure_date > CURDATE()
                AND NOT EXISTS (SELECT 1 FROM cancellation_requests c
                    WHERE c.booking_id = b.id AND c.status IN ('pending', 'approved'))");
            $query->execute([$reason, $id, $userId]);
            $created = $query->rowCount() === 1;
            $this->db->commit();
            return $created;
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }
}
