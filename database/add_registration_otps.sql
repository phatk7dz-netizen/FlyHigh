-- Pending registrations are kept here until their email OTP is verified.
-- This table intentionally does not reference users: no user exists yet.
USE `flyhigh`;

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
  INDEX `idx_registration_otps_expiry` (`expires_at`)
) ENGINE=InnoDB;

-- Send timestamps support the rolling per-email limit without storing another OTP.
CREATE TABLE IF NOT EXISTS `registration_otp_send_logs` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `registration_otp_id` BIGINT UNSIGNED NOT NULL,
  `sent_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_registration_otp_send_time` (`registration_otp_id`, `sent_at`),
  CONSTRAINT `fk_registration_otp_send_logs_otp`
    FOREIGN KEY (`registration_otp_id`) REFERENCES `registration_otps` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB;
