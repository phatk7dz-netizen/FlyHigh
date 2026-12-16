<?php
declare(strict_types=1);

require_once __DIR__ . '/CancellationPolicy.php';

const STAFF_OPERATIONS_SETTLED_BOOKING_STATUSES = ['cancelled', 'canceled', 'rejected', 'completed', 'expired'];

function staff_operations_queue_summary(PDO $db): array
{
    $bookingColumns = staff_operations_columns_for($db, 'bookings');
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

    $pendingCancellations = staff_operations_count_by_status($db, 'cancellation_requests', ['request_status', 'cancellation_status', 'status'], ['pending']);
    $pendingRefunds = staff_operations_count_by_status($db, 'refunds', ['refund_status', 'status'], ['pending', 'approved']);
    $pendingReports = staff_operations_count_by_status($db, 'review_reports', ['report_status', 'status'], ['pending']);
    $openSupport = staff_operations_count_by_status($db, 'support_requests', ['request_status', 'status'], ['new', 'pending', 'processing']);
    $upcomingDepartures = staff_operations_upcoming_departures_count($db);

    $sql = "SELECT
        {$overdueSql} AS overdue_orders,
        (SELECT COUNT(*) FROM payment_transactions WHERE LOWER(transaction_status) = 'pending') AS pending_transactions,
        {$pendingCancellations} AS pending_cancellations,
        (SELECT COUNT(*) FROM payment_transactions pt JOIN payments p ON p.id = pt.payment_id WHERE LOWER(pt.transaction_status) = 'pending' AND (pt.amount IS NULL OR pt.amount <= 0 OR p.amount <= 0)) AS no_money_transactions,
        {$pendingRefunds} AS pending_refunds,
        {$pendingReports} AS pending_reports,
        {$openSupport} AS open_support,
        {$upcomingDepartures} AS upcoming_departures";
    return $db->query($sql)->fetch() ?: [];
}

function staff_operations_columns_for(PDO $db, string $table): array
{
    $query = $db->prepare(
        'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table'
    );
    $query->execute(['table' => $table]);
    return array_fill_keys($query->fetchAll(PDO::FETCH_COLUMN), true);
}

function staff_operations_count_by_status(PDO $db, string $table, array $candidates, array $statuses): string
{
    $columns = staff_operations_columns_for($db, $table);
    $column = null;
    foreach ($candidates as $candidate) {
        if (isset($columns[$candidate])) { $column = $candidate; break; }
    }
    if ($column === null) return '0';
    $quotedStatuses = [];
    foreach ($statuses as $status) {
        $quotedStatuses[] = $db->quote(strtolower($status));
    }
    $values = implode(', ', $quotedStatuses);
    return "(SELECT COUNT(*) FROM `{$table}` WHERE LOWER(`{$column}`) IN ({$values}))";
}

function staff_operations_upcoming_departures_count(PDO $db): string
{
    $columns = staff_operations_columns_for($db, 'tour_departures');
    if (!isset($columns['departure_date'], $columns['status'])) return '0';
    return "(SELECT COUNT(*) FROM `tour_departures` WHERE `departure_date` >= CURRENT_DATE AND LOWER(`status`) = 'open')";
}

function staff_operations_paginate_rows(PDO $db, string $from, string $columns, string $where, array $params, string $order, int $page, int $perPage = 15): array
{
    $count = $db->prepare('SELECT COUNT(*) ' . $from . $where);
    $count->execute($params);
    $total = (int) $count->fetchColumn();
    $perPage = max(1, min($perPage, 100));
    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, $page), $pages);
    $query = $db->prepare('SELECT ' . $columns . ' ' . $from . $where . ' ORDER BY ' . $order . ' LIMIT :limit OFFSET :offset');
    foreach ($params as $name => $value) $query->bindValue(':' . $name, $value, PDO::PARAM_STR);
    $query->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $query->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
    $query->execute();
    return ['items' => $query->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages];
}

function staff_operations_search_like(string $search, array $columns, array &$where, array &$params): void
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

function staff_operations_where_sql(array $where): string
{
    return $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);
}

function staff_operations_transaction_statuses(PDO $db): array
{
    return $db->query("SELECT DISTINCT transaction_status FROM payment_transactions WHERE transaction_status <> '' ORDER BY transaction_status")->fetchAll(PDO::FETCH_COLUMN);
}

function staff_operations_transactions(PDO $db, string $search, string $status, bool $noMoney, int $page): array
{
    $from = 'FROM payment_transactions pt JOIN payments p ON p.id = pt.payment_id JOIN bookings b ON b.id = p.booking_id LEFT JOIN users u ON u.id = b.user_id LEFT JOIN tour_departures d ON d.id = b.departure_id LEFT JOIN tours t ON t.id = d.tour_id';
    $where = [];
    $params = [];
    staff_operations_search_like($search, ['CAST(pt.id AS CHAR)', 'pt.transaction_reference', 'pt.transaction_code', 'b.booking_code', 'u.full_name', 'b.contact_name'], $where, $params);
    if ($status !== '') { $where[] = 'pt.transaction_status = :status'; $params['status'] = $status; }
    if ($noMoney) $where[] = "(pt.amount IS NULL OR pt.amount <= 0 OR p.amount <= 0)";
    return staff_operations_paginate_rows($db,
        $from,
        'pt.id AS transaction_id, pt.payment_id, pt.transaction_reference, pt.transaction_code AS transfer_content, pt.transaction_status, CASE WHEN pt.transaction_status = \'verified\' THEN pt.amount ELSE NULL END AS received_amount, CASE WHEN pt.transaction_status = \'pending\' THEN pt.amount ELSE NULL END AS bank_reported_amount, pt.created_at AS submitted_at, pt.verified_at AS received_at, pt.verified_by, p.amount AS expected_amount, p.payment_code AS payment_type, p.payment_method AS method, p.payment_status, b.id AS booking_id, b.booking_code, b.status AS booking_status, b.payment_status AS booking_payment_status, COALESCE(NULLIF(u.full_name, \'\'), b.contact_name) AS customer_name, t.name AS tour_name',
        staff_operations_where_sql($where), $params, 'pt.created_at DESC, pt.id DESC', $page
    );
}

function staff_operations_find_transaction(PDO $db, int $id): ?array
{
    $query = $db->prepare(
        'SELECT pt.id AS transaction_id, pt.payment_id, pt.transaction_reference, pt.transaction_code AS transfer_content,
                pt.staff_note AS transaction_note, pt.proof_image, pt.transaction_status,
                pt.created_at AS submitted_at, pt.verified_by, CASE WHEN pt.transaction_status = \'verified\' THEN pt.amount ELSE NULL END AS received_amount,
                CASE WHEN pt.transaction_status = \'pending\' THEN pt.amount ELSE NULL END AS bank_reported_amount, pt.verified_at AS received_at,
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

function staff_operations_confirm_transaction(PDO $db, int $transactionId, int $staffId, string $amount, string $reference, string $note): string
{
    $amountCents = staff_operations_money_cents($amount, 'received_amount');
    $reference = trim($reference);
    $note = trim($note);
    if ($amountCents <= 0) throw new FormInputException('received_amount', 'Số tiền nhận được phải lớn hơn 0.');
    if ($reference === '' || !text_fits($reference, 150)) throw new FormInputException('transaction_reference', 'Nhập mã tham chiếu giao dịch hợp lệ (tối đa 150 ký tự).');
    if ($note === '') throw new FormInputException('note', 'Nhập căn cứ đối soát từ ngân hàng/chứng từ trước khi xác nhận.');
    if (!text_fits($note, 5000)) throw new FormInputException('note', 'Ghi chú quá dài.');

    $db->beginTransaction();
    try {
        $query = $db->prepare(
            'SELECT pt.id, pt.transaction_status, pt.payment_id, p.amount AS payment_amount,
                    p.payment_status, p.payment_type, p.method, p.booking_id, b.status AS booking_status, b.total_amount, b.deposit_amount
             FROM payment_transactions pt
             JOIN payments p ON p.id = pt.payment_id
             JOIN bookings b ON b.id = p.booking_id
             WHERE pt.id = :id FOR UPDATE'
        );
        $query->execute(['id' => $transactionId]);
        $row = $query->fetch();
        if (!$row) { $db->commit(); return 'not_found'; }
        if (strtolower((string) $row['transaction_status']) !== 'pending') { $db->commit(); return 'not_pending'; }
        if (in_array(strtolower((string) $row['booking_status']), STAFF_OPERATIONS_SETTLED_BOOKING_STATUSES, true)) { $db->commit(); return 'booking_closed'; }

        $duplicateRef = $db->prepare('SELECT id FROM payment_transactions WHERE transaction_reference = :reference AND id <> :id LIMIT 1');
        $duplicateRef->execute(['reference' => $reference, 'id' => $transactionId]);
        if ($duplicateRef->fetchColumn()) { $db->commit(); return 'duplicate_reference'; }

        $sum = $db->prepare("SELECT COALESCE(SUM(amount), 0) FROM payment_transactions WHERE payment_id = :payment_id AND transaction_status = 'verified'");
        $sum->execute(['payment_id' => $row['payment_id']]);
        $priorCents = staff_operations_money_cents((string) $sum->fetchColumn());
        $expectedCents = staff_operations_money_cents((string) $row['payment_amount']);
        $bookingId = (int) $row['booking_id'];
        $totalLeft = staff_operations_money_cents((string) $row['total_amount']) - staff_operations_verified_amount_for_booking($db, $bookingId);
        $allowedCents = min($expectedCents - $priorCents, $totalLeft);
        $depositLimit = staff_operations_money_cents((string) $row['deposit_amount']);
        if ($row['payment_type'] === 'deposit' && $depositLimit > 0) {
            $allowedCents = min($allowedCents, $depositLimit - staff_operations_verified_amount_for_booking($db, $bookingId, 'deposit'));
        }
        if ($expectedCents <= 0 || $amountCents > $allowedCents) { $db->commit(); return 'amount_mismatch'; }

        $updateTransaction = $db->prepare(
            "UPDATE payment_transactions
             SET transaction_reference = :reference, amount = :amount, transaction_status = 'verified',
                 verified_by = :staff_id, verified_at = CURRENT_TIMESTAMP, staff_note = :note
             WHERE id = :id AND transaction_status = 'pending'"
        );
        try {
            $updateTransaction->execute([
                'reference' => $reference,
                'amount' => staff_operations_cents_decimal($amountCents),
                'staff_id' => $staffId,
                'note' => $note,
                'id' => $transactionId,
            ]);
        } catch (PDOException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) throw $exception;
            $db->rollBack();
            return 'duplicate_reference';
        }
        if ($updateTransaction->rowCount() !== 1) { $db->rollBack(); return 'not_pending'; }

        $paymentReceived = $priorCents + $amountCents;
        $paymentStatus = $paymentReceived >= $expectedCents ? 'success' : 'processing';
        $setPayment = $db->prepare('UPDATE payments SET payment_status = :status WHERE id = :id');
        $setPayment->execute(['status' => $paymentStatus, 'id' => $row['payment_id']]);
        staff_operations_refresh_booking_payment_status($db, (int) $row['booking_id']);
        $bookingWasConfirmed = false;
        if ($row['method'] === 'mock' && in_array(strtolower((string) $row['booking_status']), ['pending', 'pending_confirmation'], true)) {
            $bookingPayment = $db->prepare('SELECT payment_status FROM bookings WHERE id = :id FOR UPDATE');
            $bookingPayment->execute(['id' => $row['booking_id']]);
            $verifiedBookingPayment = strtolower((string) $bookingPayment->fetchColumn());
            if (in_array($verifiedBookingPayment, ['partial', 'partially_paid', 'paid'], true)) {
                $confirmBooking = $db->prepare("UPDATE bookings SET status='confirmed', updated_at=CURRENT_TIMESTAMP
                    WHERE id=:id AND status IN ('pending','pending_confirmation')");
                $confirmBooking->execute(['id' => $row['booking_id']]);
                if ($confirmBooking->rowCount() === 1) {
                    $bookingWasConfirmed = true;
                    $history = $db->prepare('INSERT INTO booking_status_histories (booking_id,old_status,new_status,changed_by,note) VALUES (:booking_id,:old_status,\'confirmed\',:staff_id,:note)');
                    $history->execute([
                        'booking_id' => $row['booking_id'],
                        'old_status' => $row['booking_status'],
                        'staff_id' => $staffId,
                        'note' => 'Nhân viên đã xác nhận chứng từ thanh toán QR giả lập. Đơn đặt tour được xác nhận sau khi duyệt.',
                    ]);
                }
            }
        }
        $db->commit();
        return $bookingWasConfirmed ? 'booking_confirmed' : 'verified';
    } catch (Throwable $exception) {
        if ($db->inTransaction()) $db->rollBack();
        throw $exception;
    }
}

function staff_operations_mark_transaction_no_funds(PDO $db, int $transactionId, int $staffId, string $reason): string
{
    $reason = trim($reason);
    if ($reason === '' || !text_fits($reason, 5000)) throw new FormInputException('reason', 'Nhập lý do xử lý giao dịch không có tiền.');
    $db->beginTransaction();
    try {
        $query = $db->prepare(
            'SELECT pt.id, pt.transaction_status, pt.payment_id, pt.received_amount,
                    p.booking_id, p.payment_status, p.payment_type,
                    b.payment_status AS booking_payment_status,b.status AS booking_status,b.departure_id,
                    b.adult_count,b.child_count,b.deposit_deadline
             FROM payment_transactions pt JOIN payments p ON p.id = pt.payment_id
             JOIN bookings b ON b.id = p.booking_id WHERE pt.id = :id FOR UPDATE'
        );
        $query->execute(['id' => $transactionId]);
        $row = $query->fetch();
        if (!$row) { $db->commit(); return 'not_found'; }
        if (strtolower((string) $row['transaction_status']) !== 'pending') { $db->commit(); return 'not_pending'; }

        if ($row['received_amount'] !== null && staff_operations_money_cents((string) $row['received_amount']) > 0) {
            $adjustment = $db->prepare(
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
        $update = $db->prepare(
            "UPDATE payment_transactions SET transaction_status = 'rejected', verified_by = :staff_id,
             staff_note = :reason, verified_at = CURRENT_TIMESTAMP WHERE id = :id AND transaction_status = 'pending'"
        );
        $update->execute(['staff_id' => $staffId, 'reason' => $reason, 'id' => $transactionId]);
        if ($update->rowCount() !== 1) { $db->rollBack(); return 'not_pending'; }
        staff_operations_refresh_payment_status($db, (int) $row['payment_id']);
        staff_operations_refresh_booking_payment_status($db, (int) $row['booking_id']);
        $expiredBooking = false;
        if (strtolower((string)$row['payment_type'])==='deposit'
            && in_array(strtolower((string)$row['booking_status']),['pending','pending_confirmation'],true)
            && strtolower((string)$row['booking_payment_status'])==='unpaid'
            && staff_operations_verified_amount_for_booking($db, (int) $row['booking_id']) === 0
            && $row['deposit_deadline']!==null && $row['deposit_deadline']<date('Y-m-d H:i:s')) {
            $expire=$db->prepare("UPDATE bookings SET status='expired',expired_at=CURRENT_TIMESTAMP WHERE id=:id AND status IN ('pending','pending_confirmation') AND payment_status='unpaid'");
            $expire->execute(['id'=>$row['booking_id']]);
            if($expire->rowCount()===1){
                $expiredBooking = true;
                $release=$db->prepare('UPDATE tour_departures SET booked_seats=GREATEST(booked_seats-:seats,0) WHERE id=:id');
                $release->execute(['seats'=>(int)$row['adult_count']+(int)$row['child_count'],'id'=>$row['departure_id']]);
                $history=$db->prepare("INSERT INTO booking_status_histories (booking_id,old_status,new_status,changed_by,note) VALUES (:id,:old,'expired',:staff,:note)");
                $history->execute(['id'=>$row['booking_id'],'old'=>$row['booking_status'],'staff'=>$staffId,'note'=>'Hết hạn đặt cọc sau khi nhân viên xác nhận không nhận được tiền.']);
            }
        }
        $db->commit();
        return $expiredBooking ? 'rejected_expired' : 'rejected';
    } catch (Throwable $exception) {
        if ($db->inTransaction()) $db->rollBack();
        throw $exception;
    }
}

function staff_operations_refresh_payment_status(PDO $db, int $paymentId): void
{
    $query = $db->prepare('SELECT amount FROM payments WHERE id = :id FOR UPDATE');
    $query->execute(['id' => $paymentId]);
    $expected = $query->fetchColumn();
    if ($expected === false) return;
    $sum = $db->prepare("SELECT COALESCE(SUM(amount), 0) FROM payment_transactions WHERE payment_id = :id AND transaction_status = 'verified'");
    $sum->execute(['id' => $paymentId]);
    $received = staff_operations_money_cents((string) $sum->fetchColumn());
    $expectedCents = staff_operations_money_cents((string) $expected);
    $status = $received <= 0 ? 'pending' : ($received >= $expectedCents ? 'success' : 'processing');
    $update = $db->prepare('UPDATE payments SET payment_status = :status WHERE id = :id');
    $update->execute(['status' => $status, 'id' => $paymentId]);
}

function staff_operations_refresh_booking_payment_status(PDO $db, int $bookingId): void
{
    $query = $db->prepare(
        "SELECT b.total_amount, b.deposit_amount, COALESCE(SUM(CASE WHEN pt.transaction_status = 'verified' THEN pt.amount ELSE 0 END), 0) AS received
         FROM bookings b LEFT JOIN payments p ON p.booking_id = b.id
         LEFT JOIN payment_transactions pt ON pt.payment_id = p.id
         WHERE b.id = :id GROUP BY b.id, b.total_amount, b.deposit_amount"
    );
    $query->execute(['id' => $bookingId]);
    $row = $query->fetch();
    if (!$row) return;
    $totalCents = staff_operations_money_cents((string) $row['total_amount']);
    $receivedCents = staff_operations_money_cents((string) $row['received']);
    $depositCents = staff_operations_money_cents((string) $row['deposit_amount']);
    // Chỉ tính tiền từ giao dịch nhân viên đã xác minh.
    $status = 'unpaid';
    if ($receivedCents > 0) {
        if ($receivedCents >= $totalCents) {
            $status = 'paid';
        } elseif ($receivedCents >= $depositCents) {
            $status = 'partial';
        }
    }
    $update = $db->prepare('UPDATE bookings SET payment_status = :status, remaining_amount = :remaining, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
    $update->execute([
        'status' => $status,
        'remaining' => staff_operations_cents_decimal(max(0, $totalCents - $receivedCents)),
        'id' => $bookingId,
    ]);
}

function staff_operations_money_cents(string $amount, ?string $field = null): int
{
    if (!preg_match('/\A\d{1,10}(?:\.\d{1,2})?\z/', trim($amount))) {
        $message = 'Số tiền cần có tối đa 10 chữ số nguyên và 2 chữ số thập phân.';
        throw $field === null ? new DomainException($message) : new FormInputException($field, $message);
    }
    [$whole, $fraction] = array_pad(explode('.', trim($amount), 2), 2, '');
    return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
}

function staff_operations_cents_decimal(int $cents): string
{
    return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
}

function staff_operations_cancellation_statuses(PDO $db): array
{
    return $db->query("SELECT DISTINCT request_status FROM cancellation_requests WHERE request_status <> '' ORDER BY request_status")->fetchAll(PDO::FETCH_COLUMN);
}

function staff_operations_cancellations(PDO $db, string $search, string $status, int $page): array
{
    $from = 'FROM cancellation_requests cr JOIN bookings b ON b.id = cr.booking_id LEFT JOIN users customer ON customer.id = b.user_id LEFT JOIN tour_departures d ON d.id = b.departure_id LEFT JOIN tours t ON t.id = d.tour_id';
    $where = [];
    $params = [];
    staff_operations_search_like($search, ['CAST(cr.id AS CHAR)', 'b.booking_code', 'customer.full_name', 'b.contact_name', 'cr.reason'], $where, $params);
    if ($status !== '') { $where[] = 'cr.request_status = :status'; $params['status'] = $status; }
    return staff_operations_paginate_rows($db,
        $from,
        'cr.id AS cancellation_id, cr.booking_id, cr.reason, cr.request_status AS status, cr.created_at, NULL AS reviewed_at, b.booking_code, b.status AS booking_status, b.payment_status, COALESCE(NULLIF(customer.full_name, \'\'), b.contact_name) AS customer_name, t.name AS tour_name, d.departure_date',
        staff_operations_where_sql($where), $params, 'cr.created_at DESC, cr.id DESC', $page
    );
}

function staff_operations_find_cancellation(PDO $db, int $id): ?array
{
    $query = $db->prepare(
        'SELECT cr.id AS cancellation_id, cr.booking_id, cr.reason, cr.request_status AS status,
                cr.reviewed_by, cr.staff_note AS reject_reason, cr.created_at, cr.reviewed_at,
                cr.submitted_to_admin_at, cr.submission_note, submitter.full_name AS submitter_name,
                b.user_id AS requested_by, NULL AS cancel_source, NULL AS cancel_reason_type,
                requester.full_name AS requester_name, reviewer.full_name AS reviewer_name,
                b.booking_code, b.status AS booking_status, b.payment_status,
                b.total_amount, b.adult_count, b.child_count, b.contact_name, b.contact_phone,
                b.contact_email, COALESCE(NULLIF(customer.full_name, \'\'), b.contact_name) AS customer_name,
                d.id AS departure_id, d.departure_date, d.return_date,
                DATEDIFF(d.departure_date,DATE(COALESCE(cr.created_at,NOW()))) AS days_at_request,
                d.departure_date < CURDATE() AS departure_passed,
                t.id AS tour_id, t.name AS tour_name
         FROM cancellation_requests cr
         JOIN bookings b ON b.id = cr.booking_id
         LEFT JOIN users requester ON requester.id = b.user_id
         LEFT JOIN users reviewer ON reviewer.id = cr.reviewed_by
         LEFT JOIN users submitter ON submitter.id = cr.submitted_by
         LEFT JOIN users customer ON customer.id = b.user_id
         LEFT JOIN tour_departures d ON d.id = b.departure_id
         LEFT JOIN tours t ON t.id = d.tour_id
         WHERE cr.id = :id LIMIT 1'
    );
    $query->execute(['id' => $id]);
    $row = $query->fetch();
    if (!$row) return null;
    $row['policy_decision'] = staff_operations_cancellation_policy_decision($db, $row);
    return $row;
}

function staff_operations_pending_cancellation_for_booking(PDO $db, int $bookingId): ?array
{
    $query = $db->prepare("SELECT id FROM cancellation_requests WHERE booking_id=? AND request_status IN ('pending','pending_admin') ORDER BY id DESC LIMIT 1");
    $query->execute([$bookingId]);
    $id = $query->fetchColumn();
    return $id === false ? null : staff_operations_find_cancellation($db, (int) $id);
}

function staff_operations_verified_amount_for_booking(PDO $db, int $bookingId, ?string $paymentType = null): int
{
    $sql = "SELECT COALESCE(SUM(pt.amount), 0)
            FROM payments p JOIN payment_transactions pt ON pt.payment_id = p.id
            WHERE p.booking_id = :booking_id AND pt.transaction_status = 'verified' AND pt.amount > 0";
    $params = ['booking_id' => $bookingId];
    if ($paymentType !== null) { $sql .= ' AND LOWER(p.payment_code) = :payment_type'; $params['payment_type'] = strtolower($paymentType); }
    $query = $db->prepare($sql);
    $query->execute($params);
    return staff_operations_money_cents((string) $query->fetchColumn());
}

function staff_operations_cancellation_policy_decision(PDO $db, array $request): array
{
    $daysRemaining = isset($request['days_at_request']) ? (int) $request['days_at_request'] : null;
    $blocked = ['eligible' => false, 'manual_allowed' => false, 'days_remaining' => $daysRemaining];
    if ($daysRemaining === null) {
        return $blocked + ['reason' => 'Không có ngày khởi hành để đối chiếu chính sách.'];
    }

    $status = strtolower((string) ($request['booking_status'] ?? ''));
    if (!in_array($status, ['pending', 'pending_confirmation', 'confirmed'], true)) {
        return $blocked + ['reason' => 'Đơn không còn ở trạng thái có thể duyệt hủy.'];
    }
    if ($request['departure_passed'] || $daysRemaining < 0) {
        return $blocked + ['reason' => 'Tour đã khởi hành. Yêu cầu cần được xử lý theo quy trình dành cho chuyến đã khởi hành.'];
    }

    $bankPending = $db->prepare("SELECT 1 FROM payment_transactions pt JOIN payments p ON p.id=pt.payment_id
        WHERE p.booking_id=? AND pt.transaction_status='pending' AND pt.received_amount>0 LIMIT 1");
    $bankPending->execute([(int) $request['booking_id']]);
    if ($bankPending->fetchColumn()) {
        return $blocked + ['reason' => 'Có giao dịch đã báo nhận tiền nhưng chưa được đối soát. Hãy xử lý giao dịch trước khi duyệt hủy.'];
    }
    $paidCents = staff_operations_verified_amount_for_booking($db, (int) $request['booking_id']);
    if ($paidCents === 0 && !in_array($request['payment_status'], ['unpaid', 'pending'], true)) {
        return $blocked + ['reason' => 'Trạng thái đơn cho thấy đã thanh toán nhưng chưa có giao dịch xác minh. Hãy đối soát trước khi duyệt hủy.'];
    }
    $policies = cancellation_policy_all($db, true);
    $policy = cancellation_policy_applicable($policies, $daysRemaining, $paidCents > 0);
    if ($policy !== null) {
        return staff_operations_make_cancellation_decision(
            $daysRemaining, $paidCents, (int) round((float) $policy['refund_percent'] * 100), (int) $policy['id'],
            $paidCents === 0 ? 'unpaid' : 'policy'
        );
    }
    $blocked['manual_allowed'] = $paidCents > 0;
    return $blocked + [
        'reason' => $paidCents > 0 ? 'Không có chính sách hoàn tiền phù hợp tại ngày gửi yêu cầu.' : 'Không có chính sách hủy phù hợp cho đơn chưa thu tiền.',
        'paid_amount' => staff_operations_cents_decimal($paidCents),
    ];
}

function staff_operations_make_cancellation_decision(int $days, int $paid, int $rate, ?int $policyId, string $mode): array
{
    return [
        'eligible' => true,
        'manual_allowed' => false,
        'days_remaining' => $days,
        'mode' => $mode,
        'policy_id' => $policyId,
        'policy_basis' => 'Tổng tiền đã nhận và xác minh',
        'refund_percent' => staff_operations_cents_decimal($rate),
        'paid_amount' => staff_operations_cents_decimal($paid),
        'proposed_amount' => staff_operations_cents_decimal(intdiv($paid * $rate + 5000, 10000)),
    ];
}

function staff_operations_submit_cancellation_for_review(PDO $db, int $id, int $submitterId, string $note): bool
{
    $note = trim($note);
    if (!text_fits($note, 3000)) throw new FormInputException('note', 'Ghi chú tối đa 3.000 ký tự.');
    $query = $db->prepare("UPDATE cancellation_requests cr JOIN bookings b ON b.id=cr.booking_id
        SET cr.request_status='pending_admin', cr.submitted_by=?, cr.submitted_to_admin_at=CURRENT_TIMESTAMP, cr.submission_note=?
        WHERE cr.id=? AND cr.request_status='pending' AND b.status IN ('pending','pending_confirmation','confirmed')");
    $query->execute([$submitterId, $note === '' ? null : $note, $id]);
    return $query->rowCount() === 1;
}

function staff_operations_cancellation_quote(array $decision): string
{
    return hash('sha256', implode('|', [
        $decision['mode'] ?? 'manual', $decision['policy_id'] ?? '', $decision['paid_amount'] ?? '',
        $decision['refund_percent'] ?? '', $decision['proposed_amount'] ?? '',
    ]));
}

function staff_operations_approve_cancellation(PDO $db, int $id, int $adminId, string $reviewNote, ?int $manualRate, string $expectedQuote): array
{
    $reviewNote = trim($reviewNote);
    if (!text_fits($reviewNote, 2800)) throw new FormInputException('note', 'Ghi chú tối đa 2.800 ký tự.');
    if ($manualRate !== null && ($manualRate < 0 || $manualRate > 10000 || $reviewNote === '')) {
        throw new DomainException('Nhập tỷ lệ hoàn từ 0 đến 100% và lý do xử lý cho đơn này.');
    }
    $db->beginTransaction();
    try {
        $requestQuery = $db->prepare('SELECT id, booking_id, request_status AS status, created_at, submitted_by, submission_note FROM cancellation_requests WHERE id = :id FOR UPDATE');
        $requestQuery->execute(['id' => $id]);
        $request = $requestQuery->fetch();
        if (!$request) {
            $db->commit(); return ['result' => 'not_found'];
        }
        if ($request['status'] !== 'pending_admin') { $db->commit(); return ['result' => 'not_pending']; }

        $bookingQuery = $db->prepare(
            'SELECT b.id AS booking_id, b.booking_code, b.contact_name, b.contact_email,
                    b.status AS booking_status, b.payment_status, b.total_amount, t.name AS tour_name,
                    b.total_amount,b.adult_count,b.child_count,d.id AS departure_id,d.departure_date,t.id AS tour_id,
                    DATEDIFF(d.departure_date,DATE(COALESCE(:requested_at,NOW()))) AS days_at_request,
                    d.departure_date < CURDATE() AS departure_passed
             FROM bookings b JOIN tour_departures d ON d.id = b.departure_id
             JOIN tours t ON t.id = d.tour_id WHERE b.id = :id FOR UPDATE'
        );
        $bookingQuery->execute(['id' => $request['booking_id'], 'requested_at' => $request['created_at']]);
        $booking = $bookingQuery->fetch();
        if (!$booking) { $db->commit(); return ['result' => 'booking_missing']; }
        if (in_array(strtolower((string) $booking['booking_status']), STAFF_OPERATIONS_SETTLED_BOOKING_STATUSES, true)) {
            $db->commit();
            return ['result' => 'booking_closed'];
        }
        $decision = staff_operations_cancellation_policy_decision($db, $request + $booking);
        if (!hash_equals(staff_operations_cancellation_quote($decision), $expectedQuote)) {
            $db->commit();
            return ['result' => 'policy_blocked', 'reason' => 'Điều kiện hoặc số tiền hoàn vừa thay đổi. Kiểm tra lại đề xuất trước khi duyệt.'];
        }
        if ($manualRate !== null) {
            if (!$decision['manual_allowed']) {
                $db->commit();
                return ['result' => 'policy_blocked', 'reason' => $decision['reason'] ?? 'Đơn đã có căn cứ duyệt thông thường. Hãy tải lại trang.'];
            }
            $decision = staff_operations_make_cancellation_decision(
                $decision['days_remaining'], staff_operations_money_cents($decision['paid_amount']), $manualRate, null, 'manual'
            );
            $reviewNote = 'Quản trị viên quyết định hoàn ' . $decision['refund_percent'] . '% riêng cho đơn này. ' . $reviewNote;
        }
        if (!$decision['eligible']) { $db->commit(); return ['result' => 'policy_blocked', 'reason' => $decision['reason']]; }

        $existingRefund = $db->prepare('SELECT id FROM refunds WHERE cancellation_request_id = :id LIMIT 1 FOR UPDATE');
        $existingRefund->execute(['id' => $id]);
        if ($existingRefund->fetchColumn()) { $db->commit(); return ['result' => 'refund_exists']; }

        $note = $reviewNote !== '' ? $reviewNote : ($request['submission_note'] ?: 'Được duyệt theo chính sách hủy.');
        $history = $db->prepare(
            'INSERT INTO booking_status_histories (booking_id, old_status, new_status, changed_by, note)
             VALUES (:booking_id, :old_status, :new_status, :changed_by, :note)'
        );
        $history->execute([
            'booking_id' => (int) $booking['booking_id'],
            'old_status' => (string) $booking['booking_status'],
            'new_status' => 'cancelled',
            'changed_by' => $adminId,
            'note' => 'Duyệt yêu cầu hủy #' . $id . '. ' . $note,
        ]);
        $cancelBooking = $db->prepare("UPDATE bookings SET status = 'cancelled', updated_at = CURRENT_TIMESTAMP WHERE id = :id AND status = :old_status");
        $cancelBooking->execute(['id' => $booking['booking_id'], 'old_status' => $booking['booking_status']]);
        if ($cancelBooking->rowCount() !== 1) { $db->rollBack(); return ['result' => 'booking_closed']; }

        $releaseSeats=$db->prepare('UPDATE tour_departures SET booked_seats=GREATEST(CAST(booked_seats AS SIGNED)-:seats,0) WHERE id=:id');
        $releaseSeats->execute(['seats'=>(int)$booking['adult_count']+(int)$booking['child_count'],'id'=>$booking['departure_id']]);

        $updateRequest = $db->prepare("UPDATE cancellation_requests SET request_status = 'approved', reviewed_by = :admin_id, reviewed_at = CURRENT_TIMESTAMP WHERE id = :id AND request_status = 'pending_admin'");
        $updateRequest->execute(['admin_id' => $adminId, 'id' => $id]);
        if ($updateRequest->rowCount() !== 1) { $db->rollBack(); return ['result' => 'not_pending']; }

        $refundId = null;
        $proposedCents = staff_operations_money_cents((string) $decision['proposed_amount']);
        if ($proposedCents > 0) {
            $insertRefund = $db->prepare(
                "INSERT INTO refunds (cancellation_request_id, proposed_by, paid_amount, refund_percent, proposed_amount,
                    refund_amount, applied_policy_id, status, refund_status, approved_by, approved_at, note)
                 VALUES (:request_id, :submitted_by, :paid_amount, :refund_percent, :proposed_amount,
                    :legacy_amount, :policy_id, 'approved', 'approved', :admin_id, CURRENT_TIMESTAMP, :note)"
            );
            $insertRefund->execute([
                'request_id' => $id,
                'proposed_amount' => $decision['proposed_amount'],
                'legacy_amount' => $decision['proposed_amount'],
                'paid_amount' => $decision['paid_amount'],
                'refund_percent' => $decision['refund_percent'],
                'policy_id' => $decision['policy_id'],
                'submitted_by' => $request['submitted_by'],
                'admin_id' => $adminId,
                'note' => $note,
            ]);
            $refundId = (int) $db->lastInsertId();
        } elseif (staff_operations_money_cents((string)$decision['paid_amount']) > 0) {
            $markNoRefund=$db->prepare("UPDATE bookings SET payment_status='non_refundable' WHERE id=:id");
            $markNoRefund->execute(['id'=>$booking['booking_id']]);
        }
        $db->commit();
        return ['result' => 'approved', 'refund_id' => $refundId, 'decision' => $decision,
            'notification' => [
                'booking_code' => $booking['booking_code'], 'contact_name' => $booking['contact_name'],
                'contact_email' => $booking['contact_email'], 'tour_name' => $booking['tour_name'],
                'departure_date' => $booking['departure_date'], 'total_amount' => $booking['total_amount'],
                'refund_amount' => $decision['proposed_amount'],
            ]];
    } catch (Throwable $exception) {
        if ($db->inTransaction()) $db->rollBack();
        throw $exception;
    }
}

function staff_operations_reject_cancellation(PDO $db, int $id, int $adminId, string $reason): string
{
    $reason = trim($reason);
    if ($reason === '' || !text_fits($reason, 5000)) throw new DomainException('Nhập lý do từ chối yêu cầu hủy, tối đa 5.000 ký tự.');
    $query = $db->prepare(
        "UPDATE cancellation_requests SET request_status = 'rejected', reviewed_by = :admin_id,
         reviewed_at = CURRENT_TIMESTAMP, staff_note = :reason WHERE id = :id AND request_status = 'pending_admin'"
    );
    $query->execute(['admin_id' => $adminId, 'reason' => $reason, 'id' => $id]);
    if ($query->rowCount() === 1) return 'rejected';
    $exists = $db->prepare('SELECT request_status FROM cancellation_requests WHERE id = :id');
    $exists->execute(['id' => $id]);
    return $exists->fetchColumn() === false ? 'not_found' : 'not_pending';
}

function staff_operations_refund_statuses(PDO $db): array
{
    return $db->query("SELECT DISTINCT refund_status FROM refunds WHERE refund_status <> '' ORDER BY refund_status")->fetchAll(PDO::FETCH_COLUMN);
}

function staff_operations_refunds(PDO $db, string $search, string $status, int $page): array
{
    $from = 'FROM refunds r JOIN cancellation_requests cr ON cr.id = r.cancellation_request_id JOIN bookings b ON b.id = cr.booking_id LEFT JOIN users u ON u.id = b.user_id LEFT JOIN tour_departures d ON d.id = b.departure_id LEFT JOIN tours t ON t.id = d.tour_id';
    $where = [];
    $params = [];
    staff_operations_search_like($search, ['CAST(r.id AS CHAR)', 'b.booking_code', 'u.full_name', 'b.contact_name', 'r.transaction_reference'], $where, $params);
    if ($status !== '') { $where[] = 'r.refund_status = :status'; $params['status'] = $status; }
    return staff_operations_paginate_rows($db,
        $from,
        'r.id AS refund_id, r.cancellation_request_id, r.paid_amount, r.refund_percent,
        COALESCE(NULLIF(r.proposed_amount,0),r.refund_amount) AS proposed_amount,
        CASE WHEN r.refunded_at IS NOT NULL THEN r.actual_amount END AS actual_amount,
        r.refund_status AS status, r.transaction_reference, r.refunded_at AS recorded_at, b.booking_code, COALESCE(NULLIF(u.full_name, \'\'), b.contact_name) AS customer_name, t.name AS tour_name, d.departure_date',
        staff_operations_where_sql($where), $params, 'r.created_at DESC, r.id DESC', $page
    );
}

function staff_operations_find_refund(PDO $db, int $id): ?array
{
    $query = $db->prepare(
        'SELECT r.*, r.refund_status AS status, COALESCE(NULLIF(r.proposed_amount,0),r.refund_amount) AS proposed_amount,
                CASE WHEN r.refunded_at IS NOT NULL THEN r.actual_amount END AS actual_amount, r.refunded_at AS recorded_at,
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
    $history = $db->prepare(
        'SELECT h.transaction_reference, h.amount, h.status, h.note, h.created_at, u.full_name AS recorded_by_name
         FROM refund_transaction_histories h LEFT JOIN users u ON u.id = h.recorded_by
         WHERE h.refund_id = :id ORDER BY h.created_at DESC, h.id DESC'
    );
    $history->execute(['id' => $id]);
    $row['transactions'] = $history->fetchAll();
    return $row;
}

function staff_operations_record_refund(PDO $db, int $id, int $staffId, string $amount, string $reference, string $note): string
{
    $amountCents = staff_operations_money_cents($amount, 'amount');
    $reference = trim($reference);
    $note = trim($note);
    if ($amountCents <= 0) throw new DomainException('Số tiền hoàn phải lớn hơn 0.');
    if ($reference === '' || !text_fits($reference, 150)) throw new FormInputException('transaction_reference', 'Nhập mã giao dịch hoàn tiền hợp lệ.');
    if ($note === '') throw new DomainException('Nhập căn cứ/chứng từ xác nhận khoản tiền đã hoàn.');
    if (!text_fits($note, 5000)) throw new FormInputException('note', 'Ghi chú quá dài.');

    $db->beginTransaction();
    try {
        $query = $db->prepare('SELECT id, refund_status AS status, refund_amount AS proposed_amount, refunded_at FROM refunds WHERE id = :id FOR UPDATE');
        $query->execute(['id' => $id]);
        $refund = $query->fetch();
        if (!$refund) { $db->commit(); return 'not_found'; }
        if (strtolower((string) $refund['status']) === 'refunded' || $refund['refunded_at'] !== null) { $db->commit(); return 'already_refunded'; }
        if (strtolower((string) $refund['status']) !== 'approved') { $db->commit(); return 'not_ready'; }
        $proposedCents = staff_operations_money_cents((string) $refund['proposed_amount']);
        if ($proposedCents <= 0 || $amountCents !== $proposedCents) { $db->commit(); return 'amount_mismatch'; }

        $duplicate = $db->prepare('SELECT id FROM refund_transaction_histories WHERE transaction_reference = :reference LIMIT 1');
        $duplicate->execute(['reference' => $reference]);
        if ($duplicate->fetchColumn()) { $db->commit(); return 'duplicate_reference'; }

        $history = $db->prepare(
            "INSERT INTO refund_transaction_histories (refund_id, transaction_reference, amount, status, note, recorded_by)
             VALUES (:refund_id, :reference, :amount, 'refunded', :note, :staff_id)"
        );
        try {
            $history->execute([
                'refund_id' => $id,
                'reference' => $reference,
                'amount' => staff_operations_cents_decimal($amountCents),
                'note' => $note,
                'staff_id' => $staffId,
            ]);
        } catch (PDOException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) throw $exception;
            $db->rollBack();
            return 'duplicate_reference';
        }
        $update = $db->prepare(
            "UPDATE refunds SET refund_status = 'refunded', refund_amount = :amount,
             transaction_reference = :reference,
             note = :note, refunded_at = CURRENT_TIMESTAMP WHERE id = :id AND refunded_at IS NULL"
        );
        $update->execute(['amount' => staff_operations_cents_decimal($amountCents), 'reference' => $reference, 'note' => $note, 'id' => $id]);
        if ($update->rowCount() !== 1) { $db->rollBack(); return 'already_refunded'; }
        $db->commit();
        return 'refunded';
    } catch (Throwable $exception) {
        if ($db->inTransaction()) $db->rollBack();
        throw $exception;
    }
}

function staff_operations_fail_refund(PDO $db, int $id, int $staffId, string $reference, string $reason): string
{
    $reference = trim($reference);
    $reason = trim($reason);
    if ($reason === '' || !text_fits($reason, 5000)) throw new FormInputException('reason', 'Nhập lý do giao dịch hoàn tiền thất bại.');
    if (!text_fits($reference, 150)) throw new FormInputException('transaction_reference', 'Mã tham chiếu quá dài.');
    $db->beginTransaction();
    try {
        $query = $db->prepare('SELECT id, refund_status AS status, refunded_at FROM refunds WHERE id = :id FOR UPDATE');
        $query->execute(['id' => $id]);
        $refund = $query->fetch();
        if (!$refund) { $db->commit(); return 'not_found'; }
        if (strtolower((string) $refund['status']) === 'refunded' || $refund['refunded_at'] !== null) { $db->commit(); return 'already_refunded'; }
        if (strtolower((string) $refund['status']) !== 'approved') { $db->commit(); return 'not_ready'; }
        if ($reference !== '') {
            $duplicate = $db->prepare('SELECT id FROM refund_transaction_histories WHERE transaction_reference = :reference LIMIT 1');
            $duplicate->execute(['reference' => $reference]);
            if ($duplicate->fetchColumn()) { $db->commit(); return 'duplicate_reference'; }
        }
        $history = $db->prepare(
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
            $db->rollBack();
            return 'duplicate_reference';
        }
        $update = $db->prepare(
            "UPDATE refunds SET transaction_reference = :reference,
             note = :reason
             WHERE id = :id AND refund_status='approved' AND refunded_at IS NULL"
        );
        $update->execute(['reference' => $reference === '' ? null : $reference, 'reason' => $reason, 'id' => $id]);
        if ($update->rowCount() !== 1) { $db->rollBack(); return 'already_refunded'; }
        $db->commit();
        return 'failed';
    } catch (Throwable $exception) {
        if ($db->inTransaction()) $db->rollBack();
        throw $exception;
    }
}

function staff_operations_departure_statuses(PDO $db): array
{
    return $db->query("SELECT DISTINCT status FROM tour_departures WHERE status <> '' ORDER BY status")->fetchAll(PDO::FETCH_COLUMN);
}

function staff_operations_departures(PDO $db, string $search, string $status, string $dateFrom, string $dateTo, int $page): array
{
    $from = 'FROM tour_departures d JOIN tours t ON t.id = d.tour_id';
    $where = [];
    $params = [];
    staff_operations_search_like($search, ['CAST(d.id AS CHAR)', 't.name'], $where, $params);
    if ($status !== '') { $where[] = 'd.status = :status'; $params['status'] = $status; }
    if ($dateFrom !== '') { $where[] = 'd.departure_date >= :date_from'; $params['date_from'] = $dateFrom; }
    if ($dateTo !== '') { $where[] = 'd.departure_date <= :date_to'; $params['date_to'] = $dateTo; }
    return staff_operations_paginate_rows($db,
        $from,
        'd.id AS departure_id, d.tour_id, t.name AS tour_name, d.departure_date, d.return_date, d.capacity, '
            . '(SELECT COALESCE(SUM(b.adult_count + b.child_count), 0) FROM bookings b WHERE b.departure_id = d.id AND b.status NOT IN (\'cancelled\', \'rejected\', \'expired\')) AS booked_seats, '
            . 'GREATEST(d.capacity - (SELECT COALESCE(SUM(b.adult_count + b.child_count), 0) FROM bookings b WHERE b.departure_id = d.id AND b.status NOT IN (\'cancelled\', \'rejected\', \'expired\')), 0) AS seats_remaining, d.status, NULL AS booking_deadline',
        staff_operations_where_sql($where), $params, 'd.departure_date ASC, d.id DESC', $page
    );
}

function staff_operations_find_departure(PDO $db, int $id): ?array
{
    $query = $db->prepare(
        "SELECT d.id AS departure_id, d.*, t.name AS tour_name, t.duration_days,
                (SELECT COALESCE(SUM(b.adult_count + b.child_count), 0) FROM bookings b WHERE b.departure_id = d.id AND LOWER(b.status) NOT IN ('cancelled', 'canceled', 'rejected')) AS active_passengers,
                (SELECT COALESCE(SUM(b.adult_count + b.child_count), 0) FROM bookings b WHERE b.departure_id = d.id AND b.status NOT IN ('cancelled', 'rejected', 'expired')) AS booked_seats,
                GREATEST(d.capacity - (SELECT COALESCE(SUM(b.adult_count + b.child_count), 0) FROM bookings b WHERE b.departure_id = d.id AND b.status NOT IN ('cancelled', 'rejected', 'expired')), 0) AS seats_remaining
         FROM tour_departures d JOIN tours t ON t.id = d.tour_id WHERE d.id = :id LIMIT 1"
    );
    $query->execute(['id' => $id]);
    $row = $query->fetch();
    if (!$row) return null;
    $history = $db->prepare(
        'SELECT h.old_status, h.new_status, h.note, h.created_at, u.full_name AS changed_by_name
         FROM tour_departure_status_histories h LEFT JOIN users u ON u.id = h.changed_by
         WHERE h.departure_id = :id ORDER BY h.created_at DESC, h.id DESC'
    );
    $history->execute(['id' => $id]);
    $row['history'] = $history->fetchAll();
    return $row;
}

function staff_operations_complete_departure(PDO $db, int $id, int $staffId, string $note): string
{
    $note = trim($note);
    if (!text_fits($note, 3000)) throw new FormInputException('note', 'Ghi chú quá dài.');
    $db->beginTransaction();
    try {
        $query = $db->prepare('SELECT status, departure_date, return_date FROM tour_departures WHERE id = :id FOR UPDATE');
        $query->execute(['id' => $id]);
        $departure = $query->fetch();
        if (!$departure) { $db->commit(); return 'not_found'; }
        if (strtolower((string) $departure['status']) !== 'open') { $db->commit(); return 'not_open'; }
        if ($departure['return_date'] === null || $departure['return_date'] > date('Y-m-d') || $departure['departure_date'] > date('Y-m-d')) {
            $db->commit();
            return 'not_ended';
        }
        $update = $db->prepare("UPDATE tour_departures SET status = 'completed' WHERE id = :id AND status = 'open'");
        $update->execute(['id' => $id]);
        if ($update->rowCount() !== 1) { $db->rollBack(); return 'not_open'; }
        $history = $db->prepare(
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
        $bookingQuery=$db->prepare("SELECT id,status FROM bookings WHERE departure_id=:id AND status='confirmed' FOR UPDATE");
        $bookingQuery->execute(['id'=>$id]);
        $confirmedBookings=$bookingQuery->fetchAll();
        $completeBooking=$db->prepare("UPDATE bookings SET status='completed' WHERE id=:id AND status='confirmed'");
        $bookingHistory=$db->prepare("INSERT INTO booking_status_histories (booking_id,old_status,new_status,changed_by,note) VALUES (:id,'confirmed','completed',:staff,:note)");
        foreach($confirmedBookings as $confirmedBooking){
            $completeBooking->execute(['id'=>$confirmedBooking['id']]);
            if($completeBooking->rowCount()===1){
                $bookingHistory->execute(['id'=>$confirmedBooking['id'],'staff'=>$staffId,'note'=>'Lịch khởi hành #'.$id.' đã hoàn thành.']);
            }
        }
        $db->commit();
        return 'completed';
    } catch (Throwable $exception) {
        if ($db->inTransaction()) $db->rollBack();
        throw $exception;
    }
}

function staff_operations_report_statuses(PDO $db): array
{
    return $db->query("SELECT DISTINCT report_status FROM review_reports WHERE report_status <> '' ORDER BY report_status")->fetchAll(PDO::FETCH_COLUMN);
}

function staff_operations_review_reports(PDO $db, string $search, string $status, int $page): array
{
    $from = 'FROM review_reports rr JOIN reviews r ON r.id = rr.review_id JOIN bookings b ON b.id = r.booking_id LEFT JOIN users reviewer ON reviewer.id = b.user_id LEFT JOIN users reporter ON reporter.id = rr.reported_by LEFT JOIN tour_departures d ON d.id = b.departure_id LEFT JOIN tours t ON t.id = d.tour_id';
    $where = [];
    $params = [];
    staff_operations_search_like($search, ['CAST(rr.id AS CHAR)', 'b.booking_code', 'reviewer.full_name', 'reporter.full_name', 'rr.reason'], $where, $params);
    if ($status !== '') { $where[] = 'rr.report_status = :status'; $params['status'] = $status; }
    return staff_operations_paginate_rows($db,
        $from,
        'rr.id AS report_id, rr.review_id, rr.reason, rr.report_status AS status, NULL AS resolution, rr.created_at, r.rating, r.content AS review_content, r.status AS review_status, b.booking_code, reviewer.full_name AS reviewer_name, reporter.full_name AS reporter_name, t.name AS tour_name',
        staff_operations_where_sql($where), $params, 'rr.created_at DESC, rr.id DESC', $page
    );
}

function staff_operations_find_review_report(PDO $db, int $id): ?array
{
    $query = $db->prepare(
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

function staff_operations_resolve_review_report(PDO $db, int $id, int $staffId, string $resolution, string $note): string
{
    $resolution = strtolower(trim($resolution));
    $note = trim($note);
    if (!in_array($resolution, ['upheld', 'dismissed'], true)) throw new DomainException('Kết quả xử lý báo cáo không hợp lệ.');
    if ($note === '' || !text_fits($note, 5000)) throw new FormInputException('note', 'Nhập ghi chú xử lý báo cáo.');
    $db->beginTransaction();
    try {
        $query = $db->prepare('SELECT id, review_id, report_status AS status FROM review_reports WHERE id = :id FOR UPDATE');
        $query->execute(['id' => $id]);
        $report = $query->fetch();
        if (!$report) { $db->commit(); return 'not_found'; }
        if (strtolower((string) $report['status']) !== 'pending') { $db->commit(); return 'not_pending'; }
        $reviewQuery = $db->prepare('SELECT status FROM reviews WHERE id = :id FOR UPDATE');
        $reviewQuery->execute(['id' => $report['review_id']]);
        $reviewStatus = $reviewQuery->fetchColumn();
        if ($reviewStatus === false) { $db->commit(); return 'review_missing'; }
        $reportStatus = $resolution === 'upheld' ? 'handled' : 'dismissed';
        if ($resolution === 'upheld' && in_array(strtolower((string) $reviewStatus), ['published', 'visible'], true)) {
            $hide = $db->prepare("UPDATE reviews SET status = 'hidden' WHERE id = :id AND status IN ('published', 'visible')");
            $hide->execute(['id' => $report['review_id']]);
        }
        $update = $db->prepare(
            'UPDATE review_reports SET report_status = :status, resolution = :resolution,
             resolution_note = :note, reviewed_by = :staff_id, reviewed_at = CURRENT_TIMESTAMP
             WHERE id = :id AND report_status = \'pending\''
        );
        $update->execute(['status' => $reportStatus, 'resolution' => $resolution, 'note' => $note, 'staff_id' => $staffId, 'id' => $id]);
        if ($update->rowCount() !== 1) { $db->rollBack(); return 'not_pending'; }
        $db->commit();
        return $reportStatus;
    } catch (Throwable $exception) {
        if ($db->inTransaction()) $db->rollBack();
        throw $exception;
    }
}

function staff_operations_support_statuses(PDO $db): array
{
    return $db->query("SELECT DISTINCT request_status FROM support_requests WHERE request_status <> '' ORDER BY request_status")->fetchAll(PDO::FETCH_COLUMN);
}

function staff_operations_support_requests(PDO $db, string $search, string $status, int $page): array
{
    $from = 'FROM support_requests sr LEFT JOIN users u ON u.id = sr.user_id LEFT JOIN users handler ON handler.id = sr.handled_by';
    $where = [];
    $params = [];
    staff_operations_search_like($search, ['CAST(sr.id AS CHAR)', 'sr.request_type', 'sr.content', 'sr.contact_name', 'sr.contact_email', 'u.full_name'], $where, $params);
    if ($status !== '') { $where[] = 'sr.request_status = :status'; $params['status'] = $status; }
    return staff_operations_paginate_rows($db,
        $from,
        'sr.id AS request_id, sr.request_type, sr.content, sr.contact_name, sr.contact_email, sr.contact_phone, sr.request_status AS status, sr.resolved_at AS handled_at, sr.created_at, COALESCE(NULLIF(u.full_name, \'\'), sr.contact_name) AS customer_name, handler.full_name AS handler_name',
        staff_operations_where_sql($where), $params, 'sr.created_at DESC, sr.id DESC', $page
    );
}

function staff_operations_find_support_request(PDO $db, int $id): ?array
{
    $query = $db->prepare(
        'SELECT sr.*, sr.request_status AS status, sr.staff_note AS staff_response,
                sr.resolved_at AS handled_at, COALESCE(NULLIF(u.full_name, \'\'), sr.contact_name) AS customer_name,
                handler.full_name AS handler_name
         FROM support_requests sr LEFT JOIN users u ON u.id = sr.user_id
         LEFT JOIN users handler ON handler.id = sr.handled_by WHERE sr.id = :id LIMIT 1'
    );
    $query->execute(['id' => $id]);
    $row = $query->fetch();
    if (!$row) return null;
    $history = $db->prepare(
        'SELECT h.old_status, h.new_status, h.response, h.created_at, u.full_name AS changed_by_name
         FROM support_request_histories h LEFT JOIN users u ON u.id = h.changed_by
         WHERE h.support_request_id = :id ORDER BY h.created_at DESC, h.id DESC'
    );
    $history->execute(['id' => $id]);
    $row['history'] = $history->fetchAll();
    return $row;
}

function staff_operations_update_support_request(PDO $db, int $id, int $staffId, string $status, string $response): string
{
    $status = strtolower(trim($status));
    $response = trim($response);
    if (!in_array($status, ['processing', 'resolved'], true)) throw new FormInputException('status', 'Trạng thái hỗ trợ không hợp lệ.');
    if ($status === 'resolved' && $response === '') throw new FormInputException('response', 'Nhập nội dung phản hồi trước khi hoàn tất yêu cầu.');
    if (!text_fits($response, 10000)) throw new FormInputException('response', 'Phản hồi quá dài.');
    $db->beginTransaction();
    try {
        $query = $db->prepare('SELECT request_status AS status, staff_note AS staff_response FROM support_requests WHERE id = :id FOR UPDATE');
        $query->execute(['id' => $id]);
        $row = $query->fetch();
        if (!$row) { $db->commit(); return 'not_found'; }
        $oldStatus = strtolower((string) $row['status']);
        if (!in_array($oldStatus, ['new', 'pending', 'processing'], true)) { $db->commit(); return 'not_open'; }
        if ($oldStatus === $status && $response === '') { $db->commit(); return 'no_change'; }
        $savedResponse = $response !== '' ? $response : (string) ($row['staff_response'] ?? '');
        $update = $db->prepare(
            'UPDATE support_requests SET request_status = :status, handled_by = :staff_id,
             staff_note = :response, resolved_at = IF(:is_resolved = 1, CURRENT_TIMESTAMP, resolved_at),
             updated_at = CURRENT_TIMESTAMP
             WHERE id = :id AND request_status = :old_status'
        );
        $update->execute(['status' => $status, 'staff_id' => $staffId, 'response' => $savedResponse,
            'is_resolved' => $status === 'resolved' ? 1 : 0, 'id' => $id, 'old_status' => $row['status']]);
        if ($update->rowCount() !== 1) { $db->rollBack(); return 'no_change'; }
        $history = $db->prepare(
            'INSERT INTO support_request_histories (support_request_id, old_status, new_status, response, changed_by)
             VALUES (:id, :old_status, :new_status, :response, :staff_id)'
        );
        $history->execute(['id' => $id, 'old_status' => $row['status'], 'new_status' => $status, 'response' => $savedResponse, 'staff_id' => $staffId]);
        $db->commit();
        return 'updated';
    } catch (Throwable $exception) {
        if ($db->inTransaction()) $db->rollBack();
        throw $exception;
    }
}
