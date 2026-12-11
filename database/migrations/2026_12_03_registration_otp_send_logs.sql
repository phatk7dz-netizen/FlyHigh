-- Add rolling OTP resend history to an existing FlyHigh database.
-- Safe to run more than once; existing OTP and user rows are not deleted.
USE `flyhigh`;

CREATE TABLE IF NOT EXISTS `registration_otp_send_logs` (
  `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `registration_otp_id` BIGINT UNSIGNED NOT NULL,
  `sent_at` DATETIME NOT NULL,
  UNIQUE KEY `uq_registration_otp_send_time` (`registration_otp_id`, `sent_at`),
  CONSTRAINT `fk_registration_otp_send_logs_otp`
    FOREIGN KEY (`registration_otp_id`) REFERENCES `registration_otps` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

-- The old table has no send history, so it cannot prove how many codes were
-- sent recently. Conservatively seed the last five possible 60-second slots
-- from the latest row update for rows touched within the current 15-minute window.
INSERT IGNORE INTO `registration_otp_send_logs` (`registration_otp_id`, `sent_at`)
SELECT r.`id`, DATE_SUB(r.`updated_at`, INTERVAL slots.`seconds_ago` SECOND)
FROM `registration_otps` AS r
JOIN (
  SELECT 0 AS `seconds_ago`
  UNION ALL SELECT 60
  UNION ALL SELECT 120
  UNION ALL SELECT 180
  UNION ALL SELECT 240
) AS slots
WHERE r.`updated_at` > DATE_SUB(NOW(), INTERVAL 15 MINUTE);
