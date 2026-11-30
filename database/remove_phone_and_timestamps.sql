-- Xóa phone/contact_phone và toàn bộ cột created_at/updated_at theo yêu cầu.
-- ĐÂY LÀ MIGRATION PHÁ HỦY: hãy backup database trước khi chạy.
USE `flyhigh`;

ALTER TABLE `users` DROP COLUMN `phone`, DROP COLUMN `created_at`, DROP COLUMN `updated_at`;
ALTER TABLE `tours` DROP COLUMN `created_at`;
ALTER TABLE `tour_departures` DROP COLUMN `updated_at`;
ALTER TABLE `bookings` DROP COLUMN `contact_phone`, DROP COLUMN `created_at`, DROP COLUMN `updated_at`;
ALTER TABLE `vehicles` DROP COLUMN `created_at`, DROP COLUMN `updated_at`;
ALTER TABLE `payment_transactions` DROP COLUMN `updated_at`;
ALTER TABLE `cancellation_conditions` DROP COLUMN `created_at`;
ALTER TABLE `cancellation_requests` DROP COLUMN `created_at`;
ALTER TABLE `refunds` DROP COLUMN `updated_at`;
ALTER TABLE `booking_status_histories` DROP COLUMN `created_at`;
ALTER TABLE `booking_change_histories` DROP COLUMN `created_at`;
ALTER TABLE `email_otps` DROP COLUMN `created_at`;
ALTER TABLE `user_preferences` DROP COLUMN `created_at`;
ALTER TABLE `reviews` DROP COLUMN `created_at`;
ALTER TABLE `review_reports` DROP COLUMN `created_at`;
ALTER TABLE `posts` DROP COLUMN `created_at`;
ALTER TABLE `support_requests` DROP COLUMN `contact_phone`, DROP COLUMN `created_at`;
ALTER TABLE `payment_adjustment_histories` DROP COLUMN `created_at`;
