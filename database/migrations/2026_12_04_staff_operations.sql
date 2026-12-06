-- Additional audit tables required by staff workflows.
-- The FlyHigh database already contains transaction_reference and the native
-- status/note fields; this migration only creates the missing history tables.
USE `flyhigh`;

ALTER TABLE `review_reports`
  ADD COLUMN `resolution` VARCHAR(30) NULL,
  ADD COLUMN `resolution_note` TEXT NULL,
  ADD COLUMN `reviewed_by` BIGINT UNSIGNED NULL,
  ADD COLUMN `reviewed_at` DATETIME NULL;

CREATE TABLE IF NOT EXISTS `tour_departure_status_histories` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `departure_id` BIGINT UNSIGNED NOT NULL,
  `old_status` VARCHAR(30) NULL,
  `new_status` VARCHAR(30) NOT NULL,
  `changed_by` BIGINT UNSIGNED NULL,
  `note` TEXT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_departure_history_created` (`departure_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `support_request_histories` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `support_request_id` BIGINT UNSIGNED NOT NULL,
  `old_status` VARCHAR(30) NULL,
  `new_status` VARCHAR(30) NOT NULL,
  `response` TEXT NULL,
  `changed_by` BIGINT UNSIGNED NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_support_history_created` (`support_request_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `refund_transaction_histories` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `refund_id` BIGINT UNSIGNED NOT NULL,
  `transaction_reference` VARCHAR(150) NULL,
  `amount` DECIMAL(12,2) NOT NULL DEFAULT '0.00',
  `status` VARCHAR(30) NOT NULL,
  `note` TEXT NULL,
  `recorded_by` BIGINT UNSIGNED NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_refund_transaction_reference` (`transaction_reference`),
  KEY `idx_refund_history_created` (`refund_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
