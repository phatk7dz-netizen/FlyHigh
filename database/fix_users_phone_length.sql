-- Align existing databases with flyhigh_schema.sql.
-- The registration flow accepts phone numbers up to 30 characters.
USE `flyhigh`;

ALTER TABLE `users`
  MODIFY `phone` VARCHAR(30) NULL;
