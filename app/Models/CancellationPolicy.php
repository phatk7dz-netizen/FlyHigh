<?php
declare(strict_types=1);


function cancellation_policy_all(PDO $db, bool $activeOnly = false): array
{
    $where = $activeOnly ? " WHERE status='active'" : '';
    return $db->query('SELECT id,days_before,refund_percent,applies_to,status,description FROM cancellation_policies'
        . $where . ' ORDER BY days_before DESC,id DESC')->fetchAll();
}

function cancellation_policy_find(PDO $db, int $id): ?array
{
    $query = $db->prepare('SELECT id,days_before,refund_percent,applies_to,status,description FROM cancellation_policies WHERE id=?');
    $query->execute([$id]);
    return $query->fetch() ?: null;
}

function cancellation_policy_pending_paid_requests(PDO $db): array
{
    return $db->query("SELECT cr.id, b.id AS booking_id, b.booking_code, d.departure_date,
            DATEDIFF(d.departure_date,DATE(COALESCE(cr.created_at,NOW()))) AS days_at_request,
            d.departure_date < CURDATE() AS departure_passed, paid.paid_amount
        FROM cancellation_requests cr JOIN bookings b ON b.id=cr.booking_id
        JOIN tour_departures d ON d.id=b.departure_id
        JOIN (
            SELECT p.booking_id, SUM(pt.amount) AS paid_amount
            FROM payments p JOIN payment_transactions pt ON pt.payment_id=p.id
            WHERE pt.transaction_status='verified' AND pt.amount>0 GROUP BY p.booking_id
        ) paid ON paid.booking_id=b.id
        WHERE cr.request_status='pending' AND b.status IN ('pending','pending_confirmation','confirmed')
        ORDER BY cr.id DESC LIMIT 20")->fetchAll();
}

function cancellation_policy_scope(?string $value): string
{
    return $value === 'unpaid' ? 'unpaid' : 'paid';
}

function cancellation_policy_applicable(array $policies, int $daysRemaining, bool $hasPayment): ?array
{
    $scope = $hasPayment ? 'paid' : 'unpaid';
    foreach ($policies as $policy) {
        if ($policy['status'] !== 'active' || cancellation_policy_scope($policy['applies_to']) !== $scope) continue;
        $percent = (float) $policy['refund_percent'];
        if (($scope === 'unpaid' && $percent !== 0.0) || $percent < 0 || $percent > 100) continue;
        if ($daysRemaining >= (int) $policy['days_before']) return $policy;
    }
    return null;
}

function cancellation_policy_save(PDO $db, int $id, int $days, string $percent, string $scope, string $status, string $description): int
{
    cancellation_policy_lock($db);
    try {
        if ($id && !cancellation_policy_find($db, $id)) throw new DomainException('Không tìm thấy chính sách.');
        if ($status === 'active') cancellation_policy_check_unique_threshold($db, $days, $scope, $id);
        $fields = [$days, $percent, $scope, $status, $description !== '' ? $description : null];
        if ($id) {
            $query = $db->prepare('UPDATE cancellation_policies SET days_before=?,refund_percent=?,applies_to=?,status=?,description=? WHERE id=?');
            $fields[] = $id;
            $query->execute($fields);
            return $id;
        }
        $query = $db->prepare('INSERT INTO cancellation_policies (days_before,refund_percent,applies_to,status,description) VALUES (?,?,?,?,?)');
        $query->execute($fields);
        return (int) $db->lastInsertId();
    } finally {
        cancellation_policy_unlock($db);
    }
}

function cancellation_policy_set_state(PDO $db, int $id, string $status): void
{
    cancellation_policy_lock($db);
    try {
        $policy = cancellation_policy_find($db, $id);
        if (!$policy) throw new DomainException('Không tìm thấy chính sách.');
        if ($status === 'active') {
            $scope = cancellation_policy_scope($policy['applies_to']);
            if ($scope === 'unpaid' && (float) $policy['refund_percent'] !== 0.0) {
                throw new DomainException('Chính sách cho đơn chưa thu tiền phải có tỷ lệ hoàn 0%.');
            }
            cancellation_policy_check_unique_threshold($db, (int) $policy['days_before'], $scope, $id);
        }
        $db->prepare('UPDATE cancellation_policies SET status=? WHERE id=?')->execute([$status, $id]);
    } finally {
        cancellation_policy_unlock($db);
    }
}

function cancellation_policy_delete_draft(PDO $db, int $id): void
{
    cancellation_policy_lock($db);
    try {
        $query = $db->prepare("DELETE FROM cancellation_policies WHERE id=? AND status='inactive'");
        $query->execute([$id]);
        if ($query->rowCount() !== 1) throw new DomainException('Hãy ngừng áp dụng chính sách trước khi xóa.');
    } finally {
        cancellation_policy_unlock($db);
    }
}

function cancellation_policy_check_unique_threshold(PDO $db, int $days, string $scope, int $id): void
{
    $scopeCondition = $scope === 'unpaid' ? "applies_to='unpaid'" : "COALESCE(applies_to,'')<>'unpaid'";
    $query = $db->prepare("SELECT id FROM cancellation_policies
        WHERE status='active' AND days_before=? AND id<>? AND $scopeCondition LIMIT 1");
    $query->execute([$days, $id]);
    if ($query->fetchColumn()) throw new DomainException('Đã có chính sách đang áp dụng cho cùng mốc ngày và nhóm đơn.');
}

function cancellation_policy_lock(PDO $db): void
{
    // Chỉ một lượt sửa chính sách được kiểm tra và ghi dữ liệu cùng lúc.
    $query = $db->query("SELECT GET_LOCK(SHA2(CONCAT(DATABASE(), ':cancellation-policies'), 256), 5)");
    if ((int) $query->fetchColumn() !== 1) {
        throw new RuntimeException('Đang có thao tác cập nhật chính sách. Vui lòng thử lại.');
    }
}

function cancellation_policy_unlock(PDO $db): void
{
    $db->query("SELECT RELEASE_LOCK(SHA2(CONCAT(DATABASE(), ':cancellation-policies'), 256))");
}
