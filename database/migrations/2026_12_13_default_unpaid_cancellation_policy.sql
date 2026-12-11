-- A default for unpaid orders only. Financial refund rates must be configured by an administrator.
INSERT INTO cancellation_policies (days_before, refund_percent, applies_to, status, description)
SELECT 1, 0, 'unpaid', 'active', 'Đơn chưa thu tiền được hủy và trả chỗ trước ngày khởi hành.'
WHERE NOT EXISTS (SELECT 1 FROM cancellation_policies WHERE applies_to = 'unpaid');
