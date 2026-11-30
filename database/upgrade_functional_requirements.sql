-- Bổ sung cho database FlyHigh đã tạo trước đó.
-- Chạy sau flyhigh_schema.sql; script này không xóa dữ liệu.
USE `flyhigh`;

-- Các giá trị được mô tả trong danh sách chức năng, có thể chỉnh trong Admin.
INSERT INTO `system_settings` (`setting_key`, `setting_value`) VALUES
  ('deposit_percent', '25'),
  ('deposit_deadline_hours', '48'),
  ('balance_percent', '75'),
  ('balance_deadline_days_before_departure', '3'),
  ('company_address', ''),
  ('company_phone', ''),
  ('company_email', ''),
  ('office_hours', '')
ON DUPLICATE KEY UPDATE `setting_key` = VALUES(`setting_key`);

-- Tăng tốc các màn hình tìm kiếm/lọc của khách hàng, nhân viên và admin.
CREATE INDEX `idx_users_role_status` ON `users` (`role_id`, `status`);
CREATE INDEX `idx_tours_status_category_destination` ON `tours` (`status`, `category_id`, `destination_id`);
CREATE INDEX `idx_departures_status_dates` ON `tour_departures` (`status`, `departure_date`, `booking_deadline`);
CREATE INDEX `idx_bookings_user_created` ON `bookings` (`user_id`, `created_at`);
CREATE INDEX `idx_bookings_status_payment` ON `bookings` (`status`, `payment_status`);
CREATE INDEX `idx_payments_status_due` ON `payments` (`status`, `due_at`);
CREATE INDEX `idx_transactions_status_submitted` ON `payment_transactions` (`status`, `submitted_at`);
CREATE INDEX `idx_cancellations_status_created` ON `cancellation_requests` (`status`, `created_at`);
CREATE INDEX `idx_support_status_created` ON `support_requests` (`status`, `created_at`);

-- Một đơn chỉ được đánh giá một lần; số sao phải nằm trong khoảng 1..5.
ALTER TABLE `reviews`
  ADD UNIQUE KEY `uq_reviews_booking` (`booking_id`),
  ADD CONSTRAINT `chk_reviews_rating` CHECK (`rating` BETWEEN 1 AND 5);

-- Một đơn có tối đa một khoản đặt cọc và một khoản thanh toán phần còn lại.
ALTER TABLE `payments`
  ADD UNIQUE KEY `uq_payments_booking_type` (`booking_id`, `payment_type`),
  ADD CONSTRAINT `chk_payments_amount` CHECK (`amount` >= 0);

ALTER TABLE `bookings`
  ADD CONSTRAINT `chk_bookings_guest_count` CHECK (`adult_count` + `child_count` > 0),
  ADD CONSTRAINT `chk_bookings_amounts` CHECK (`total_amount` >= 0 AND `deposit_amount` >= 0 AND `remaining_amount` >= 0);
