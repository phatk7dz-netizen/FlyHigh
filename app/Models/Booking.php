<?php
declare(strict_types=1);

final class Booking extends BaseModel
{
    public function staffSummary(): array
    {
        $row = $this->db->query(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN LOWER(status) IN ('pending', 'pending_confirmation') THEN 1 ELSE 0 END) AS pending,
                    SUM(CASE WHEN LOWER(status) = 'confirmed' THEN 1 ELSE 0 END) AS confirmed,
                    SUM(CASE WHEN LOWER(payment_status) = 'paid' THEN 1 ELSE 0 END) AS paid,
                    SUM(CASE WHEN LOWER(status) IN ('cancelled', 'canceled') THEN 1 ELSE 0 END) AS cancelled
             FROM bookings"
        )->fetch() ?: [];

        return array_map('intval', [
            'total' => $row['total'] ?? 0,
            'pending' => $row['pending'] ?? 0,
            'confirmed' => $row['confirmed'] ?? 0,
            'paid' => $row['paid'] ?? 0,
            'cancelled' => $row['cancelled'] ?? 0,
        ]);
    }

    public function staffRecent(int $limit = 8): array
    {
        $limit = max(1, min($limit, 50));
        $query = $this->db->prepare(
            'SELECT b.id, b.booking_code, b.contact_name, b.status, b.payment_status,
                    b.total_amount, b.adult_count, b.child_count, b.created_at,
                    COALESCE(NULLIF(u.full_name, \'\'), b.contact_name) AS customer_name,
                    t.name AS tour_name
             FROM bookings b
             LEFT JOIN users u ON u.id = b.user_id
             LEFT JOIN tour_departures d ON d.id = b.departure_id
             LEFT JOIN tours t ON t.id = d.tour_id
             ORDER BY b.created_at DESC, b.id DESC
             LIMIT :limit'
        );
        $query->bindValue(':limit', $limit, PDO::PARAM_INT);
        $query->execute();
        return $query->fetchAll();
    }

    public function staffStatuses(): array
    {
        return $this->db->query(
            "SELECT DISTINCT status FROM bookings WHERE status IS NOT NULL AND status <> '' ORDER BY status"
        )->fetchAll(PDO::FETCH_COLUMN);
    }

    public function staffOverduePaginate(string $search, int $page, int $perPage = 10): array
    {
        $where = " WHERE LOWER(b.status) NOT IN ('cancelled', 'canceled', 'rejected', 'completed')
                   AND (
                       (b.expired_at IS NOT NULL AND b.expired_at < CURRENT_TIMESTAMP AND LOWER(b.status) IN ('pending', 'pending_confirmation'))
                       OR (b.deposit_deadline IS NOT NULL AND b.deposit_deadline < CURRENT_TIMESTAMP AND LOWER(b.payment_status) IN ('unpaid', 'partially_paid', 'partial'))
                       OR (b.balance_deadline IS NOT NULL AND b.balance_deadline < CURRENT_TIMESTAMP AND LOWER(b.payment_status) <> 'paid')
                   )";
        $params = [];
        if ($search !== '') {
            $where .= ' AND (b.booking_code LIKE :code OR u.full_name LIKE :name OR b.contact_name LIKE :contact)';
            $term = '%' . $search . '%';
            $params = ['code' => $term, 'name' => $term, 'contact' => $term];
        }

        $from = 'FROM bookings b LEFT JOIN users u ON u.id = b.user_id LEFT JOIN tour_departures d ON d.id = b.departure_id LEFT JOIN tours t ON t.id = d.tour_id';
        $count = $this->db->prepare('SELECT COUNT(*) ' . $from . $where);
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $perPage = max(1, min(100, $perPage));
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $perPage;
        $query = $this->db->prepare(
            'SELECT b.id, b.booking_code, b.contact_name, b.status, b.payment_status,
                    b.total_amount, b.deposit_deadline, b.balance_deadline, b.expired_at,
                    COALESCE(NULLIF(u.full_name, \'\'), b.contact_name) AS customer_name,
                    t.name AS tour_name,
                    CASE WHEN b.expired_at IS NOT NULL AND b.expired_at < CURRENT_TIMESTAMP THEN b.expired_at
                         WHEN b.deposit_deadline IS NOT NULL AND b.deposit_deadline < CURRENT_TIMESTAMP AND LOWER(b.payment_status) IN (\'unpaid\', \'partially_paid\', \'partial\') THEN b.deposit_deadline
                         ELSE b.balance_deadline END AS overdue_at,
                    CASE WHEN b.expired_at IS NOT NULL AND b.expired_at < CURRENT_TIMESTAMP THEN \'booking_expired\'
                         WHEN b.deposit_deadline IS NOT NULL AND b.deposit_deadline < CURRENT_TIMESTAMP AND LOWER(b.payment_status) IN (\'unpaid\', \'partially_paid\', \'partial\') THEN \'deposit_payment\'
                         ELSE \'balance_payment\' END AS overdue_type
             ' . $from . $where . '
             ORDER BY overdue_at ASC, b.id DESC LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $key => $value) $query->bindValue(':' . $key, $value, PDO::PARAM_STR);
        $query->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $query->bindValue(':offset', $offset, PDO::PARAM_INT);
        $query->execute();
        return ['items' => $query->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    public function staffPaginate(string $search, string $status, int $page, int $perPage = 10): array
    {
        $where = [];
        $params = [];
        if ($search !== '') {
            $where[] = '(b.booking_code LIKE :booking_code OR u.full_name LIKE :customer_name OR b.contact_name LIKE :contact_name)';
            $term = '%' . $search . '%';
            $params['booking_code'] = $term;
            $params['customer_name'] = $term;
            $params['contact_name'] = $term;
        }
        if ($status !== '') {
            $where[] = 'b.status = :status';
            $params['status'] = $status;
        }
        $whereSql = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
        $joins = ' FROM bookings b LEFT JOIN users u ON u.id = b.user_id';

        $count = $this->db->prepare('SELECT COUNT(*)' . $joins . $whereSql);
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $perPage = max(1, min($perPage, 100));
        $offset = max(0, ($page - 1) * $perPage);
        $query = $this->db->prepare(
            'SELECT b.id, b.booking_code, b.contact_name, b.contact_phone, b.contact_email,
                    b.status, b.payment_status, b.total_amount, b.adult_count, b.child_count, b.created_at,
                    COALESCE(NULLIF(u.full_name, \'\'), b.contact_name) AS customer_name,
                    t.name AS tour_name
             FROM bookings b
             LEFT JOIN users u ON u.id = b.user_id
             LEFT JOIN tour_departures d ON d.id = b.departure_id
             LEFT JOIN tours t ON t.id = d.tour_id' . $whereSql . '
             ORDER BY b.created_at DESC, b.id DESC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $name => $value) {
            $query->bindValue(':' . $name, $value, PDO::PARAM_STR);
        }
        $query->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $query->bindValue(':offset', $offset, PDO::PARAM_INT);
        $query->execute();

        return ['items' => $query->fetchAll(), 'total' => $total];
    }

    public function staffFind(int $id): ?array
    {
        $query = $this->db->prepare(
            'SELECT b.*, COALESCE(NULLIF(u.full_name, \'\'), b.contact_name) AS customer_name,
                    u.email AS account_email, u.phone AS account_phone,
                    t.name AS tour_name, t.duration_days,
                    d.departure_date, d.return_date
             FROM bookings b
             LEFT JOIN users u ON u.id = b.user_id
             LEFT JOIN tour_departures d ON d.id = b.departure_id
             LEFT JOIN tours t ON t.id = d.tour_id
             WHERE b.id = :id LIMIT 1'
        );
        $query->execute(['id' => $id]);
        return $query->fetch() ?: null;
    }

    public function staffPassengers(int $bookingId): array
    {
        $query = $this->db->prepare(
            'SELECT id, full_name, birth_date, gender FROM booking_passengers WHERE booking_id = :booking_id ORDER BY id'
        );
        $query->execute(['booking_id' => $bookingId]);
        return $query->fetchAll();
    }

    public function staffPayments(int $bookingId): array
    {
        $query = $this->db->prepare(
            'SELECT p.id AS payment_id, p.payment_type, p.amount, p.method,
                    p.status AS payment_status, p.due_at,
                    pt.id AS transaction_id, pt.transfer_content, pt.note AS transaction_note,
                    pt.proof_image, pt.status AS transaction_status, pt.submitted_at,
                    pt.received_amount, pt.received_at, pt.verify_note, pt.transaction_at,
                    verifier.full_name AS verified_by_name
             FROM payments p
             LEFT JOIN payment_transactions pt ON pt.payment_id = p.id
             LEFT JOIN users verifier ON verifier.id = pt.verified_by
             WHERE p.booking_id = :booking_id
             ORDER BY p.id DESC, pt.id DESC'
        );
        $query->execute(['booking_id' => $bookingId]);
        return $query->fetchAll();
    }

    public function staffStatusHistory(int $bookingId): array
    {
        $query = $this->db->prepare(
            'SELECT h.old_status, h.new_status, h.note, h.created_at, u.full_name AS changed_by_name
             FROM booking_status_histories h
             LEFT JOIN users u ON u.id = h.changed_by
             WHERE h.booking_id = :booking_id
             ORDER BY h.created_at DESC, h.id DESC'
        );
        $query->execute(['booking_id' => $bookingId]);
        return $query->fetchAll();
    }

    public function staffConfirm(int $id, int $staffId): string
    {
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare('SELECT status FROM bookings WHERE id = :id FOR UPDATE');
            $query->execute(['id' => $id]);
            $oldStatus = $query->fetchColumn();
            if ($oldStatus === false) {
                $this->db->commit();
                return 'not_found';
            }
            if (!in_array(strtolower((string) $oldStatus), ['pending', 'pending_confirmation'], true)) {
                $this->db->commit();
                return 'not_pending';
            }

            $update = $this->db->prepare(
                'UPDATE bookings SET status = :new_status, updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND status = :old_status'
            );
            $update->execute(['new_status' => 'confirmed', 'id' => $id, 'old_status' => $oldStatus]);
            if ($update->rowCount() !== 1) {
                $this->db->rollBack();
                return 'not_pending';
            }

            $history = $this->db->prepare(
                'INSERT INTO booking_status_histories (booking_id, old_status, new_status, changed_by, note)
                 VALUES (:booking_id, :old_status, :new_status, :changed_by, :note)'
            );
            $history->execute([
                'booking_id' => $id,
                'old_status' => (string) $oldStatus,
                'new_status' => 'confirmed',
                'changed_by' => $staffId,
                'note' => 'Nhân viên xác nhận đơn đặt tour.',
            ]);
            $this->db->commit();
            return 'confirmed';
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }

    public function staffReject(int $id, int $staffId, string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '') throw new DomainException('Vui lòng nhập lý do từ chối đơn.');
        if (strlen($reason) > 5000) throw new DomainException('Lý do từ chối quá dài.');

        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare('SELECT status FROM bookings WHERE id = :id FOR UPDATE');
            $query->execute(['id' => $id]);
            $oldStatus = $query->fetchColumn();
            if ($oldStatus === false) {
                $this->db->commit();
                return 'not_found';
            }
            if (!in_array(strtolower((string) $oldStatus), ['pending', 'pending_confirmation'], true)) {
                $this->db->commit();
                return 'not_pending';
            }

            $update = $this->db->prepare(
                'UPDATE bookings SET status = :new_status, updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND status = :old_status'
            );
            $update->execute(['new_status' => 'rejected', 'id' => $id, 'old_status' => $oldStatus]);
            if ($update->rowCount() !== 1) {
                $this->db->rollBack();
                return 'not_pending';
            }
            $history = $this->db->prepare(
                'INSERT INTO booking_status_histories (booking_id, old_status, new_status, changed_by, note)
                 VALUES (:booking_id, :old_status, :new_status, :changed_by, :note)'
            );
            $history->execute([
                'booking_id' => $id,
                'old_status' => (string) $oldStatus,
                'new_status' => 'rejected',
                'changed_by' => $staffId,
                'note' => $reason,
            ]);
            $this->db->commit();
            return 'rejected';
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }
}
