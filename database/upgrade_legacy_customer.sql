-- Dùng một lần cho database FlyHigh cũ có cột bookings.points_used và chưa có tour_departures.booked_seats.
-- Chọn database đích trước khi chạy. Giữ lại các đơn và yêu cầu hủy hiện có.
ALTER TABLE users
    MODIFY COLUMN email VARCHAR(190) NOT NULL,
    MODIFY COLUMN phone VARCHAR(30) NULL;

ALTER TABLE tour_departures
    ADD COLUMN booked_seats INT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN booking_deadline DATETIME NULL;

UPDATE tour_departures d
LEFT JOIN (
    SELECT departure_id, SUM(COALESCE(adult_count, 0) + COALESCE(child_count, 0)) AS occupied
    FROM bookings
    WHERE status IS NULL OR status NOT IN ('cancelled', 'canceled', 'expired', 'rejected')
    GROUP BY departure_id
) b ON b.departure_id = d.id
SET d.booked_seats = GREATEST(COALESCE(b.occupied, 0), 0);

ALTER TABLE bookings
    MODIFY COLUMN contact_phone VARCHAR(30) NOT NULL,
    MODIFY COLUMN contact_email VARCHAR(190) NULL,
    ADD COLUMN remaining_amount DECIMAL(15,2) NULL;

UPDATE bookings SET remaining_amount = CASE
    WHEN payment_status = 'paid' THEN 0
    WHEN payment_status = 'unpaid' THEN total_amount
    ELSE NULL
END;

ALTER TABLE cancellation_requests
    ADD COLUMN requested_by BIGINT UNSIGNED NULL,
    ADD COLUMN cancel_source VARCHAR(30) NULL;
