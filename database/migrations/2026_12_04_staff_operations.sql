-- Staff operations: audit fields and histories missing from the original schema.
-- This migration only adds nullable columns and new tables; it does not delete data.
USE `flyhigh`;

ALTER TABLE `payment_transactions`
  ADD COLUMN `transaction_reference` VARCHAR(150) NULL AFTER `transfer_content`,
  ADD UNIQUE KEY `uq_payment_transaction_reference` (`transaction_reference`);

ALTER TABLE `refunds`
  ADD COLUMN `transaction_reference` VARCHAR(150) NULL AFTER `actual_amount`,
  ADD COLUMN `recorded_by` INT UNSIGNED NULL AFTER `approved_by`,
  ADD COLUMN `recorded_at` DATETIME NULL AFTER `recorded_by`,
  ADD CONSTRAINT `fk_refunds_recorder` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`);

ALTER TABLE `review_reports`
  ADD COLUMN `resolution` VARCHAR(30) NULL AFTER `status`,
  ADD COLUMN `resolution_note` TEXT NULL AFTER `resolution`,
  ADD COLUMN `reviewed_by` INT UNSIGNED NULL AFTER `resolution_note`,
  ADD COLUMN `reviewed_at` DATETIME NULL AFTER `reviewed_by`,
  ADD CONSTRAINT `fk_review_reports_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`);

ALTER TABLE `support_requests`
  ADD COLUMN `staff_response` TEXT NULL AFTER `handled_by`,
  ADD COLUMN `handled_at` DATETIME NULL AFTER `staff_response`,
  ADD COLUMN `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `handled_at`;

CREATE TABLE IF NOT EXISTS `tour_departure_status_histories` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `departure_id` INT UNSIGNED NOT NULL,
  `old_status` VARCHAR(30) NOT NULL,
  `new_status` VARCHAR(30) NOT NULL,
  `changed_by` INT UNSIGNED NOT NULL,
  `note` TEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_departure_history_departure` FOREIGN KEY (`departure_id`) REFERENCES `tour_departures` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_departure_history_user` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`),
  INDEX `idx_departure_history_created` (`departure_id`, `created_at`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `support_request_histories` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `support_request_id` INT UNSIGNED NOT NULL,
  `old_status` VARCHAR(30) NULL,
  `new_status` VARCHAR(30) NOT NULL,
  `response` TEXT NULL,
  `changed_by` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_support_history_request` FOREIGN KEY (`support_request_id`) REFERENCES `support_requests` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_support_history_user` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`),
  INDEX `idx_support_history_created` (`support_request_id`, `created_at`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `refund_transaction_histories` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `refund_id` INT UNSIGNED NOT NULL,
  `transaction_reference` VARCHAR(150) NULL,
  `amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `status` VARCHAR(30) NOT NULL,
  `note` TEXT NULL,
  `recorded_by` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_refund_history_refund` FOREIGN KEY (`refund_id`) REFERENCES `refunds` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_refund_history_user` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`),
  INDEX `idx_refund_history_created` (`refund_id`, `created_at`),
  UNIQUE KEY `uq_refund_transaction_reference` (`transaction_reference`)
) ENGINE=InnoDB;
