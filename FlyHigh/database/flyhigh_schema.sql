-- FlyHigh database schema
-- Nguá»“n: FlyHigh_ERD_Completed.drawio
-- KhÃ´ng chá»©a dá»¯ liá»‡u máº«u vÃ  khÃ´ng tá»± Ä‘á»™ng xÃ³a báº£ng hiá»‡n cÃ³.

CREATE DATABASE IF NOT EXISTS `flyhigh` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `flyhigh`;

CREATE TABLE IF NOT EXISTS `roles` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `categories` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(150) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `destinations` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(150) NOT NULL,
  `image` VARCHAR(255) NULL,
  `description` TEXT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `role_id` INT UNSIGNED NOT NULL,
  `full_name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(190) NOT NULL UNIQUE,
  `password` VARCHAR(255) NULL,
  `google_id` VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL,
  `birth_date` DATE NULL,
  `gender` VARCHAR(30) NULL,
  `address` VARCHAR(255) NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'active',
  `email_verified_at` DATETIME NULL,
  `avatar_url` VARCHAR(512) NULL,
  `phone` VARCHAR(30) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `uq_users_google_id` (`google_id`),
  CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `tours` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `category_id` INT UNSIGNED NOT NULL,
  `destination_id` INT UNSIGNED NOT NULL,
  `name` VARCHAR(200) NOT NULL,
  `duration_days` SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  `description` TEXT NULL,
  `included_services` TEXT NULL,
  `excluded_services` TEXT NULL,
  `notes` TEXT NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_tours_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`),
  CONSTRAINT `fk_tours_destination` FOREIGN KEY (`destination_id`) REFERENCES `destinations` (`id`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `tour_itineraries` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `tour_id` INT UNSIGNED NOT NULL,
  `day_number` SMALLINT UNSIGNED NOT NULL,
  `title` VARCHAR(200) NOT NULL,
  `description` TEXT NULL,
  CONSTRAINT `fk_itineraries_tour` FOREIGN KEY (`tour_id`) REFERENCES `tours` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `tour_images` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `tour_id` INT UNSIGNED NOT NULL,
  `image_url` VARCHAR(255) NOT NULL,
  `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
  CONSTRAINT `fk_images_tour` FOREIGN KEY (`tour_id`) REFERENCES `tours` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `tour_departures` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `tour_id` INT UNSIGNED NOT NULL,
  `departure_date` DATE NOT NULL,
  `return_date` DATE NULL,
  `capacity` INT UNSIGNED NOT NULL DEFAULT 0,
  `adult_price` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `child_price` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `status` VARCHAR(30) NOT NULL DEFAULT 'open',
  `booked_seats` INT UNSIGNED NOT NULL DEFAULT 0,
  `min_participants` INT UNSIGNED NOT NULL DEFAULT 1,
  `booking_deadline` DATETIME NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_departures_tour` FOREIGN KEY (`tour_id`) REFERENCES `tours` (`id`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `bookings` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `booking_code` VARCHAR(50) NOT NULL UNIQUE,
  `user_id` INT UNSIGNED NOT NULL,
  `departure_id` INT UNSIGNED NOT NULL,
  `contact_name` VARCHAR(150) NOT NULL,
  `contact_phone` VARCHAR(30) NOT NULL,
  `contact_email` VARCHAR(190) NOT NULL,
  `adult_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `child_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `adult_price` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `child_price` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `total_amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `status` VARCHAR(30) NOT NULL DEFAULT 'pending',
  `payment_status` VARCHAR(30) NOT NULL DEFAULT 'unpaid',
  `deposit_amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `remaining_amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `deposit_deadline` DATETIME NULL,
  `balance_deadline` DATETIME NULL,
  `expired_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_bookings_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_bookings_departure` FOREIGN KEY (`departure_id`) REFERENCES `tour_departures` (`id`),
  CONSTRAINT `chk_bookings_guest_count` CHECK (`adult_count` + `child_count` > 0),
  CONSTRAINT `chk_bookings_amounts` CHECK (`total_amount` >= 0 AND `deposit_amount` >= 0 AND `remaining_amount` >= 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `booking_passengers` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `booking_id` INT UNSIGNED NOT NULL,
  `full_name` VARCHAR(150) NOT NULL,
  `birth_date` DATE NULL,
  `gender` VARCHAR(30) NULL,
  CONSTRAINT `fk_passengers_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `vehicle_types` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(150) NOT NULL,
  `seat_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `price` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `status` VARCHAR(30) NOT NULL DEFAULT 'active'
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `vehicles` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `vehicle_type_id` INT UNSIGNED NOT NULL,
  `license_plate` VARCHAR(30) NOT NULL UNIQUE,
  `vehicle_name` VARCHAR(150) NOT NULL,
  `seat_capacity` INT UNSIGNED NOT NULL DEFAULT 0,
  `status` VARCHAR(30) NOT NULL DEFAULT 'available',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_vehicles_type` FOREIGN KEY (`vehicle_type_id`) REFERENCES `vehicle_types` (`id`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `booking_vehicles` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `booking_id` INT UNSIGNED NOT NULL,
  `vehicle_type_id` INT UNSIGNED NOT NULL,
  `vehicle_id` INT UNSIGNED NULL,
  `pickup_location` VARCHAR(255) NULL,
  `dropoff_location` VARCHAR(255) NULL,
  `pickup_time` DATETIME NULL,
  `transport_fee` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `status` VARCHAR(30) NOT NULL DEFAULT 'requested',
  CONSTRAINT `fk_booking_vehicles_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_booking_vehicles_type` FOREIGN KEY (`vehicle_type_id`) REFERENCES `vehicle_types` (`id`),
  CONSTRAINT `fk_booking_vehicles_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles` (`id`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `payments` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `booking_id` INT UNSIGNED NOT NULL,
  `payment_type` VARCHAR(30) NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `method` VARCHAR(50) NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'pending',
  `due_at` DATETIME NULL,
  CONSTRAINT `fk_payments_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`),
  UNIQUE KEY `uq_payments_booking_type` (`booking_id`, `payment_type`),
  CONSTRAINT `chk_payments_amount` CHECK (`amount` >= 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `payment_transactions` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `payment_id` INT UNSIGNED NOT NULL,
  `transfer_content` VARCHAR(255) NULL,
  `note` TEXT NULL,
  `proof_image` VARCHAR(255) NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'pending',
  `submitted_at` DATETIME NULL,
  `verified_by` INT UNSIGNED NULL,
  `received_amount` DECIMAL(12,2) NULL,
  `received_at` DATETIME NULL,
  `verify_note` TEXT NULL,
  `transaction_at` DATETIME NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_transactions_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`),
  CONSTRAINT `fk_transactions_user` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `cancellation_policies` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `days_before` INT NOT NULL,
  `refund_percent` DECIMAL(5,2) NOT NULL DEFAULT 0,
  `applies_to` VARCHAR(50) NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `cancellation_conditions` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `policy_id` INT UNSIGNED NOT NULL,
  `tour_id` INT UNSIGNED NOT NULL,
  `allowed_booking_status` VARCHAR(100) NULL,
  `allowed_payment_status` VARCHAR(100) NULL,
  `min_days_before` INT NULL,
  `allow_after_departure` TINYINT(1) NOT NULL DEFAULT 0,
  `require_reason` TINYINT(1) NOT NULL DEFAULT 1,
  `status` VARCHAR(30) NOT NULL DEFAULT 'active',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_conditions_policy` FOREIGN KEY (`policy_id`) REFERENCES `cancellation_policies` (`id`),
  CONSTRAINT `fk_conditions_tour` FOREIGN KEY (`tour_id`) REFERENCES `tours` (`id`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `cancellation_requests` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `booking_id` INT UNSIGNED NOT NULL,
  `reason` TEXT NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'pending',
  `reviewed_by` INT UNSIGNED NULL,
  `reject_reason` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `reviewed_at` DATETIME NULL,
  `requested_by` INT UNSIGNED NOT NULL,
  `cancel_source` VARCHAR(30) NULL,
  `cancel_reason_type` VARCHAR(50) NULL,
  CONSTRAINT `fk_cancellations_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`),
  CONSTRAINT `fk_cancellations_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_cancellations_requester` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `refunds` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `cancellation_request_id` INT UNSIGNED NOT NULL,
  `paid_amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `refund_percent` DECIMAL(5,2) NOT NULL DEFAULT 0,
  `proposed_amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `proposed_by` INT UNSIGNED NULL,
  `note` TEXT NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'pending',
  `approved_by` INT UNSIGNED NULL,
  `reject_reason` TEXT NULL,
  `approved_at` DATETIME NULL,
  `actual_amount` DECIMAL(12,2) NULL,
  `refunded_at` DATETIME NULL,
  `applied_policy_id` INT UNSIGNED NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_refunds_request` FOREIGN KEY (`cancellation_request_id`) REFERENCES `cancellation_requests` (`id`),
  CONSTRAINT `fk_refunds_proposer` FOREIGN KEY (`proposed_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_refunds_approver` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_refunds_policy` FOREIGN KEY (`applied_policy_id`) REFERENCES `cancellation_policies` (`id`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `booking_status_histories` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `booking_id` INT UNSIGNED NOT NULL,
  `old_status` VARCHAR(30) NULL,
  `new_status` VARCHAR(30) NOT NULL,
  `changed_by` INT UNSIGNED NULL,
  `note` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_status_history_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_status_history_user` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `booking_change_histories` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `booking_id` INT UNSIGNED NOT NULL,
  `changed_by` INT UNSIGNED NULL,
  `change_type` VARCHAR(50) NOT NULL,
  `old_value` TEXT NULL,
  `new_value` TEXT NULL,
  `change_reason` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_change_history_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_change_history_user` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `email_otps` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `otp_code` VARCHAR(20) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `used_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_otps_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Unverified signups are stored here; no users row is created before email verification.
CREATE TABLE IF NOT EXISTS `registration_otps` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `full_name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(190) NOT NULL UNIQUE,
  `phone` VARCHAR(30) NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `otp_hash` VARCHAR(255) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `resend_available_at` DATETIME NOT NULL,
  `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `used_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY `idx_registration_otps_expiry` (`expires_at`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `registration_otp_send_logs` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `registration_otp_id` BIGINT UNSIGNED NOT NULL,
  `sent_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_registration_otp_send_time` (`registration_otp_id`, `sent_at`),
  CONSTRAINT `fk_registration_otp_send_logs_otp` FOREIGN KEY (`registration_otp_id`)
    REFERENCES `registration_otps` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Password reset requests are separate from registration OTPs and legacy email_otps.
CREATE TABLE IF NOT EXISTS `password_reset_otps` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `otp_hash` VARCHAR(255) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `resend_available_at` DATETIME NOT NULL,
  `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `otp_used_at` DATETIME NULL,
  `reset_token_hash` CHAR(64) NULL,
  `reset_session_hash` CHAR(64) NULL,
  `reset_expires_at` DATETIME NULL,
  `completed_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `user_id` (`user_id`),
  KEY `idx_password_reset_otps_expiry` (`expires_at`),
  CONSTRAINT `fk_password_reset_otps_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `password_reset_otp_send_logs` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `ip_address` VARBINARY(16) NOT NULL,
  `sent_at` DATETIME NOT NULL,
  KEY `idx_password_reset_send_ip_time` (`ip_address`, `sent_at`),
  KEY `idx_password_reset_send_time` (`sent_at`),
  KEY `idx_password_reset_send_user_time` (`user_id`, `sent_at`),
  CONSTRAINT `fk_password_reset_send_logs_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `user_preferences` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `category_id` INT UNSIGNED NULL,
  `destination_id` INT UNSIGNED NULL,
  `min_price` DECIMAL(12,2) NULL,
  `max_price` DECIMAL(12,2) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_preferences_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_preferences_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`),
  CONSTRAINT `fk_preferences_destination` FOREIGN KEY (`destination_id`) REFERENCES `destinations` (`id`),
  CONSTRAINT `chk_preferences_price_range` CHECK (`min_price` IS NULL OR `max_price` IS NULL OR `min_price` <= `max_price`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `reviews` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `booking_id` INT UNSIGNED NOT NULL,
  `rating` TINYINT UNSIGNED NOT NULL,
  `content` TEXT NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'visible',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_reviews_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`),
  UNIQUE KEY `uq_reviews_booking` (`booking_id`),
  CONSTRAINT `chk_reviews_rating` CHECK (`rating` BETWEEN 1 AND 5)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `review_reports` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `review_id` INT UNSIGNED NOT NULL,
  `reported_by` INT UNSIGNED NOT NULL,
  `reason` TEXT NOT NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'pending',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_reports_review` FOREIGN KEY (`review_id`) REFERENCES `reviews` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_reports_user` FOREIGN KEY (`reported_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `posts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `author_id` INT UNSIGNED NOT NULL,
  `title` VARCHAR(200) NOT NULL,
  `thumbnail` VARCHAR(255) NULL,
  `summary` TEXT NULL,
  `content` LONGTEXT NOT NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'draft',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_posts_author` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `support_requests` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NULL,
  `request_type` VARCHAR(50) NOT NULL,
  `content` TEXT NOT NULL,
  `contact_name` VARCHAR(150) NOT NULL,
  `contact_phone` VARCHAR(30) NULL,
  `contact_email` VARCHAR(190) NULL,
  `status` VARCHAR(30) NOT NULL DEFAULT 'pending',
  `handled_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_support_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `fk_support_handler` FOREIGN KEY (`handled_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `system_settings` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `setting_key` VARCHAR(100) NOT NULL UNIQUE,
  `setting_value` TEXT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `payment_adjustment_histories` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `payment_transaction_id` INT UNSIGNED NOT NULL,
  `adjusted_by` INT UNSIGNED NOT NULL,
  `old_amount` DECIMAL(12,2) NOT NULL,
  `new_amount` DECIMAL(12,2) NOT NULL,
  `adjustment_reason` TEXT NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_adjustments_transaction` FOREIGN KEY (`payment_transaction_id`) REFERENCES `payment_transactions` (`id`),
  CONSTRAINT `fk_adjustments_user` FOREIGN KEY (`adjusted_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB;
