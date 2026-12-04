-- Store password-reset challenges separately from registration OTPs.
-- Safe to apply to existing databases; existing account and OTP data is untouched.
USE `flyhigh`;

CREATE TABLE IF NOT EXISTS `password_reset_otps` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL UNIQUE,
  `otp_hash` VARCHAR(255) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `resend_available_at` DATETIME NOT NULL,
  `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `otp_used_at` DATETIME NULL,
  `reset_token_hash` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
  `reset_session_hash` CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
  `reset_expires_at` DATETIME NULL,
  `completed_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_password_reset_otps_expiry` (`expires_at`),
  CONSTRAINT `fk_password_reset_otps_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `password_reset_otp_send_logs` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT UNSIGNED NOT NULL,
  `ip_address` VARBINARY(16) NOT NULL,
  `sent_at` DATETIME NOT NULL,
  INDEX `idx_password_reset_send_time` (`sent_at`),
  INDEX `idx_password_reset_send_user_time` (`user_id`, `sent_at`),
  INDEX `idx_password_reset_send_ip_time` (`ip_address`, `sent_at`),
  CONSTRAINT `fk_password_reset_send_logs_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB;
