<?php
declare(strict_types=1);

final class Booking
{
    public function __construct(private PDO $db) {}

    public function create(int $userId, int $departureId, array $contact, array $passengers, int $adults, string $code, ?int $vehicleTypeId = null, string $pickup = '', string $dropoff = '', ?string $pickupTime = null): int
    {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare("SELECT d.*, t.status AS tour_status
                FROM tour_departures d JOIN tours t ON t.id = d.tour_id
                WHERE d.id = ? FOR UPDATE");
            $query->execute([$departureId]);
            $departure = $query->fetch();
            if (!$departure) {
                throw new DomainException('Äá»£t khá»Ÿi hÃ nh khÃ´ng tá»“n táº¡i.');
            }

            $minDays = $this->db->query("SELECT setting_value FROM system_settings WHERE setting_key='min_booking_days_before_departure'")->fetchColumn();
            $minDays = filter_var($minDays === false ? 3 : $minDays, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>365]]);
            $earliestDate = date('Y-m-d', strtotime('+' . ($minDays === false ? 3 : $minDays) . ' days'));
            if ($departure['departure_date'] < $earliestDate) {
                throw new DomainException('Lịch này đã quá sát ngày khởi hành để đặt trực tuyến.');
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
            $vehicle = null;
            if ($vehicleTypeId !== null) {
                $vehicleQuery = $this->db->prepare("SELECT id, seat_count, price FROM vehicle_types WHERE id = ? AND status = 'active' FOR UPDATE");
                $vehicleQuery->execute([$vehicleTypeId]);
                $vehicle = $vehicleQuery->fetch();
                if (!$vehicle || (int)$vehicle['seat_count'] < $count) {
                    throw new DomainException('Loại xe không phù hợp với số lượng hành khách.');
                }
            }
            $vehicleFee = $vehicle ? (float)$vehicle['price'] : 0.0;
            $query = $this->db->prepare("UPDATE tour_departures SET booked_seats = booked_seats + ?
                WHERE id = ? AND status IN ('open', 'available') AND departure_date > CURDATE()
                AND (booking_deadline IS NULL OR booking_deadline > NOW())
                AND capacity >= booked_seats + ?");
            $query->execute([$count, $departureId, $count]);
            if ($departure['tour_status'] !== 'active' || $query->rowCount() !== 1) {
                throw new DomainException('Äá»£t khá»Ÿi hÃ nh Ä‘Ã£ Ä‘Ã³ng hoáº·c khÃ´ng cÃ²n Ä‘á»§ chá»—.');
            }

            $query = $this->db->prepare('INSERT INTO bookings
                (booking_code, user_id, departure_id, contact_name, contact_phone, contact_email,
                 adult_count, child_count, adult_price, child_price, total_amount, remaining_amount)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                    CAST(? AS DECIMAL(15,2)) * ? + CAST(? AS DECIMAL(15,2)) * ? + ?,
                    CAST(? AS DECIMAL(15,2)) * ? + CAST(? AS DECIMAL(15,2)) * ? + ?)');
            $adultPrice = $departure['adult_price'];
            $childPrice = $departure['child_price'];
            $price = [$adultPrice, $adults, $childPrice, $children];
            $query->execute([$code, $userId, $departureId, ...$contact, $adults, $children,
                $adultPrice, $childPrice, ...$price, $vehicleFee, ...$price, $vehicleFee]);
            $id = (int)$this->db->lastInsertId();

            $settings = $this->db->query("SELECT setting_key,setting_value FROM system_settings WHERE setting_key IN ('deposit_deadline_hours','balance_deadline_days_before_departure')")->fetchAll(PDO::FETCH_KEY_PAIR);
            $depositHours = filter_var($settings['deposit_deadline_hours'] ?? 48, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>720]]) ?: 48;
            $balanceDays = filter_var($settings['balance_deadline_days_before_departure'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>365]]);
            $balanceDeadline = $balanceDays === false ? null : date('Y-m-d 23:59:59', strtotime($departure['departure_date'] . ' -' . $balanceDays . ' days'));
            $depositDeadline = (new DateTimeImmutable('now'))->modify('+' . $depositHours . ' hours')->format('Y-m-d H:i:s');
            $this->db->prepare('UPDATE bookings SET deposit_deadline=?, balance_deadline=? WHERE id=?')
                ->execute([$depositDeadline, $balanceDeadline, $id]);

            $amounts = $this->db->prepare('UPDATE bookings SET deposit_amount = ROUND(total_amount * 0.25, 2), remaining_amount = total_amount - ROUND(total_amount * 0.25, 2) WHERE id = ?');
            $amounts->execute([$id]);

            if ($vehicle) {
                $vehicleInsert = $this->db->prepare("INSERT INTO booking_vehicles (booking_id, vehicle_type_id, pickup_location, dropoff_location, pickup_time, transport_fee, status) VALUES (?, ?, ?, ?, ?, ?, 'requested')");
                $vehicleInsert->execute([$id, $vehicle['id'], $pickup ?: null, $dropoff ?: null, $pickupTime, $vehicleFee]);
            }

            $query = $this->db->prepare('INSERT INTO booking_passengers (booking_id, full_name, birth_date, gender) VALUES (?, ?, ?, ?)');
            foreach ($passengers as $passenger) {
                $row = is_array($passenger) ? $passenger : ['full_name'=>$passenger,'birth_date'=>null,'gender'=>null];
                $query->execute([$id, $row['full_name'], $row['birth_date'] ?: null, $row['gender'] ?: null]);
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
        $query = $this->db->prepare('SELECT b.*, t.name AS tour_name, d.departure_date,
            COALESCE((SELECT ti.image_url FROM tour_images ti WHERE ti.tour_id=t.id ORDER BY ti.is_primary DESC,ti.id LIMIT 1),dst.image) AS tour_image,
            EXISTS(SELECT 1 FROM payments p WHERE p.booking_id=b.id AND p.status IN (\'pending\',\'processing\')) AS payment_in_review
            FROM bookings b JOIN tour_departures d ON d.id = b.departure_id
            JOIN tours t ON t.id = d.tour_id JOIN destinations dst ON dst.id=t.destination_id
            WHERE b.user_id = ? ORDER BY b.id DESC');
        $query->execute([$userId]);
        return $query->fetchAll();
    }

    public function detail(int $userId, int $id): ?array
    {
        $query = $this->db->prepare("SELECT b.*, t.name AS tour_name, t.id AS tour_id, d.departure_date, d.return_date,
            COALESCE((SELECT ti.image_url FROM tour_images ti WHERE ti.tour_id=t.id ORDER BY ti.is_primary DESC,ti.id LIMIT 1),dst.image) AS tour_image,
            (d.departure_date > CURDATE() AND b.status IN ('pending', 'confirmed')) AS cancellable
            FROM bookings b JOIN tour_departures d ON d.id = b.departure_id
            JOIN tours t ON t.id = d.tour_id JOIN destinations dst ON dst.id=t.destination_id WHERE b.user_id = ? AND b.id = ?");
        $query->execute([$userId, $id]);
        $booking = $query->fetch();
        if (!$booking) {
            return null;
        }

        $query = $this->db->prepare('SELECT full_name,birth_date,gender FROM booking_passengers WHERE booking_id = ? ORDER BY id');
        $query->execute([$id]);
        $booking['passengers'] = $query->fetchAll();

        $query = $this->db->prepare('SELECT c.id,c.status,c.reason,c.reject_reason,NULL AS created_at,c.reviewed_at,
            r.paid_amount,r.refund_percent,r.proposed_amount,r.actual_amount,r.status AS refund_status,r.reject_reason AS refund_reject_reason,r.refunded_at
            FROM cancellation_requests c LEFT JOIN refunds r ON r.cancellation_request_id=c.id
            WHERE c.booking_id = ? ORDER BY c.id DESC');
        $query->execute([$id]);
        $booking['cancellations'] = $query->fetchAll();
        $query = $this->db->prepare("SELECT COALESCE(SUM(COALESCE(pt.received_amount,p.amount)),0)
            FROM payments p LEFT JOIN payment_transactions pt ON pt.payment_id=p.id
                AND pt.id=(SELECT MAX(pt2.id) FROM payment_transactions pt2 WHERE pt2.payment_id=p.id)
            WHERE p.booking_id=? AND p.status IN ('confirmed','paid','success')");
        $query->execute([$id]);
        $booking['paid_amount']=(float)$query->fetchColumn();
        $daysBefore=max(0,(int)floor((strtotime($booking['departure_date'])-strtotime(date('Y-m-d')))/86400));
        $query=$this->db->prepare('SELECT refund_percent FROM cancellation_policies WHERE days_before<=? ORDER BY days_before DESC LIMIT 1');
        $query->execute([$daysBefore]);
        $policyPercent=$query->fetchColumn();
        $booking['refund_percent']=$policyPercent===false?null:(float)$policyPercent;
        $booking['refund_estimate']=$policyPercent===false?null:round($booking['paid_amount']*(float)$policyPercent/100,2);
        $query = $this->db->prepare('SELECT bv.*, vt.name AS vehicle_type_name FROM booking_vehicles bv JOIN vehicle_types vt ON vt.id = bv.vehicle_type_id WHERE bv.booking_id = ? ORDER BY bv.id DESC');
        $query->execute([$id]);
        $booking['vehicles'] = $query->fetchAll();
        $query = $this->db->prepare('SELECT rating, content, status FROM reviews WHERE booking_id = ? ORDER BY id DESC LIMIT 1');
        $query->execute([$id]);
        $booking['review'] = $query->fetch() ?: null;
        $query = $this->db->prepare('SELECT p.payment_type,p.amount,p.method,p.status,p.due_at,pt.transfer_content,pt.note,pt.received_amount,pt.received_at,pt.verify_note FROM payments p LEFT JOIN payment_transactions pt ON pt.payment_id=p.id AND pt.id=(SELECT MAX(pt2.id) FROM payment_transactions pt2 WHERE pt2.payment_id=p.id) WHERE p.booking_id = ? ORDER BY p.id DESC');
        $query->execute([$id]);
        $booking['payments'] = $query->fetchAll();
        $query = $this->db->prepare('SELECT h.old_status,h.new_status,h.note,NULL AS created_at,u.full_name AS changed_by FROM booking_status_histories h LEFT JOIN users u ON u.id=h.changed_by WHERE h.booking_id=? ORDER BY h.id');
        $query->execute([$id]);
        $booking['status_history'] = $query->fetchAll();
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
