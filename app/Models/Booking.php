<?php
declare(strict_types=1);

require_once __DIR__ . '/BookingRules.php';

final class Booking
{
    public function __construct(private PDO $db) {}

    public function create(int $userId, int $departureId, array $contact, array $representative, int $adults, int $children, string $code, ?array $vehicle = null, bool $payAtOffice = false): int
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

            $count = $adults + $children;
            if ($adults < 1 || $children < 0 || $count > 50 || count($representative) !== 1) {
                throw new DomainException('Vui lòng kiểm tra số lượng khách và thông tin người đặt tour.');
            }
            $vehicleCents = 0;
            if ($vehicle !== null) {
                $query = $this->db->prepare("SELECT price FROM vehicle_types
                    WHERE id = ? AND status = 'active' AND seat_count >= ? AND price >= 0 FOR UPDATE");
                $query->execute([$vehicle['type_id'], $count]);
                $price = $query->fetchColumn();
                if ($price === false) throw new DomainException('Loại xe đã ngừng phục vụ hoặc không đủ chỗ.');
                $vehicleCents = $this->moneyCents($price);
            }
            $rules = BookingRules::load($this->db);
            $query = $this->db->prepare("UPDATE tour_departures SET booked_seats = booked_seats + ?
                WHERE id = ? AND status IN ('open', 'available')
                AND departure_date > CURDATE() AND departure_date >= DATE_ADD(CURDATE(), INTERVAL ? DAY)
                AND DATE_SUB(departure_date, INTERVAL ? DAY) > NOW()
                AND (booking_deadline IS NULL OR booking_deadline > NOW())
                AND capacity >= booked_seats + ?");
            $query->execute([$count, $departureId, $rules->advanceDays, $rules->balanceDays, $count]);
            if ($departure['tour_status'] !== 'active' || $query->rowCount() !== 1) {
                throw new DomainException('Đợt khởi hành đã đóng hoặc không còn đủ chỗ.');
            }

            $query = $this->db->prepare('INSERT INTO bookings
                (booking_code, user_id, departure_id, contact_name, contact_phone, contact_email,
                 adult_count, child_count, adult_price, child_price, total_amount, deposit_amount,
                 remaining_amount, deposit_deadline, balance_deadline)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                    LEAST(DATE_ADD(NOW(), INTERVAL ? HOUR), DATE_SUB(?, INTERVAL ? DAY)),
                    DATE_SUB(?, INTERVAL ? DAY))');
            $adultPrice = $departure['adult_price'];
            $childPrice = $departure['child_price'];
            $totalCents = $this->moneyCents($adultPrice) * $adults + $this->moneyCents($childPrice) * $children + $vehicleCents;
            $depositPercent = $rules->depositPercent;
            if ($depositPercent <= 0) throw new DomainException('Tỷ lệ đặt cọc cần được cấu hình lớn hơn 0%.');
            $depositCents = (int) ceil($totalCents * $depositPercent / 100);
            $money = static fn(int $cents): string => intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
            $query->execute([$code, $userId, $departureId, ...$contact, $adults, $children,
                $adultPrice, $childPrice, $money($totalCents), $money($depositCents),
                $money($totalCents - $depositCents), $rules->depositHours, $departure['departure_date'], $rules->balanceDays,
                $departure['departure_date'], $rules->balanceDays]);
            $id = (int)$this->db->lastInsertId();

            if ($payAtOffice) {
                $payment = $this->db->prepare("INSERT INTO payments (booking_id,payment_type,amount,method,status,due_at)
                    SELECT id,'full',total_amount,'cash','pending',deposit_deadline FROM bookings WHERE id=?");
                $payment->execute([$id]);
            }

            $query = $this->db->prepare('INSERT INTO booking_passengers (booking_id, full_name, birth_date, gender) VALUES (?, ?, ?, ?)');
            foreach ($representative as $passenger) {
                $query->execute([$id, $passenger['name'], $passenger['birth_date'], $passenger['gender']]);
            }
            if ($vehicle !== null) {
                $query = $this->db->prepare("INSERT INTO booking_vehicles
                    (booking_id, vehicle_type_id, pickup_location, dropoff_location, pickup_time, transport_fee, status)
                    VALUES (?, ?, ?, ?, ?, ?, 'requested')");
                $query->execute([$id, $vehicle['type_id'], $vehicle['pickup'], $vehicle['dropoff'], $vehicle['time'], $money($vehicleCents)]);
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

    public function vehicleOptions(): array
    {
        return $this->db->query("SELECT id, name, seat_count, price FROM vehicle_types
            WHERE status = 'active' AND seat_count > 0 AND price >= 0 ORDER BY seat_count, id")->fetchAll();
    }

    private function moneyCents(string|int|float $value): int
    {
        $amount = number_format((float) $value, 2, '.', '');
        [$whole, $fraction] = explode('.', $amount, 2);
        return ((int) $whole * 100) + (int) $fraction;
    }

    public function forUser(int $userId): array
    {
        $query = $this->db->prepare('SELECT b.*, t.name AS tour_name, d.departure_date,
            (SELECT image_url FROM tour_images WHERE tour_id = t.id ORDER BY is_primary DESC, id LIMIT 1) AS tour_image
            FROM bookings b JOIN tour_departures d ON d.id = b.departure_id
            JOIN tours t ON t.id = d.tour_id WHERE b.user_id = ? ORDER BY b.id DESC');
        $query->execute([$userId]);
        return $query->fetchAll();
    }

    public function takesOfficePayment(int $id): bool
    {
        $query = $this->db->prepare("SELECT 1 FROM payments WHERE booking_id=? AND method='cash' AND payment_type IN ('full','balance') LIMIT 1");
        $query->execute([$id]);
        return (bool) $query->fetchColumn();
    }

    public function detail(int $userId, int $id): ?array
    {
        $query = $this->db->prepare("SELECT b.*, t.name AS tour_name, t.id AS tour_id, d.departure_date, d.return_date,
            EXISTS (SELECT 1 FROM payments p WHERE p.booking_id=b.id AND p.method='cash' AND p.payment_type IN ('full','balance')) AS office_payment,
            (SELECT image_url FROM tour_images WHERE tour_id = t.id ORDER BY is_primary DESC, id LIMIT 1) AS tour_image,
            GREATEST(b.total_amount - COALESCE((
                SELECT SUM(pt.received_amount) FROM payments p JOIN payment_transactions pt ON pt.payment_id=p.id
                WHERE p.booking_id=b.id AND pt.status='verified'
            ), 0), 0) AS outstanding_amount,
            (d.departure_date > CURDATE() AND b.status IN ('pending', 'confirmed')) AS cancellable
            FROM bookings b JOIN tour_departures d ON d.id = b.departure_id
            JOIN tours t ON t.id = d.tour_id WHERE b.user_id = ? AND b.id = ?");
        $query->execute([$userId, $id]);
        $booking = $query->fetch();
        if (!$booking) {
            return null;
        }

        $query = $this->db->prepare('SELECT full_name, birth_date, gender FROM booking_passengers WHERE booking_id = ? ORDER BY id');
        $query->execute([$id]);
        $booking['passengers'] = $query->fetchAll();

        $query = $this->db->prepare('SELECT COALESCE(c.request_status, c.status) AS status, c.reason, c.reject_reason,
                COALESCE(r.refund_status, r.status) AS refund_status,
                r.actual_amount, r.refund_percent, r.proposed_amount, r.refunded_at
            FROM cancellation_requests c LEFT JOIN refunds r
                ON r.id = (SELECT MAX(id) FROM refunds WHERE cancellation_request_id = c.id)
            WHERE c.booking_id = ? ORDER BY c.id DESC');
        $query->execute([$id]);
        $booking['cancellations'] = $query->fetchAll();
        foreach ([
            'payments' => "SELECT p.payment_type, p.amount, p.method, p.status, p.due_at,
                p.method IN ('sepay', 'qr') AND EXISTS (
                    SELECT 1 FROM payment_transactions pt
                    WHERE pt.payment_id = p.id AND pt.status = 'pending' AND pt.received_amount > 0
                ) AS awaiting_verification
                FROM payments p WHERE p.booking_id = ? ORDER BY p.id DESC",
            'vehicles' => 'SELECT vt.name, bv.pickup_location, bv.dropoff_location, bv.pickup_time, bv.transport_fee, bv.status
                FROM booking_vehicles bv JOIN vehicle_types vt ON vt.id = bv.vehicle_type_id WHERE bv.booking_id = ? ORDER BY bv.id',
        ] as $key => $sql) {
            $query = $this->db->prepare($sql);
            $query->execute([$id]);
            $booking[$key] = $query->fetchAll();
        }
        $booking['qr_payment_stages'] = $this->qrPaymentStages($booking);
        $query = $this->db->prepare('SELECT rating, content, status FROM reviews WHERE booking_id = ? ORDER BY id DESC LIMIT 1');
        $query->execute([$id]);
        $booking['review'] = $query->fetch() ?: null;
        return $booking;
    }

    public function notificationDetails(int $id, ?int $userId = null): ?array
    {
        $sql = 'SELECT b.booking_code, b.contact_name, b.contact_email, b.total_amount, b.remaining_amount, b.payment_status, b.status,
                       t.name AS tour_name, d.departure_date
                FROM bookings b JOIN tour_departures d ON d.id = b.departure_id
                JOIN tours t ON t.id = d.tour_id WHERE b.id = :id';
        if ($userId !== null) $sql .= ' AND b.user_id = :user_id';
        $query = $this->db->prepare($sql);
        $params = ['id' => $id];
        if ($userId !== null) $params['user_id'] = $userId;
        $query->execute($params);
        return $query->fetch() ?: null;
    }

    private function qrPaymentStages(array $booking): array
    {
        $total = $this->moneyCents($booking['total_amount']);
        if ($booking['office_payment'] || $total <= 0) {
            return [];
        }

        $deposit = $this->moneyCents($booking['deposit_amount']);
        if ($deposit === 0) {
            $percent = BookingRules::load($this->db)->depositPercent;
            $deposit = (int) ceil(($total / 100) * $percent / 100) * 100;
        }
        $deposit = min($total, $deposit);
        $received = $booking['payment_status'] === 'paid'
            ? $total
            : max(0, $total - $this->moneyCents($booking['outstanding_amount']));
        $awaitingVerification = array_column(
            array_filter($booking['payments'], static fn(array $payment): bool => (bool) $payment['awaiting_verification']),
            'awaiting_verification',
            'payment_type'
        );
        $closedStatus = match ($booking['status']) {
            'cancelled', 'canceled' => 'cancelled',
            'expired', 'rejected' => $booking['status'],
            default => null,
        };

        $stages = [];
        foreach (['deposit' => $deposit, 'balance' => $total - $deposit] as $type => $amount) {
            $stageReceived = min($received, $amount);
            $received -= $stageReceived;
            $status = match (true) {
                $amount === 0 => 'not_required',
                $stageReceived === $amount => 'paid',
                $closedStatus !== null => $closedStatus,
                isset($awaitingVerification[$type]) => 'verifying',
                $stageReceived > 0 => 'partial',
                default => 'unpaid',
            };
            $stages[] = [
                'type' => $type,
                'percent' => $amount * 100 / $total,
                'amount' => $this->decimalAmount($amount),
                'status' => $status,
            ];
        }
        return $stages;
    }

    public function submitReview(int $userId, int $id, int $rating, string $content): bool
    {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare("SELECT id FROM bookings WHERE id = ? AND user_id = ? AND status = 'completed' FOR UPDATE");
            $query->execute([$id, $userId]);
            if (!$query->fetchColumn()) {
                $this->db->rollBack();
                return false;
            }
            $query = $this->db->prepare('SELECT id FROM reviews WHERE booking_id = ? LIMIT 1');
            $query->execute([$id]);
            if ($query->fetchColumn()) {
                $this->db->rollBack();
                return false;
            }
            $query = $this->db->prepare("INSERT INTO reviews (booking_id, rating, content, status) VALUES (?, ?, ?, 'published')");
            $query->execute([$id, $rating, $content]);
            $this->db->commit();
            return true;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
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
                    WHERE c.booking_id = b.id AND COALESCE(c.request_status, c.status) IN ('pending', 'pending_admin', 'approved'))");
            $query->execute([$reason, $id, $userId]);
            $created = $query->rowCount() === 1;
            $this->db->commit();
            return $created;
        } catch (Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
    }

    /** Shared staff/admin read model over the same customer bookings table. */
    public function staffStatuses(): array
    {
        return $this->db->query('SELECT DISTINCT status FROM bookings ORDER BY status')->fetchAll(PDO::FETCH_COLUMN);
    }

    public function staffSummary(): array
    {
        $row = $this->db->query("SELECT COUNT(*) AS total,
            SUM(status IN ('pending','pending_confirmation')) AS pending,
            SUM(status = 'confirmed') AS confirmed,
            SUM(payment_status = 'paid') AS paid,
            SUM(status IN ('cancelled','canceled','rejected')) AS cancelled
            FROM bookings")->fetch() ?: [];
        return array_map('intval', $row + ['total'=>0,'pending'=>0,'confirmed'=>0,'paid'=>0,'cancelled'=>0]);
    }

    public function staffRecent(int $limit = 8): array
    {
        $limit = max(1, min(50, $limit));
        return $this->db->query("SELECT b.id,b.booking_code,b.contact_name,b.status,b.total_amount,b.created_at,
            COALESCE(NULLIF(u.full_name,''),b.contact_name) AS customer_name,t.name AS tour_name
            FROM bookings b LEFT JOIN users u ON u.id=b.user_id
            LEFT JOIN tour_departures d ON d.id=b.departure_id LEFT JOIN tours t ON t.id=d.tour_id
            ORDER BY b.created_at DESC,b.id DESC LIMIT {$limit}")->fetchAll();
    }

    public function staffPaginate(string $search, string $status, int $page, int $perPage = 10, string $paymentStatus = ''): array
    {
        $where = [];
        $params = [];
        if ($search !== '') {
            $where[] = '(b.booking_code LIKE ? OR b.contact_name LIKE ? OR b.contact_email LIKE ? OR u.full_name LIKE ?)';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if ($status !== '') { $where[] = 'b.status = ?'; $params[] = $status; }
        if ($paymentStatus !== '') { $where[] = 'b.payment_status = ?'; $params[] = $paymentStatus; }
        $clause = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $count = $this->db->prepare('SELECT COUNT(*) FROM bookings b LEFT JOIN users u ON u.id=b.user_id' . $clause);
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $perPage = max(1, min(100, $perPage));
        $page = max(1, $page);
        $offset = ($page - 1) * $perPage;
        $query = $this->db->prepare("SELECT b.id,b.booking_code,b.contact_name,b.contact_phone,b.status,b.payment_status,
            b.adult_count,b.child_count,b.total_amount,b.created_at,COALESCE(NULLIF(u.full_name,''),b.contact_name) AS customer_name,
            t.name AS tour_name FROM bookings b LEFT JOIN users u ON u.id=b.user_id
            LEFT JOIN tour_departures d ON d.id=b.departure_id LEFT JOIN tours t ON t.id=d.tour_id{$clause}
            ORDER BY b.created_at DESC,b.id DESC LIMIT {$perPage} OFFSET {$offset}");
        $query->execute($params);
        return ['items'=>$query->fetchAll(), 'total'=>$total];
    }

    public function staffOverduePaginate(string $search, int $page, int $perPage = 10): array
    {
        $where = ["((b.status IN ('pending','pending_confirmation') AND
                ((b.expired_at IS NOT NULL AND b.expired_at < NOW()) OR (b.deposit_deadline IS NOT NULL AND b.deposit_deadline < NOW()))
                AND b.payment_status IN ('unpaid','partial','partially_paid'))
            OR (b.status='confirmed' AND b.balance_deadline IS NOT NULL AND b.balance_deadline < NOW() AND b.payment_status IN ('partial','partially_paid')))"];
        $params = [];
        if ($search !== '') {
            $where[] = '(b.booking_code LIKE ? OR b.contact_name LIKE ? OR u.full_name LIKE ?)';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like);
        }
        $clause = ' WHERE ' . implode(' AND ', $where);
        $count = $this->db->prepare('SELECT COUNT(*) FROM bookings b LEFT JOIN users u ON u.id=b.user_id' . $clause);
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $perPage = max(1, min(100, $perPage));
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $perPage;
        $query = $this->db->prepare("SELECT b.id,b.booking_code,b.contact_name,b.contact_phone,b.status,b.payment_status,
            b.deposit_deadline,b.balance_deadline,b.total_amount,b.remaining_amount,b.created_at,
            COALESCE(NULLIF(u.full_name,''),b.contact_name) AS customer_name,t.name AS tour_name,
            CASE WHEN b.status IN ('pending','pending_confirmation') AND b.expired_at IS NOT NULL AND b.expired_at < NOW() THEN 'booking_expired'
                 WHEN b.status IN ('pending','pending_confirmation') THEN 'deposit_payment' ELSE 'balance_payment' END AS overdue_type,
            CASE WHEN b.status IN ('pending','pending_confirmation') AND b.expired_at IS NOT NULL AND b.expired_at < NOW() THEN b.expired_at
                 WHEN b.status IN ('pending','pending_confirmation') THEN b.deposit_deadline ELSE b.balance_deadline END AS overdue_at,
            EXISTS(SELECT 1 FROM payments p JOIN payment_transactions pt ON pt.payment_id=p.id
                WHERE p.booking_id=b.id AND p.payment_type='deposit' AND pt.status='pending') AS waiting_deposit_review
            FROM bookings b LEFT JOIN users u ON u.id=b.user_id LEFT JOIN tour_departures d ON d.id=b.departure_id
            LEFT JOIN tours t ON t.id=d.tour_id{$clause} ORDER BY b.created_at,b.id LIMIT {$perPage} OFFSET {$offset}");
        $query->execute($params);
        return ['items'=>$query->fetchAll(), 'total'=>$total, 'page'=>$page, 'pages'=>$pages];
    }

    public function staffFind(int $id): ?array
    {
        $query = $this->db->prepare("SELECT b.*,COALESCE(NULLIF(u.full_name,''),b.contact_name) AS customer_name,
            EXISTS (SELECT 1 FROM payments p WHERE p.booking_id=b.id AND p.method='cash' AND p.payment_type IN ('full','balance')) AS office_payment,
            b.deposit_deadline <= NOW() AS deposit_overdue,
            u.email AS account_email,u.phone AS account_phone,t.name AS tour_name,t.duration_days,
            d.departure_date,d.return_date FROM bookings b LEFT JOIN users u ON u.id=b.user_id
            LEFT JOIN tour_departures d ON d.id=b.departure_id LEFT JOIN tours t ON t.id=d.tour_id WHERE b.id=?");
        $query->execute([$id]);
        $booking = $query->fetch();
        if (!$booking) return null;
        $received = $this->verifiedCents($id);
        $booking['deposit_due'] = $this->decimalAmount(max(0, $this->moneyCents($booking['deposit_amount']) - $received));
        $booking['outstanding_amount'] = $this->decimalAmount(max(0, $this->moneyCents($booking['total_amount']) - $received));
        return $booking;
    }

    public function staffPassengers(int $id): array
    {
        $query=$this->db->prepare('SELECT full_name,birth_date,gender FROM booking_passengers WHERE booking_id=? ORDER BY id');
        $query->execute([$id]); return $query->fetchAll();
    }

    public function staffVehicles(int $id): array
    {
        $query=$this->db->prepare('SELECT vt.name AS vehicle_type,vt.seat_count,bv.pickup_location,bv.dropoff_location,
            bv.pickup_time,bv.transport_fee,bv.status FROM booking_vehicles bv
            JOIN vehicle_types vt ON vt.id=bv.vehicle_type_id WHERE bv.booking_id=? ORDER BY bv.id');
        $query->execute([$id]); return $query->fetchAll();
    }

    public function staffPayments(int $id): array
    {
        $query=$this->db->prepare("SELECT p.id AS payment_id,p.payment_type,p.amount,p.method,p.status AS payment_status,p.due_at,
            pt.id AS transaction_id,pt.status AS transaction_status,pt.submitted_at,
            CASE WHEN pt.status='verified' THEN pt.received_amount ELSE NULL END AS received_amount,
            CASE WHEN pt.status='pending' THEN pt.received_amount ELSE NULL END AS bank_reported_amount,pt.received_at,
            pt.transaction_at,pt.transfer_content,pt.note AS transaction_note,pt.verify_note,
            verifier.full_name AS verified_by_name FROM payments p
            LEFT JOIN payment_transactions pt ON pt.payment_id=p.id
            LEFT JOIN users verifier ON verifier.id=pt.verified_by WHERE p.booking_id=? ORDER BY p.id DESC,pt.id DESC");
        $query->execute([$id]); return $query->fetchAll();
    }

    public function staffStatusHistory(int $id): array
    {
        $columns=$this->db->query('SHOW COLUMNS FROM booking_status_histories')->fetchAll(PDO::FETCH_COLUMN);
        $createdAt=in_array('created_at',$columns,true)?'h.created_at':'NULL AS created_at';
        $query=$this->db->prepare("SELECT h.old_status,h.new_status,h.note,{$createdAt},u.full_name AS changed_by_name
            FROM booking_status_histories h LEFT JOIN users u ON u.id=h.changed_by WHERE h.booking_id=? ORDER BY h.id");
        $query->execute([$id]); return $query->fetchAll();
    }

    public function staffConfirm(int $id, int $staffId, bool $officeCashReceived = false, ?string $cashDepositAmount = null): string
    {
        $this->db->beginTransaction();
        try {
            $query=$this->db->prepare('SELECT status,payment_status,deposit_amount,total_amount,booking_code,deposit_deadline,balance_deadline,
                deposit_deadline <= NOW() AS deposit_overdue FROM bookings WHERE id=? FOR UPDATE');
            $query->execute([$id]);
            $booking=$query->fetch();
            if (!$booking) { $this->db->commit(); return 'missing'; }
            $pending = in_array($booking['status'], ['pending', 'pending_confirmation'], true);
            $collectingBalance = $booking['status'] === 'confirmed' && $officeCashReceived && $cashDepositAmount === null;
            if (!$pending && !$collectingBalance) { $this->db->commit(); return 'not_pending'; }
            $office = $this->db->prepare("SELECT id,amount,status,payment_type,due_at <= NOW() AS overdue
                FROM payments WHERE booking_id=? AND method='cash' AND payment_type IN ('full','balance') ORDER BY id DESC LIMIT 1 FOR UPDATE");
            $office->execute([$id]);
            $officePayment = $office->fetch();
            if ($cashDepositAmount !== null) {
                $result = $this->recordCashDeposit($id, $staffId, $booking, $officePayment ?: null, $cashDepositAmount);
                $this->db->commit();
                return $result;
            }
            if ($officePayment) {
                if (!$officeCashReceived) { $this->db->commit(); return 'office_cash_required'; }
                if ($officePayment['overdue'] || $officePayment['status'] !== 'pending'
                    || ($collectingBalance && $officePayment['payment_type'] !== 'balance')) {
                    $this->db->commit();
                    return 'office_payment_unavailable';
                }
                $reference = ($collectingBalance ? 'TM-SD-' : 'TM-') . $booking['booking_code'];
                $note = $collectingBalance ? 'Nhân viên đã nhận đủ số dư bằng tiền mặt.' : 'Nhân viên đã nhận đủ tiền mặt tại văn phòng.';
                $this->writeCashReceipt((int) $officePayment['id'], $staffId, $officePayment['amount'], $reference, $note);
                $this->db->prepare("UPDATE bookings SET payment_status='paid' WHERE id=?")->execute([$id]);
                if ($pending) $this->changeBookingStatus($id, $booking['status'], 'confirmed', $staffId, $note . ' Mã ghi nhận: ' . $reference);
                $this->db->commit();
                return $collectingBalance ? 'office_balance_received' : 'confirmed';
            }
            if (!$pending) { $this->db->commit(); return 'not_pending'; }
            $depositVerified = in_array($booking['payment_status'], ['partial', 'partially_paid', 'paid'], true);
            if ($booking['payment_status'] === 'pending' && (float) $booking['deposit_amount'] > 0) {
                $depositVerified = $this->verifiedCents($id) >= $this->moneyCents($booking['deposit_amount']);
            }
            if (!$depositVerified) { $this->db->commit(); return 'deposit_required'; }
            $this->changeBookingStatus($id,(string)$booking['status'],'confirmed',$staffId,'Nhân viên xác nhận đơn sau khi đối soát khoản đặt cọc.');
            $this->db->commit(); return 'confirmed';
        } catch (Throwable $error) { if($this->db->inTransaction())$this->db->rollBack(); throw $error; }
    }

    private function recordCashDeposit(int $id, int $staffId, array $booking, ?array $officePayment, string $shownAmount): string
    {
        if ($booking['deposit_overdue'] || ($officePayment && $officePayment['status'] !== 'pending')) {
            return 'office_payment_unavailable';
        }
        $bankEvidence = $this->db->prepare("SELECT pt.id FROM payment_transactions pt JOIN payments p ON p.id=pt.payment_id
            WHERE p.booking_id=? AND p.method <> 'cash' AND pt.status='pending' AND pt.received_amount > 0 LIMIT 1 FOR UPDATE");
        $bankEvidence->execute([$id]);
        if ($bankEvidence->fetchColumn()) return 'bank_payment_pending';

        $received = $this->verifiedCents($id);
        $total = $this->moneyCents($booking['total_amount']);
        $depositDue = min($total, $this->moneyCents($booking['deposit_amount'])) - $received;
        if ($booking['payment_status'] === 'paid' || $depositDue <= 0
            || !preg_match('/^\d{1,10}\.\d{2}$/D', $shownAmount) || $this->moneyCents($shownAmount) !== $depositDue) {
            return 'cash_deposit_changed';
        }

        $amount = $this->decimalAmount($depositDue);
        $balanceDue = $total - $received - $depositDue;
        if ($officePayment && $balanceDue === 0) {
            $paymentId = (int) $officePayment['id'];
            $this->db->prepare('UPDATE payments SET amount=? WHERE id=?')->execute([$amount, $paymentId]);
        } else {
            $payment = $this->db->prepare("INSERT INTO payments (booking_id,payment_type,amount,method,status,due_at)
                VALUES (?,'deposit',?,'cash','pending',?)");
            $payment->execute([$id, $amount, $booking['deposit_deadline']]);
            $paymentId = (int) $this->db->lastInsertId();
        }
        if ($officePayment && $balanceDue > 0) {
            $this->db->prepare("UPDATE payments SET payment_type='balance',amount=?,due_at=? WHERE id=?")
                ->execute([$this->decimalAmount($balanceDue), $booking['balance_deadline'], $officePayment['id']]);
        }
        $reference = 'TM-COC-' . $booking['booking_code'];
        $note = 'Nhân viên đã nhận tiền đặt cọc bằng tiền mặt.';
        $this->writeCashReceipt($paymentId, $staffId, $amount, $reference, $note);
        $this->db->prepare('UPDATE bookings SET payment_status=? WHERE id=?')->execute([$balanceDue > 0 ? 'partial' : 'paid', $id]);
        $this->changeBookingStatus($id, $booking['status'], 'confirmed', $staffId, $note . ' Mã ghi nhận: ' . $reference);
        return 'cash_deposit_received';
    }

    private function verifiedCents(int $id): int
    {
        $query = $this->db->prepare("SELECT COALESCE(SUM(pt.received_amount),0) FROM payments p
            JOIN payment_transactions pt ON pt.payment_id=p.id WHERE p.booking_id=? AND pt.status='verified'");
        $query->execute([$id]);
        return $this->moneyCents((string) $query->fetchColumn());
    }

    private function decimalAmount(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function writeCashReceipt(int $paymentId, int $staffId, string $amount, string $reference, string $note): void
    {
        $transaction = $this->db->prepare("INSERT INTO payment_transactions
            (payment_id,transfer_content,received_amount,status,submitted_at,received_at,transaction_at,verified_by,verify_note)
            VALUES (?,?,?,'verified',NOW(),NOW(),NOW(),?,?)");
        $transaction->execute([$paymentId, $reference, $amount, $staffId, $note]);
        $this->db->prepare("UPDATE payments SET status='success' WHERE id=?")->execute([$paymentId]);
    }

    public function staffReject(int $id, int $staffId, string $reason): string
    {
        $reason=trim($reason);
        if ($reason==='' || !text_fits($reason,5000)) throw new DomainException('Cần nhập lý do từ chối (tối đa 5.000 ký tự).');
        $this->db->beginTransaction();
        try {
            $query=$this->db->prepare('SELECT status,departure_id,adult_count,child_count FROM bookings WHERE id=? FOR UPDATE');
            $query->execute([$id]); $booking=$query->fetch();
            if (!$booking) { $this->db->commit(); return 'missing'; }
            if (!in_array($booking['status'],['pending','pending_confirmation'],true)) { $this->db->commit(); return 'not_pending'; }
            $cancellation = $this->db->prepare("SELECT 1 FROM cancellation_requests
                WHERE booking_id=? AND COALESCE(request_status, status) IN ('pending','pending_admin') LIMIT 1");
            $cancellation->execute([$id]);
            if ($cancellation->fetchColumn()) {
                throw new DomainException('Đơn có yêu cầu hủy đang chờ xử lý. Vui lòng xử lý qua mục Yêu cầu hủy.');
            }
            $payment = $this->db->prepare("SELECT 1 FROM payments p JOIN payment_transactions pt ON pt.payment_id=p.id
                WHERE p.booking_id=? AND pt.status='verified' AND pt.received_amount>0 LIMIT 1");
            $payment->execute([$id]);
            if ($payment->fetchColumn()) {
                throw new DomainException('Đơn đã nhận tiền. Hãy xử lý qua yêu cầu hủy và hoàn tiền.');
            }
            $this->changeBookingStatus($id,(string)$booking['status'],'rejected',$staffId,$reason);
            $release=$this->db->prepare('UPDATE tour_departures SET booked_seats=GREATEST(booked_seats-?,0) WHERE id=?');
            $release->execute([(int)$booking['adult_count']+(int)$booking['child_count'],(int)$booking['departure_id']]);
            $this->db->commit(); return 'rejected';
        } catch (Throwable $error) { if($this->db->inTransaction())$this->db->rollBack(); throw $error; }
    }

    private function changeBookingStatus(int $id, string $old, string $new, int $userId, string $note): void
    {
        $update=$this->db->prepare('UPDATE bookings SET status=? WHERE id=? AND status=?');
        $update->execute([$new,$id,$old]);
        if($update->rowCount()!==1) throw new RuntimeException('Đơn đã được cập nhật ở nơi khác. Vui lòng tải lại.');
        $history=$this->db->prepare('INSERT INTO booking_status_histories (booking_id,old_status,new_status,changed_by,note) VALUES (?,?,?,?,?)');
        $history->execute([$id,$old,$new,$userId,$note]);
    }
}
