-- FlyHigh's initial policy for orders with money received.
-- Install the complete set only when no paid policy has already been configured.
INSERT INTO cancellation_policies (days_before, refund_percent, applies_to, status)
SELECT levels.days_before, levels.refund_percent, 'paid', 'active'
FROM (
    SELECT 14 AS days_before, 80 AS refund_percent
    UNION ALL SELECT 7, 50
    UNION ALL SELECT 0, 0
) AS levels
WHERE NOT EXISTS (
    SELECT 1 FROM cancellation_policies WHERE COALESCE(applies_to, '') <> 'unpaid'
);
