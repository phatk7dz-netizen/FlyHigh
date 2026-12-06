<?php
declare(strict_types=1);

final class StaffOperations extends BaseModel
{
    private const SETTLED_BOOKING_STATUSES = ['cancelled', 'canceled', 'rejected', 'completed', 'expired'];

    public function queueSummary(): array
    {
        $bookingColumns = $this->columnsFor('bookings');
        $overdueConditions = [];
        if (isset($bookingColumns['expired_at'], $bookingColumns['status'])) {
            $overdueConditions[] = "(b.expired_at IS NOT NULL AND b.expired_at < CURRENT_TIMESTAMP AND LOWER(b.status) IN ('pending', 'pending_confirmation'))";
        }
        if (isset($bookingColumns['deposit_deadline'], $bookingColumns['payment_status'])) {
            $overdueConditions[] = "(b.deposit_deadline IS NOT NULL AND b.deposit_deadline < CURRENT_TIMESTAMP AND LOWER(b.payment_status) IN ('unpaid', 'partially_paid', 'partial'))";
        }
        if (isset($bookingColumns['balance_deadline'], $bookingColumns['payment_status'])) {
            $overdueConditions[] = "(b.balance_deadline IS NOT NULL AND b.balance_deadline < CURRENT_TIMESTAMP AND LOWER(b.payment_status) <> 'paid')";
        }
        $overdueSql = $overdueConditions === []
            ? '0'
            : "(SELECT COUNT(*) FROM bookings b WHERE "
                . (isset($bookingColumns['status']) ? "LOWER(b.status) NOT IN ('cancelled', 'canceled', 'rejected', 'completed') AND " : '')
                . '(' . implode(' OR ', $overdueConditions) . '))';

        $pendingCancellations = $this->countByStatus('cancellation_requests', ['request_status', 'cancellation_status', 'status'], ['pending']);
        $pendingRefunds = $this->countByStatus('refunds', ['refund_status', 'status'], ['pending', 'approved']);
        $pendingReports = $this->countByStatus('review_reports', ['report_status', 'status'], ['pending']);
        $openSupport = $this->countByStatus('support_requests', ['request_status', 'status'], ['new', 'pending', 'processing']);
        $upcomingDepartures = $this->upcomingDeparturesCount();

        $sql = "SELECT
            {$overdueSql} AS overdue_orders,
            (SELECT COUNT(*) FROM payment_transactions WHERE LOWER(transaction_status) = 'pending') AS pending_transactions,
            {$pendingCancellations} AS pending_cancellations,
            (SELECT COUNT(*) FROM payment_transactions pt JOIN payments p ON p.id = pt.payment_id WHERE LOWER(pt.transaction_status) = 'pending' AND (pt.amount IS NULL OR pt.amount <= 0 OR p.amount <= 0)) AS no_money_transactions,
            {$pendingRefunds} AS pending_refunds,
            {$pendingReports} AS pending_reports,
            {$openSupport} AS open_support,
            {$upcomingDepartures} AS upcoming_departures";
        return $this->db->query($sql)->fetch() ?: [];
    }

    private function columnsFor(string $table): array
    {
        $query = $this->db->prepare(
            'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table'
        );
        $query->execute(['table' => $table]);
        return array_fill_keys($query->fetchAll(PDO::FETCH_COLUMN), true);
    }

    private function countByStatus(string $table, array $candidates, array $statuses): string
    {
        $columns = $this->columnsFor($table);
        $column = null;
        foreach ($candidates as $candidate) {
            if (isset($columns[$candidate])) { $column = $candidate; break; }
        }
        if ($column === null) return '0';
        $values = implode(', ', array_map(fn(string $status): string => $this->db->quote(strtolower($status)), $statuses));
        return "(SELECT COUNT(*) FROM `{$table}` WHERE LOWER(`{$column}`) IN ({$values}))";
    }

    private function upcomingDeparturesCount(): string
    {
        $columns = $this->columnsFor('tour_departures');
        if (!isset($columns['departure_date'], $columns['status'])) return '0';
        return "(SELECT COUNT(*) FROM `tour_departures` WHERE `departure_date` >= CURRENT_DATE AND LOWER(`status`) = 'open')";
    }

    private function paginateRows(string $from, string $columns, string $where, array $params, string $order, int $page, int $perPage = 15): array
    {
        $count = $this->db->prepare('SELECT COUNT(*) ' . $from . $where);
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $perPage = max(1, min($perPage, 100));
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $query = $this->db->prepare('SELECT ' . $columns . ' ' . $from . $where . ' ORDER BY ' . $order . ' LIMIT :limit OFFSET :offset');
        foreach ($params as $name => $value) $query->bindValue(':' . $name, $value, PDO::PARAM_STR);
        $query->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $query->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $query->execute();
        return ['items' => $query->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    private function searchLike(string $search, array $columns, array &$where, array &$params): void
    {
        if ($search === '') return;
        $parts = [];
        foreach ($columns as $index => $column) {
            $key = 'search_' . $index;
            $parts[] = $column . ' LIKE :' . $key;
            $params[$key] = '%' . $search . '%';
        }
        $where[] = '(' . implode(' OR ', $parts) . ')';
    }

    private function whereSql(array $where): string
    {
        return $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
    }

    public function transactionStatuses(): array
    {
        return $this->db->query("SELECT DISTINCT transaction_status FROM payment_transactions WHERE transaction_status <> '' ORDER BY transaction_status")->fetchAll(PDO::FETCH_COLUMN);
    }

    public function transactions(string $search, string $status, bool $noMoney, int $page): array
    {
        $from = 'FROM payment_transactions pt JOIN payments p ON p.id = pt.payment_id JOIN bookings b ON b.id = p.booking_id LEFT JOIN users u ON u.id = b.user_id LEFT JOIN tour_departures d ON d.id = b.departure_id LEFT JOIN tours t ON t.id = d.tour_id';
        $where = [];
        $params = [];
        $this->searchLike($search, ['CAST(pt.id AS CHAR)', 'pt.transaction_reference', 'pt.transaction_code', 'b.booking_code', 'u.full_name', 'b.contact_name'], $where, $params);
        if ($status !== '') { $where[] = 'pt.transaction_status = :status'; $params['status'] = $status; }
        if ($noMoney) $where[] = "(pt.amount IS NULL OR pt.amount <= 0 OR p.amount <= 0)";
        return $this->paginateRows(
            $from,
            'pt.id AS transaction_id, pt.payment_id, pt.transaction_reference, pt.transaction_code AS transfer_content, pt.transaction_status, pt.amount AS received_amount, pt.created_at AS submitted_at, pt.verified_at AS received_at, pt.verified_by, p.amount AS expected_amount, p.payment_code AS payment_type, p.payment_method AS method, p.payment_status, b.id AS booking_id, b.booking_code, b.status AS booking_status, b.payment_status AS booking_payment_status, COALESCE(NULLIF(u.full_name, \'\'), b.contact_name) AS customer_name, t.name AS tour_name',
            $this->whereSql($where), $params, 'pt.created_at DESC, pt.id DESC', $page
        );
    }

    public function findTransaction(int $id): ?array
    {
        $query = $this->db->prepare(
            'SELECT pt.id AS transaction_id, pt.payment_id, pt.transaction_reference, pt.transaction_code AS transfer_content,
                    pt.staff_note AS transaction_note, pt.proof_image, pt.transaction_status,
                    pt.created_at AS submitted_at, pt.verified_by, pt.amount AS received_amount, pt.verified_at AS received_at,
                    pt.staff_note AS verify_note, NULL AS transaction_at, pt.created_at AS updated_at, verifier.full_name AS verified_by_name,
                    p.amount AS expected_amount, p.payment_code AS payment_type, p.payment_method AS method, p.payment_status, NULL AS due_at,
                    b.id AS booking_id, b.booking_code, b.status AS booking_status,
                    b.payment_status AS booking_payment_status, b.total_amount AS booking_total,
                    COALESCE(NULLIF(u.full_name, \'\'), b.contact_name) AS customer_name,
                    t.name AS tour_name
             FROM payment_transactions pt
             JOIN payments p ON p.id = pt.payment_id
             JOIN bookings b ON b.id = p.booking_id
             LEFT JOIN users u ON u.id = b.user_id
             LEFT JOIN users verifier ON verifier.id = pt.verified_by
             LEFT JOIN tour_departures d ON d.id = b.departure_id
             LEFT JOIN tours t ON t.id = d.tour_id
             WHERE pt.id = :id LIMIT 1'
        );
        $query->execute(['id' => $id]);
        return $query->fetch() ?: null;
    }

    public function confirmTransaction(int $transactionId, int $staffId, string $amount, string $reference, string $note): string
    {
        $amountCents = $this->moneyCents($amount);
        $reference = trim($reference);
        $note = trim($note);
        if ($amountCents <= 0) throw new DomainException('Số tiền nhận được phải lớn hơn 0.');
        if ($reference === '' || strlen($reference) > 150) throw new DomainException('Nhập mã tham chiếu giao dịch hợp lệ (tối đa 150 ký tự).');
        if ($note === '') throw new DomainException('Nhập căn cứ đối soát từ ngân hàng/chứng từ trước khi xác nhận.');
        if (strlen($note) > 5000) throw new DomainException('Ghi chú quá dài.');

        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare(
                'SELECT pt.id, pt.transaction_status, pt.payment_id, p.amount AS payment_amount,
                        p.payment_status, p.booking_id, b.status AS booking_status, b.total_amount
                 FROM payment_transactions pt
                 JOIN payments p ON p.id = pt.payment_id
                 JOIN bookings b ON b.id = p.booking_id
                 WHERE pt.id = :id FOR UPDATE'
            );
            $query->execute(['id' => $transactionId]);
            $row = $query->fetch();
            if (!$row) { $this->db->commit(); return 'not_found'; }
            if (strtolower((string) $row['transaction_status']) !== 'pending') { $this->db->commit(); return 'not_pending'; }
            if (in_array(strtolower((string) $row['booking_status']), self::SETTLED_BOOKING_STATUSES, true)) { $this->db->commit(); return 'booking_closed'; }

            $duplicateRef = $this->db->prepare('SELECT id FROM payment_transactions WHERE transaction_reference = :reference AND id <> :id LIMIT 1');
            $duplicateRef->execute(['reference' => $reference, 'id' => $transactionId]);
            if ($duplicateRef->fetchColumn()) { $this->db->commit(); return 'duplicate_reference'; }

            $sum = $this->db->prepare("SELECT COALESCE(SUM(amount), 0) FROM payment_transactions WHERE payment_id = :payment_id AND transaction_status = 'verified'");
            $sum->execute(['payment_id' => $row['payment_id']]);
            $priorCents = $this->moneyCents((string) $sum->fetchColumn());
            $expectedCents = $this->moneyCents((string) $row['payment_amount']);
            if ($expectedCents <= 0 || $amountCents > ($expectedCents - $priorCents)) { $this->db->commit(); return 'amount_mismatch'; }

            $updateTransaction = $this->db->prepare(
                "UPDATE payment_transactions
                 SET transaction_reference = :reference, amount = :amount, transaction_status = 'verified',
                     verified_by = :staff_id, verified_at = CURRENT_TIMESTAMP, staff_note = :note
                 WHERE id = :id AND transaction_status = 'pending'"
            );
            try {
                $updateTransaction->execute([
                    'reference' => $reference,
                    'amount' => $this->centsDecimal($amountCents),
                    'staff_id' => $staffId,
                    'note' => $note,
                    'id' => $transactionId,
                ]);
            } catch (PDOException $exception) {
                if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) throw $exception;
                $this->db->rollBack();
                return 'duplicate_reference';
            }
            if ($updateTransaction->rowCount() !== 1) { $this->db->rollBack(); return 'not_pending'; }

            $paymentReceived = $priorCents + $amountCents;
            $paymentStatus = $paymentReceived >= $expectedCents ? 'success' : 'processing';
            $setPayment = $this->db->prepare('UPDATE payments SET payment_status = :status WHERE id = :id');
            $setPayment->execute(['status' => $paymentStatus, 'id' => $row['payment_id']]);
            $this->refreshBookingPaymentStatus((int) $row['booking_id']);
            $this->db->commit();
            return 'verified';
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }

    public function markTransactionNoFunds(int $transactionId, int $staffId, string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '' || strlen($reason) > 5000) throw new DomainException('Nhập lý do xử lý giao dịch không có tiền.');
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare(
                'SELECT pt.id, pt.transaction_status, pt.payment_id, NULL AS received_amount,
                        p.booking_id, p.payment_status, b.payment_status AS booking_payment_status,
                        b.status AS booking_status
                 FROM payment_transactions pt JOIN payments p ON p.id = pt.payment_id
                 JOIN bookings b ON b.id = p.booking_id WHERE pt.id = :id FOR UPDATE'
            );
            $query->execute(['id' => $transactionId]);
            $row = $query->fetch();
            if (!$row) { $this->db->commit(); return 'not_found'; }
            if (strtolower((string) $row['transaction_status']) !== 'pending') { $this->db->commit(); return 'not_pending'; }

            if ($row['received_amount'] !== null && $this->moneyCents((string) $row['received_amount']) > 0) {
                $adjustment = $this->db->prepare(
                    'INSERT INTO payment_adjustment_histories (payment_transaction_id, adjusted_by, old_amount, new_amount, adjustment_reason)
                     VALUES (:transaction_id, :staff_id, :old_amount, 0, :reason)'
                );
                $adjustment->execute([
                    'transaction_id' => $transactionId,
                    'staff_id' => $staffId,
                    'old_amount' => $row['received_amount'],
                    'reason' => 'Đối chiếu không nhận được tiền: ' . $reason,
                ]);
            }
            $update = $this->db->prepare(
                "UPDATE payment_transactions SET transaction_status = 'rejected', verified_by = :staff_id,
                 staff_note = :reason, verified_at = CURRENT_TIMESTAMP WHERE id = :id AND transaction_status = 'pending'"
            );
            $update->execute(['staff_id' => $staffId, 'reason' => $reason, 'id' => $transactionId]);
            if ($update->rowCount() !== 1) { $this->db->rollBack(); return 'not_pending'; }
            $this->refreshPaymentStatus((int) $row['payment_id']);
            $this->refreshBookingPaymentStatus((int) $row['booking_id']);
            $this->db->commit();
            return 'rejected';
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }

    private function refreshPaymentStatus(int $paymentId): void
    {
        $query = $this->db->prepare('SELECT amount FROM payments WHERE id = :id FOR UPDATE');
        $query->execute(['id' => $paymentId]);
        $expected = $query->fetchColumn();
        if ($expected === false) return;
        $sum = $this->db->prepare("SELECT COALESCE(SUM(amount), 0) FROM payment_transactions WHERE payment_id = :id AND transaction_status = 'verified'");
        $sum->execute(['id' => $paymentId]);
        $received = $this->moneyCents((string) $sum->fetchColumn());
        $expectedCents = $this->moneyCents((string) $expected);
        $status = $received <= 0 ? 'pending' : ($received >= $expectedCents ? 'success' : 'processing');
        $update = $this->db->prepare('UPDATE payments SET payment_status = :status WHERE id = :id');
        $update->execute(['status' => $status, 'id' => $paymentId]);
    }

    private function refreshBookingPaymentStatus(int $bookingId): void
    {
        $query = $this->db->prepare(
            "SELECT b.total_amount, COALESCE(SUM(CASE WHEN pt.transaction_status = 'verified' THEN pt.amount ELSE 0 END), 0) AS received
             FROM bookings b LEFT JOIN payments p ON p.booking_id = b.id
             LEFT JOIN payment_transactions pt ON pt.payment_id = p.id
             WHERE b.id = :id GROUP BY b.id, b.total_amount"
        );
        $query->execute(['id' => $bookingId]);
        $row = $query->fetch();
        if (!$row) return;
        $totalCents = $this->moneyCents((string) $row['total_amount']);
        $receivedCents = $this->moneyCents((string) $row['received']);
        $status = $receivedCents <= 0 ? 'unpaid' : ($receivedCents >= $totalCents ? 'paid' : 'pending');
        $update = $this->db->prepare('UPDATE bookings SET payment_status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $update->execute(['status' => $status, 'id' => $bookingId]);
    }

    private function moneyCents(string $amount): int
    {
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/', trim($amount))) throw new DomainException('Số tiền trong database không hợp lệ.');
        [$whole, $fraction] = array_pad(explode('.', trim($amount), 2), 2, '');
        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    private function centsDecimal(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public function cancellationStatuses(): array
    {
        return $this->db->query("SELECT DISTINCT request_status FROM cancellation_requests WHERE request_status <> '' ORDER BY request_status")->fetchAll(PDO::FETCH_COLUMN);
    }

    public function cancellations(string $search, string $status, int $page): array
    {
        $from = 'FROM cancellation_requests cr JOIN bookings b ON b.id = cr.booking_id LEFT JOIN users customer ON customer.id = b.user_id LEFT JOIN tour_departures d ON d.id = b.departure_id LEFT JOIN tours t ON t.id = d.tour_id';
        $where = [];
        $params = [];
        $this->searchLike($search, ['CAST(cr.id AS CHAR)', 'b.booking_code', 'customer.full_name', 'b.contact_name'], $where, $params);
        if ($status !== '') { $where[] = 'cr.request_status = :status'; $params['status'] = $status; }
        return $this->paginateRows(
            $from,
            'cr.id AS cancellation_id, cr.booking_id, cr.reason, cr.request_status AS status, cr.created_at, NULL AS reviewed_at, b.booking_code, b.status AS booking_status, b.payment_status, COALESCE(NULLIF(customer.full_name, \'\'), b.contact_name) AS customer_name, t.name AS tour_name, d.departure_date',
            $this->whereSql($where), $params, 'cr.created_at DESC, cr.id DESC', $page
        );
    }

    public function findCancellation(int $id): ?array
    {
        $query = $this->db->prepare(
            'SELECT cr.id AS cancellation_id, cr.booking_id, cr.reason, cr.request_status AS status,
                    cr.reviewed_by, cr.staff_note AS reject_reason, cr.created_at, cr.reviewed_at,
                    b.user_id AS requested_by, NULL AS cancel_source, NULL AS cancel_reason_type,
                    requester.full_name AS requester_name, reviewer.full_name AS reviewer_name,
                    b.booking_code, b.status AS booking_status, b.payment_status,
                    b.total_amount, b.adult_count, b.child_count, b.contact_name, b.contact_phone,
                    b.contact_email, COALESCE(NULLIF(customer.full_name, \'\'), b.contact_name) AS customer_name,
                    d.id AS departure_id, d.departure_date, d.return_date,
                    t.id AS tour_id, t.name AS tour_name
             FROM cancellation_requests cr
             JOIN bookings b ON b.id = cr.booking_id
             LEFT JOIN users requester ON requester.id = b.user_id
             LEFT JOIN users reviewer ON reviewer.id = cr.reviewed_by
             LEFT JOIN users customer ON customer.id = b.user_id
             LEFT JOIN tour_departures d ON d.id = b.departure_id
             LEFT JOIN tours t ON t.id = d.tour_id
             WHERE cr.id = :id LIMIT 1'
        );
        $query->execute(['id' => $id]);
        $row = $query->fetch();
        if (!$row) return null;
        $row['policy_decision'] = $this->cancellationPolicyDecision($row);
        return $row;
    }

    private function statusAllowed(?string $rule, string $status): bool
    {
        if ($rule === null || trim($rule) === '') return true;
        $allowed = preg_split('/[,;|]+/', strtolower($rule), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return in_array(strtolower(trim($status)), array_map('trim', $allowed), true);
    }

    private function verifiedAmountForBooking(int $bookingId, ?string $paymentType = null): int
    {
        $sql = "SELECT COALESCE(SUM(pt.amount), 0)
                FROM payments p JOIN payment_transactions pt ON pt.payment_id = p.id
                WHERE p.booking_id = :booking_id AND pt.transaction_status = 'verified' AND pt.amount > 0";
        $params = ['booking_id' => $bookingId];
        if ($paymentType !== null) { $sql .= ' AND LOWER(p.payment_code) = :payment_type'; $params['payment_type'] = strtolower($paymentType); }
        $query = $this->db->prepare($sql);
        $query->execute($params);
        return $this->moneyCents((string) $query->fetchColumn());
    }

    private function cancellationPolicyDecision(array $request): array
    {
        $daysRemaining = null;
        if (!empty($request['departure_date'])) {
            $today = new DateTimeImmutable('today');
            $departure = new DateTimeImmutable((string) $request['departure_date']);
            $difference = $today->diff($departure);
            $daysRemaining = $difference->invert ? -$difference->days : $difference->days;
        }
        if ($daysRemaining === null) return ['eligible' => false, 'reason' => 'Không có ngày khởi hành để đối chiếu chính sách.', 'days_remaining' => null];

        $query = $this->db->query("SELECT id, days_before, refund_percent FROM cancellation_policies WHERE status = 'active' ORDER BY days_before DESC, id DESC");
        foreach ($query->fetchAll() as $policy) {
            if ($daysRemaining < (int) $policy['days_before']) continue;
            $percent = (float) $policy['refund_percent'];
            if ($percent < 0 || $percent > 100) continue;
            $paidCents = $this->verifiedAmountForBooking((int) $request['booking_id']);
            $proposedCents = (int) floor(($paidCents * (int) round($percent * 100) + 5000) / 10000);
            return [
                'eligible' => true,
                'reason' => null,
                'days_remaining' => $daysRemaining,
                'condition_id' => (int) $policy['id'],
                'policy_id' => (int) $policy['id'],
                'days_before' => (int) $policy['days_before'],
                'refund_percent' => number_format($percent, 2, '.', ''),
                'applies_to' => 'all',
                'policy_basis' => 'Tổng tiền đã nhận và xác minh',
                'paid_amount' => $this->centsDecimal($paidCents),
                'proposed_amount' => $this->centsDecimal($proposedCents),
            ];
        }
        return ['eligible' => false, 'reason' => 'Không có chính sách hoàn tiền phù hợp với số ngày còn lại.', 'days_remaining' => $daysRemaining];

    }

    public function approveCancellation(int $id, int $staffId, string $staffNote): array
    {
        $staffNote = trim($staffNote);
        if (strlen($staffNote) > 3000) throw new DomainException('Ghi chú xử lý quá dài.');
        $this->db->beginTransaction();
        try {
            $requestQuery = $this->db->prepare('SELECT id, booking_id, request_status AS status, reason FROM cancellation_requests WHERE id = :id FOR UPDATE');
            $requestQuery->execute(['id' => $id]);
            $request = $requestQuery->fetch();
            if (!$request) { $this->db->commit(); return ['result' => 'not_found']; }
            if (strtolower((string) $request['status']) !== 'pending') { $this->db->commit(); return ['result' => 'not_pending']; }

            $bookingQuery = $this->db->prepare(
                'SELECT b.id AS booking_id, b.booking_code, b.status AS booking_status, b.payment_status,
                        b.total_amount, d.departure_date, t.id AS tour_id
                 FROM bookings b JOIN tour_departures d ON d.id = b.departure_id
                 JOIN tours t ON t.id = d.tour_id WHERE b.id = :id FOR UPDATE'
            );
            $bookingQuery->execute(['id' => $request['booking_id']]);
            $booking = $bookingQuery->fetch();
            if (!$booking) { $this->db->commit(); return ['result' => 'booking_missing']; }
            if (in_array(strtolower((string) $booking['booking_status']), self::SETTLED_BOOKING_STATUSES, true)) {
                $this->db->commit();
                return ['result' => 'booking_closed'];
            }
            $decision = $this->cancellationPolicyDecision($request + $booking);
            if (!$decision['eligible']) { $this->db->commit(); return ['result' => 'policy_blocked', 'reason' => $decision['reason']]; }

            $existingRefund = $this->db->prepare('SELECT id FROM refunds WHERE cancellation_request_id = :id LIMIT 1 FOR UPDATE');
            $existingRefund->execute(['id' => $id]);
            if ($existingRefund->fetchColumn()) { $this->db->commit(); return ['result' => 'refund_exists']; }

            $note = $staffNote !== '' ? $staffNote : (string) ($request['reason'] ?? 'Được duyệt theo chính sách hủy.');
            $history = $this->db->prepare(
                'INSERT INTO booking_status_histories (booking_id, old_status, new_status, changed_by, note)
                 VALUES (:booking_id, :old_status, :new_status, :changed_by, :note)'
            );
            $history->execute([
                'booking_id' => (int) $booking['booking_id'],
                'old_status' => (string) $booking['booking_status'],
                'new_status' => 'cancelled',
                'changed_by' => $staffId,
                'note' => 'Duyệt yêu cầu hủy #' . $id . '. ' . $note,
            ]);
            $cancelBooking = $this->db->prepare("UPDATE bookings SET status = 'cancelled', updated_at = CURRENT_TIMESTAMP WHERE id = :id AND status = :old_status");
            $cancelBooking->execute(['id' => $booking['booking_id'], 'old_status' => $booking['booking_status']]);
            if ($cancelBooking->rowCount() !== 1) { $this->db->rollBack(); return ['result' => 'booking_closed']; }

            $updateRequest = $this->db->prepare("UPDATE cancellation_requests SET request_status = 'approved', reviewed_by = :staff_id, reviewed_at = CURRENT_TIMESTAMP, staff_note = :staff_note WHERE id = :id AND request_status = 'pending'");
            $updateRequest->execute(['staff_id' => $staffId, 'staff_note' => $note, 'id' => $id]);
            if ($updateRequest->rowCount() !== 1) { $this->db->rollBack(); return ['result' => 'not_pending']; }

            $refundId = null;
            $proposedCents = $this->moneyCents((string) $decision['proposed_amount']);
            if ($proposedCents > 0) {
                $insertRefund = $this->db->prepare(
                    "INSERT INTO refunds (cancellation_request_id, proposed_by, refund_amount, refund_status, note)
                     VALUES (:request_id, :staff_id, :proposed_amount, 'pending', :note)"
                );
                $insertRefund->execute([
                    'request_id' => $id,
                    'proposed_amount' => $decision['proposed_amount'],
                    'staff_id' => $staffId,
                    'note' => $note,
                ]);
                $refundId = (int) $this->db->lastInsertId();
            }
            $this->db->commit();
            return ['result' => 'approved', 'refund_id' => $refundId, 'decision' => $decision];
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }

    public function rejectCancellation(int $id, int $staffId, string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '' || strlen($reason) > 5000) throw new DomainException('Nhập lý do từ chối yêu cầu hủy.');
        $query = $this->db->prepare(
            "UPDATE cancellation_requests SET request_status = 'rejected', reviewed_by = :staff_id,
             reviewed_at = CURRENT_TIMESTAMP, staff_note = :reason WHERE id = :id AND request_status = 'pending'"
        );
        $query->execute(['staff_id' => $staffId, 'reason' => $reason, 'id' => $id]);
        if ($query->rowCount() === 1) return 'rejected';
        $exists = $this->db->prepare('SELECT request_status FROM cancellation_requests WHERE id = :id');
        $exists->execute(['id' => $id]);
        return $exists->fetchColumn() === false ? 'not_found' : 'not_pending';
    }

    public function refundStatuses(): array
    {
        return $this->db->query("SELECT DISTINCT refund_status FROM refunds WHERE refund_status <> '' ORDER BY refund_status")->fetchAll(PDO::FETCH_COLUMN);
    }

    public function refunds(string $search, string $status, int $page): array
    {
        $from = 'FROM refunds r JOIN cancellation_requests cr ON cr.id = r.cancellation_request_id JOIN bookings b ON b.id = cr.booking_id LEFT JOIN users u ON u.id = b.user_id LEFT JOIN tour_departures d ON d.id = b.departure_id LEFT JOIN tours t ON t.id = d.tour_id';
        $where = [];
        $params = [];
        $this->searchLike($search, ['CAST(r.id AS CHAR)', 'b.booking_code', 'u.full_name', 'b.contact_name', 'r.transaction_reference'], $where, $params);
        if ($status !== '') { $where[] = 'r.refund_status = :status'; $params['status'] = $status; }
        return $this->paginateRows(
            $from,
            'r.id AS refund_id, r.cancellation_request_id, NULL AS paid_amount, NULL AS refund_percent, r.refund_amount AS proposed_amount, r.refund_amount AS actual_amount, r.refund_status AS status, r.transaction_reference, r.refunded_at AS recorded_at, b.booking_code, COALESCE(NULLIF(u.full_name, \'\'), b.contact_name) AS customer_name, t.name AS tour_name, d.departure_date',
            $this->whereSql($where), $params, 'r.created_at DESC, r.id DESC', $page
        );
    }

    public function findRefund(int $id): ?array
    {
        $query = $this->db->prepare(
            'SELECT r.*, r.refund_status AS status, r.refund_amount AS proposed_amount,
                    r.refund_amount AS actual_amount, r.refunded_at AS recorded_at,
                    cr.reason AS cancellation_reason, cr.request_status AS cancellation_status,
                    cr.reviewed_at AS cancellation_reviewed_at,
                    b.booking_code, b.status AS booking_status, b.payment_status,
                    COALESCE(NULLIF(u.full_name, \'\'), b.contact_name) AS customer_name,
                    t.name AS tour_name, d.departure_date,
                    proposer.full_name AS proposed_by_name, recorder.full_name AS recorded_by_name,
                    NULL AS policy_days_before, NULL AS applies_to
             FROM refunds r
             JOIN cancellation_requests cr ON cr.id = r.cancellation_request_id
             JOIN bookings b ON b.id = cr.booking_id
             LEFT JOIN users u ON u.id = b.user_id
             LEFT JOIN users proposer ON proposer.id = r.proposed_by
             LEFT JOIN users recorder ON recorder.id = r.approved_by
             LEFT JOIN tour_departures d ON d.id = b.departure_id
             LEFT JOIN tours t ON t.id = d.tour_id
             WHERE r.id = :id LIMIT 1'
        );
        $query->execute(['id' => $id]);
        $row = $query->fetch();
        if (!$row) return null;
        $history = $this->db->prepare(
            'SELECT h.transaction_reference, h.amount, h.status, h.note, h.created_at, u.full_name AS recorded_by_name
             FROM refund_transaction_histories h LEFT JOIN users u ON u.id = h.recorded_by
             WHERE h.refund_id = :id ORDER BY h.created_at DESC, h.id DESC'
        );
        $history->execute(['id' => $id]);
        $row['transactions'] = $history->fetchAll();
        return $row;
    }

    public function recordRefund(int $id, int $staffId, string $amount, string $reference, string $note): string
    {
        $amountCents = $this->moneyCents($amount);
        $reference = trim($reference);
        $note = trim($note);
        if ($amountCents <= 0) throw new DomainException('Số tiền hoàn phải lớn hơn 0.');
        if ($reference === '' || strlen($reference) > 150) throw new DomainException('Nhập mã giao dịch hoàn tiền hợp lệ.');
        if ($note === '') throw new DomainException('Nhập căn cứ/chứng từ xác nhận khoản tiền đã hoàn.');
        if (strlen($note) > 5000) throw new DomainException('Ghi chú quá dài.');

        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare('SELECT id, refund_status AS status, refund_amount AS proposed_amount, refunded_at FROM refunds WHERE id = :id FOR UPDATE');
            $query->execute(['id' => $id]);
            $refund = $query->fetch();
            if (!$refund) { $this->db->commit(); return 'not_found'; }
            if (strtolower((string) $refund['status']) === 'refunded' || $refund['refunded_at'] !== null) { $this->db->commit(); return 'already_refunded'; }
            if (!in_array(strtolower((string) $refund['status']), ['pending', 'approved'], true)) { $this->db->commit(); return 'not_ready'; }
            $proposedCents = $this->moneyCents((string) $refund['proposed_amount']);
            if ($proposedCents <= 0 || $amountCents !== $proposedCents) { $this->db->commit(); return 'amount_mismatch'; }

            $duplicate = $this->db->prepare('SELECT id FROM refund_transaction_histories WHERE transaction_reference = :reference LIMIT 1');
            $duplicate->execute(['reference' => $reference]);
            if ($duplicate->fetchColumn()) { $this->db->commit(); return 'duplicate_reference'; }

            $history = $this->db->prepare(
                "INSERT INTO refund_transaction_histories (refund_id, transaction_reference, amount, status, note, recorded_by)
                 VALUES (:refund_id, :reference, :amount, 'refunded', :note, :staff_id)"
            );
            try {
                $history->execute([
                    'refund_id' => $id,
                    'reference' => $reference,
                    'amount' => $this->centsDecimal($amountCents),
                    'note' => $note,
                    'staff_id' => $staffId,
                ]);
            } catch (PDOException $exception) {
                if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) throw $exception;
                $this->db->rollBack();
                return 'duplicate_reference';
            }
            $update = $this->db->prepare(
                "UPDATE refunds SET refund_status = 'completed', refund_amount = :amount,
                 transaction_reference = :reference, approved_by = :staff_id,
                 note = :note, refunded_at = CURRENT_TIMESTAMP WHERE id = :id AND refunded_at IS NULL"
            );
            $update->execute(['amount' => $this->centsDecimal($amountCents), 'reference' => $reference, 'staff_id' => $staffId, 'note' => $note, 'id' => $id]);
            if ($update->rowCount() !== 1) { $this->db->rollBack(); return 'already_refunded'; }
            $this->db->commit();
            return 'refunded';
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }

    public function failRefund(int $id, int $staffId, string $reference, string $reason): string
    {
        $reference = trim($reference);
        $reason = trim($reason);
        if ($reason === '' || strlen($reason) > 5000) throw new DomainException('Nhập lý do giao dịch hoàn tiền thất bại.');
        if (strlen($reference) > 150) throw new DomainException('Mã tham chiếu quá dài.');
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare('SELECT id, refund_status AS status, refunded_at FROM refunds WHERE id = :id FOR UPDATE');
            $query->execute(['id' => $id]);
            $refund = $query->fetch();
            if (!$refund) { $this->db->commit(); return 'not_found'; }
            if (strtolower((string) $refund['status']) === 'refunded' || $refund['refunded_at'] !== null) { $this->db->commit(); return 'already_refunded'; }
            if (!in_array(strtolower((string) $refund['status']), ['pending', 'approved'], true)) { $this->db->commit(); return 'not_ready'; }
            if ($reference !== '') {
                $duplicate = $this->db->prepare('SELECT id FROM refund_transaction_histories WHERE transaction_reference = :reference LIMIT 1');
                $duplicate->execute(['reference' => $reference]);
                if ($duplicate->fetchColumn()) { $this->db->commit(); return 'duplicate_reference'; }
            }
            $history = $this->db->prepare(
                "INSERT INTO refund_transaction_histories (refund_id, transaction_reference, amount, status, note, recorded_by)
                 VALUES (:refund_id, :reference, 0, 'failed', :note, :staff_id)"
            );
            try {
                $history->execute([
                    'refund_id' => $id,
                    'reference' => $reference === '' ? null : $reference,
                    'note' => $reason,
                    'staff_id' => $staffId,
                ]);
            } catch (PDOException $exception) {
                if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) throw $exception;
                $this->db->rollBack();
                return 'duplicate_reference';
            }
            $update = $this->db->prepare(
                "UPDATE refunds SET refund_status = 'rejected', transaction_reference = :reference,
                 approved_by = :staff_id, note = :reason
                 WHERE id = :id AND refunded_at IS NULL"
            );
            $update->execute(['reference' => $reference === '' ? null : $reference, 'staff_id' => $staffId, 'reason' => $reason, 'id' => $id]);
            if ($update->rowCount() !== 1) { $this->db->rollBack(); return 'already_refunded'; }
            $this->db->commit();
            return 'failed';
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }

    public function departureStatuses(): array
    {
        return $this->db->query("SELECT DISTINCT status FROM tour_departures WHERE status <> '' ORDER BY status")->fetchAll(PDO::FETCH_COLUMN);
    }

    public function departures(string $search, string $status, string $dateFrom, string $dateTo, int $page): array
    {
        $from = 'FROM tour_departures d JOIN tours t ON t.id = d.tour_id';
        $where = [];
        $params = [];
        $this->searchLike($search, ['CAST(d.id AS CHAR)', 't.name'], $where, $params);
        if ($status !== '') { $where[] = 'd.status = :status'; $params['status'] = $status; }
        if ($dateFrom !== '') { $where[] = 'd.departure_date >= :date_from'; $params['date_from'] = $dateFrom; }
        if ($dateTo !== '') { $where[] = 'd.departure_date <= :date_to'; $params['date_to'] = $dateTo; }
        return $this->paginateRows(
            $from,
            'd.id AS departure_id, d.tour_id, t.name AS tour_name, d.departure_date, d.return_date, d.capacity, '
                . '(SELECT COALESCE(SUM(b.adult_count + b.child_count), 0) FROM bookings b WHERE b.departure_id = d.id AND b.status NOT IN (\'cancelled\', \'rejected\', \'expired\')) AS booked_seats, '
                . 'GREATEST(d.capacity - (SELECT COALESCE(SUM(b.adult_count + b.child_count), 0) FROM bookings b WHERE b.departure_id = d.id AND b.status NOT IN (\'cancelled\', \'rejected\', \'expired\')), 0) AS seats_remaining, d.status, NULL AS booking_deadline',
            $this->whereSql($where), $params, 'd.departure_date ASC, d.id DESC', $page
        );
    }

    public function findDeparture(int $id): ?array
    {
        $query = $this->db->prepare(
            "SELECT d.id AS departure_id, d.*, t.name AS tour_name, t.duration_days,
                    (SELECT COALESCE(SUM(b.adult_count + b.child_count), 0) FROM bookings b WHERE b.departure_id = d.id AND LOWER(b.status) NOT IN ('cancelled', 'canceled', 'rejected')) AS active_passengers,
                    (SELECT COALESCE(SUM(b.adult_count + b.child_count), 0) FROM bookings b WHERE b.departure_id = d.id AND b.status NOT IN ('cancelled', 'rejected', 'expired')) AS booked_seats,
                    GREATEST(d.capacity - (SELECT COALESCE(SUM(b.adult_count + b.child_count), 0) FROM bookings b WHERE b.departure_id = d.id AND b.status NOT IN ('cancelled', 'rejected', 'expired')), 0) AS seats_remaining
             FROM tour_departures d JOIN tours t ON t.id = d.tour_id WHERE d.id = :id LIMIT 1"
        );
        $query->execute(['id' => $id]);
        $row = $query->fetch();
        if (!$row) return null;
        $history = $this->db->prepare(
            'SELECT h.old_status, h.new_status, h.note, h.created_at, u.full_name AS changed_by_name
             FROM tour_departure_status_histories h LEFT JOIN users u ON u.id = h.changed_by
             WHERE h.departure_id = :id ORDER BY h.created_at DESC, h.id DESC'
        );
        $history->execute(['id' => $id]);
        $row['history'] = $history->fetchAll();
        return $row;
    }

    public function completeDeparture(int $id, int $staffId, string $note): string
    {
        $note = trim($note);
        if (strlen($note) > 3000) throw new DomainException('Ghi chú quá dài.');
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare('SELECT status, departure_date, return_date FROM tour_departures WHERE id = :id FOR UPDATE');
            $query->execute(['id' => $id]);
            $departure = $query->fetch();
            if (!$departure) { $this->db->commit(); return 'not_found'; }
            if (strtolower((string) $departure['status']) !== 'open') { $this->db->commit(); return 'not_open'; }
            if ($departure['return_date'] === null || $departure['return_date'] > date('Y-m-d') || $departure['departure_date'] > date('Y-m-d')) {
                $this->db->commit();
                return 'not_ended';
            }
            $update = $this->db->prepare("UPDATE tour_departures SET status = 'completed' WHERE id = :id AND status = 'open'");
            $update->execute(['id' => $id]);
            if ($update->rowCount() !== 1) { $this->db->rollBack(); return 'not_open'; }
            $history = $this->db->prepare(
                'INSERT INTO tour_departure_status_histories (departure_id, old_status, new_status, changed_by, note)
                 VALUES (:id, :old_status, :new_status, :staff_id, :note)'
            );
            $history->execute([
                'id' => $id,
                'old_status' => (string) $departure['status'],
                'new_status' => 'completed',
                'staff_id' => $staffId,
                'note' => $note === '' ? 'Tour đã kết thúc theo ngày trở về đã cấu hình.' : $note,
            ]);
            $this->db->commit();
            return 'completed';
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }

    public function reportStatuses(): array
    {
        return $this->db->query("SELECT DISTINCT report_status FROM review_reports WHERE report_status <> '' ORDER BY report_status")->fetchAll(PDO::FETCH_COLUMN);
    }

    public function reviewReports(string $search, string $status, int $page): array
    {
        $from = 'FROM review_reports rr JOIN reviews r ON r.id = rr.review_id JOIN bookings b ON b.id = r.booking_id LEFT JOIN users reviewer ON reviewer.id = b.user_id LEFT JOIN users reporter ON reporter.id = rr.reported_by LEFT JOIN tour_departures d ON d.id = b.departure_id LEFT JOIN tours t ON t.id = d.tour_id';
        $where = [];
        $params = [];
        $this->searchLike($search, ['CAST(rr.id AS CHAR)', 'b.booking_code', 'reviewer.full_name', 'reporter.full_name', 'rr.reason'], $where, $params);
        if ($status !== '') { $where[] = 'rr.report_status = :status'; $params['status'] = $status; }
        return $this->paginateRows(
            $from,
            'rr.id AS report_id, rr.review_id, rr.reason, rr.report_status AS status, NULL AS resolution, rr.created_at, r.rating, r.content AS review_content, r.status AS review_status, b.booking_code, reviewer.full_name AS reviewer_name, reporter.full_name AS reporter_name, t.name AS tour_name',
            $this->whereSql($where), $params, 'rr.created_at DESC, rr.id DESC', $page
        );
    }

    public function findReviewReport(int $id): ?array
    {
        $query = $this->db->prepare(
            'SELECT rr.id AS report_id, rr.review_id, rr.reported_by, rr.reason AS report_reason,
                    rr.report_status, rr.resolution, rr.resolution_note, rr.created_at AS reported_at,
                    rr.reviewed_by, rr.reviewed_at, r.rating, r.content AS review_content, r.status AS review_status,
                    r.created_at AS review_created_at, b.booking_code, customer.full_name AS reviewer_name,
                    reporter.full_name AS reporter_name, t.name AS tour_name
             FROM review_reports rr JOIN reviews r ON r.id = rr.review_id
             JOIN bookings b ON b.id = r.booking_id
             LEFT JOIN users customer ON customer.id = b.user_id
             LEFT JOIN users reporter ON reporter.id = rr.reported_by
             LEFT JOIN tour_departures d ON d.id = b.departure_id
             LEFT JOIN tours t ON t.id = d.tour_id WHERE rr.id = :id LIMIT 1'
        );
        $query->execute(['id' => $id]);
        return $query->fetch() ?: null;
    }

    public function resolveReviewReport(int $id, int $staffId, string $resolution, string $note): string
    {
        $resolution = strtolower(trim($resolution));
        $note = trim($note);
        if (!in_array($resolution, ['upheld', 'dismissed'], true)) throw new DomainException('Kết quả xử lý báo cáo không hợp lệ.');
        if ($note === '' || strlen($note) > 5000) throw new DomainException('Nhập ghi chú xử lý báo cáo.');
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare('SELECT id, review_id, report_status AS status FROM review_reports WHERE id = :id FOR UPDATE');
            $query->execute(['id' => $id]);
            $report = $query->fetch();
            if (!$report) { $this->db->commit(); return 'not_found'; }
            if (strtolower((string) $report['status']) !== 'pending') { $this->db->commit(); return 'not_pending'; }
            $reviewQuery = $this->db->prepare('SELECT status FROM reviews WHERE id = :id FOR UPDATE');
            $reviewQuery->execute(['id' => $report['review_id']]);
            $reviewStatus = $reviewQuery->fetchColumn();
            if ($reviewStatus === false) { $this->db->commit(); return 'review_missing'; }
            $reportStatus = $resolution === 'upheld' ? 'handled' : 'dismissed';
            if ($resolution === 'upheld' && strtolower((string) $reviewStatus) === 'published') {
                $hide = $this->db->prepare("UPDATE reviews SET status = 'hidden' WHERE id = :id AND status = 'published'");
                $hide->execute(['id' => $report['review_id']]);
            }
            $update = $this->db->prepare(
                'UPDATE review_reports SET report_status = :status, resolution = :resolution,
                 resolution_note = :note, reviewed_by = :staff_id, reviewed_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND report_status = \'pending\''
            );
            $update->execute(['status' => $reportStatus, 'resolution' => $resolution, 'note' => $note, 'staff_id' => $staffId, 'id' => $id]);
            if ($update->rowCount() !== 1) { $this->db->rollBack(); return 'not_pending'; }
            $this->db->commit();
            return $reportStatus;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }

    public function supportStatuses(): array
    {
        return $this->db->query("SELECT DISTINCT request_status FROM support_requests WHERE request_status <> '' ORDER BY request_status")->fetchAll(PDO::FETCH_COLUMN);
    }

    public function supportRequests(string $search, string $status, int $page): array
    {
        $from = 'FROM support_requests sr LEFT JOIN users u ON u.id = sr.user_id LEFT JOIN users handler ON handler.id = sr.handled_by';
        $where = [];
        $params = [];
        $this->searchLike($search, ['CAST(sr.id AS CHAR)', 'sr.request_type', 'sr.content', 'sr.contact_name', 'sr.contact_email', 'u.full_name'], $where, $params);
        if ($status !== '') { $where[] = 'sr.request_status = :status'; $params['status'] = $status; }
        return $this->paginateRows(
            $from,
            'sr.id AS request_id, sr.request_type, sr.content, sr.contact_name, sr.contact_email, sr.contact_phone, sr.request_status AS status, sr.resolved_at AS handled_at, sr.created_at, COALESCE(NULLIF(u.full_name, \'\'), sr.contact_name) AS customer_name, handler.full_name AS handler_name',
            $this->whereSql($where), $params, 'sr.created_at DESC, sr.id DESC', $page
        );
    }

    public function findSupportRequest(int $id): ?array
    {
        $query = $this->db->prepare(
            'SELECT sr.*, sr.request_status AS status, sr.staff_note AS staff_response,
                    sr.resolved_at AS handled_at, COALESCE(NULLIF(u.full_name, \'\'), sr.contact_name) AS customer_name,
                    handler.full_name AS handler_name
             FROM support_requests sr LEFT JOIN users u ON u.id = sr.user_id
             LEFT JOIN users handler ON handler.id = sr.handled_by WHERE sr.id = :id LIMIT 1'
        );
        $query->execute(['id' => $id]);
        $row = $query->fetch();
        if (!$row) return null;
        $history = $this->db->prepare(
            'SELECT h.old_status, h.new_status, h.response, h.created_at, u.full_name AS changed_by_name
             FROM support_request_histories h LEFT JOIN users u ON u.id = h.changed_by
             WHERE h.support_request_id = :id ORDER BY h.created_at DESC, h.id DESC'
        );
        $history->execute(['id' => $id]);
        $row['history'] = $history->fetchAll();
        return $row;
    }

    public function updateSupportRequest(int $id, int $staffId, string $status, string $response): string
    {
        $status = strtolower(trim($status));
        $response = trim($response);
        if (!in_array($status, ['processing', 'resolved'], true)) throw new DomainException('Trạng thái hỗ trợ không hợp lệ.');
        if ($status === 'resolved' && $response === '') throw new DomainException('Nhập nội dung phản hồi trước khi hoàn tất yêu cầu.');
        if (strlen($response) > 10000) throw new DomainException('Phản hồi quá dài.');
        $this->db->beginTransaction();
        try {
            $query = $this->db->prepare('SELECT request_status AS status, staff_note AS staff_response FROM support_requests WHERE id = :id FOR UPDATE');
            $query->execute(['id' => $id]);
            $row = $query->fetch();
            if (!$row) { $this->db->commit(); return 'not_found'; }
            $oldStatus = strtolower((string) $row['status']);
            if (!in_array($oldStatus, ['new', 'pending', 'processing'], true)) { $this->db->commit(); return 'not_open'; }
            if ($oldStatus === $status && $response === '') { $this->db->commit(); return 'no_change'; }
            $savedResponse = $response !== '' ? $response : (string) ($row['staff_response'] ?? '');
            $update = $this->db->prepare(
                'UPDATE support_requests SET request_status = :status, handled_by = :staff_id,
                 staff_note = :response, resolved_at = IF(:is_resolved = 1, CURRENT_TIMESTAMP, resolved_at),
                 updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND request_status = :old_status'
            );
            $update->execute(['status' => $status, 'staff_id' => $staffId, 'response' => $savedResponse,
                'is_resolved' => $status === 'resolved' ? 1 : 0, 'id' => $id, 'old_status' => $row['status']]);
            if ($update->rowCount() !== 1) { $this->db->rollBack(); return 'no_change'; }
            $history = $this->db->prepare(
                'INSERT INTO support_request_histories (support_request_id, old_status, new_status, response, changed_by)
                 VALUES (:id, :old_status, :new_status, :response, :staff_id)'
            );
            $history->execute(['id' => $id, 'old_status' => $row['status'], 'new_status' => $status, 'response' => $savedResponse, 'staff_id' => $staffId]);
            $this->db->commit();
            return 'updated';
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $exception;
        }
    }
}
