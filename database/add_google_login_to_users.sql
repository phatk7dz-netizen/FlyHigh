-- Run once on an existing FlyHigh database to support Google sign-in.
-- Existing password accounts are preserved; Google accounts may have NULL password.
ALTER TABLE `users`
  MODIFY COLUMN `password` VARCHAR(255) NULL,
  ADD COLUMN `google_id` VARCHAR(255) NULL UNIQUE AFTER `password`,
  ADD COLUMN `avatar_url` VARCHAR(512) NULL AFTER `google_id`;
