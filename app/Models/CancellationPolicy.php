<?php
declare(strict_types=1);

require_once __DIR__ . '/BaseModel.php';

final class CancellationPolicy extends BaseModel
{
    public function all(bool $activeOnly = false): array
    {
        $where = $activeOnly ? " WHERE status='active'" : '';
        return $this->db->query('SELECT id,days_before,refund_percent,applies_to,status,description FROM cancellation_policies'
            . $where . ' ORDER BY days_before DESC,id DESC')->fetchAll();
    }

    public function find(int $id): ?array
    {
        $query = $this->db->prepare('SELECT id,days_before,refund_percent,applies_to,status,description FROM cancellation_policies WHERE id=?');
        $query->execute([$id]);
        return $query->fetch() ?: null;
    }

    public function pendingPaidRequests(): array
    {
        return $this->db->query("SELECT cr.id, b.id AS booking_id, b.booking_code, d.departure_date,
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

    public static function scope(?string $value): string
    {
        return $value === 'unpaid' ? 'unpaid' : 'paid';
    }

    public static function applicable(array $policies, int $daysRemaining, bool $hasPayment): ?array
    {
        $scope = $hasPayment ? 'paid' : 'unpaid';
        foreach ($policies as $policy) {
            if ($policy['status'] !== 'active' || self::scope($policy['applies_to']) !== $scope) continue;
            $percent = (float) $policy['refund_percent'];
            if (($scope === 'unpaid' && $percent !== 0.0) || $percent < 0 || $percent > 100) continue;
            if ($daysRemaining >= (int) $policy['days_before']) return $policy;
        }
        return null;
    }

    public function save(int $id, int $days, string $percent, string $scope, string $status, string $description): int
    {
        return $this->write(function () use ($id, $days, $percent, $scope, $status, $description): int {
            if ($id && !$this->find($id)) throw new DomainException('Không tìm thấy chính sách.');
            if ($status === 'active') $this->checkUniqueThreshold($days, $scope, $id);
            $fields = [$days, $percent, $scope, $status, $description !== '' ? $description : null];
            if ($id) {
                $query = $this->db->prepare('UPDATE cancellation_policies SET days_before=?,refund_percent=?,applies_to=?,status=?,description=? WHERE id=?');
                $query->execute([...$fields, $id]);
                return $id;
            }
            $query = $this->db->prepare('INSERT INTO cancellation_policies (days_before,refund_percent,applies_to,status,description) VALUES (?,?,?,?,?)');
            $query->execute($fields);
            return (int) $this->db->lastInsertId();
        });
    }

    public function setState(int $id, string $status): void
    {
        $this->write(function () use ($id, $status): void {
            $policy = $this->find($id);
            if (!$policy) throw new DomainException('Không tìm thấy chính sách.');
            if ($status === 'active') {
                $scope = self::scope($policy['applies_to']);
                if ($scope === 'unpaid' && (float) $policy['refund_percent'] !== 0.0) {
                    throw new DomainException('Chính sách cho đơn chưa thu tiền phải có tỷ lệ hoàn 0%.');
                }
                $this->checkUniqueThreshold((int) $policy['days_before'], $scope, $id);
            }
            $this->db->prepare('UPDATE cancellation_policies SET status=? WHERE id=?')->execute([$status, $id]);
        });
    }

    public function deleteDraft(int $id): void
    {
        $this->write(function () use ($id): void {
            $query = $this->db->prepare("DELETE FROM cancellation_policies WHERE id=? AND status='inactive'");
            $query->execute([$id]);
            if ($query->rowCount() !== 1) throw new DomainException('Hãy ngừng áp dụng chính sách trước khi xóa.');
        });
    }

    private function checkUniqueThreshold(int $days, string $scope, int $id): void
    {
        $scopeCondition = $scope === 'unpaid' ? "applies_to='unpaid'" : "COALESCE(applies_to,'')<>'unpaid'";
        $query = $this->db->prepare("SELECT id FROM cancellation_policies
            WHERE status='active' AND days_before=? AND id<>? AND $scopeCondition LIMIT 1");
        $query->execute([$days, $id]);
        if ($query->fetchColumn()) throw new DomainException('Đã có chính sách đang áp dụng cho cùng mốc ngày và nhóm đơn.');
    }

    private function write(callable $action): mixed
    {
        $lockName = "SHA2(CONCAT(DATABASE(), ':cancellation-policies'), 256)";
        if ((int) $this->db->query("SELECT GET_LOCK($lockName, 5)")->fetchColumn() !== 1) {
            throw new RuntimeException('Đang có thao tác cập nhật chính sách. Vui lòng thử lại.');
        }
        try {
            return $action();
        } finally {
            $this->db->query("SELECT RELEASE_LOCK($lockName)");
        }
    }
}
