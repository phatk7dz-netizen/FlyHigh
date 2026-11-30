-- Khôi phục bảng/cột đã loại bỏ trước đó.
USE `flyhigh`;

ALTER TABLE `tour_departures`
  ADD COLUMN `min_participants` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `booked_seats`;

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
