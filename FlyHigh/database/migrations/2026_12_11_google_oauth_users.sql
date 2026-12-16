-- Google OAuth support for the FlyHigh customer application.
-- Additive only: no rows or columns are removed. Do not run automatically on production.
-- Before adding the unique Google ID index, inspect for duplicates and stop if any are returned:
-- SELECT google_id, COUNT(*) FROM users WHERE google_id IS NOT NULL GROUP BY google_id HAVING COUNT(*) > 1;
USE `flyhigh`;

-- Google-only accounts have no local password. Existing password hashes remain unchanged.
ALTER TABLE `users` MODIFY COLUMN `password` VARCHAR(255) NULL;

SET @google_id_column_exists = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'google_id'
);
SET @google_id_column_sql = IF(
  @google_id_column_exists = 0,
  'ALTER TABLE `users` ADD COLUMN `google_id` VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER `email`',
  'SELECT 1'
);
PREPARE google_id_column_stmt FROM @google_id_column_sql;
EXECUTE google_id_column_stmt;
DEALLOCATE PREPARE google_id_column_stmt;

SET @avatar_column_exists = (
  SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'avatar_url'
);
SET @avatar_column_sql = IF(
  @avatar_column_exists = 0,
  'ALTER TABLE `users` ADD COLUMN `avatar_url` VARCHAR(512) NULL AFTER `email_verified_at`',
  'SELECT 1'
);
PREPARE avatar_column_stmt FROM @avatar_column_sql;
EXECUTE avatar_column_stmt;
DEALLOCATE PREPARE avatar_column_stmt;

SET @google_id_unique_exists = (
  SELECT COUNT(*) FROM (
    SELECT INDEX_NAME
    FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND NON_UNIQUE = 0
    GROUP BY INDEX_NAME
    HAVING COUNT(*) = 1 AND MAX(COLUMN_NAME) = 'google_id'
  ) AS existing_google_unique_indexes
);
SET @google_id_unique_sql = IF(
  @google_id_unique_exists = 0,
  'ALTER TABLE `users` ADD UNIQUE KEY `uq_users_google_id` (`google_id`)',
  'SELECT 1'
);
PREPARE google_id_unique_stmt FROM @google_id_unique_sql;
EXECUTE google_id_unique_stmt;
DEALLOCATE PREPARE google_id_unique_stmt;
