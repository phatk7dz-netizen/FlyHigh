-- Add the missing enable/disable flag for existing cancellation policies.
ALTER TABLE `cancellation_policies`
    ADD COLUMN `status` ENUM('active','inactive') NOT NULL DEFAULT 'active';
