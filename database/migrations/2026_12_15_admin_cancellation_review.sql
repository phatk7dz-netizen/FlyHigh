SET @flyhigh_sql = IF(
    EXISTS (SELECT 1 FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'cancellation_requests' AND column_name = 'submitted_to_admin_at'),
    'DO 0',
    'ALTER TABLE cancellation_requests
        ADD COLUMN submitted_to_admin_at DATETIME NULL,
        ADD COLUMN submitted_by INT UNSIGNED NULL,
        ADD COLUMN submission_note TEXT NULL,
        ADD CONSTRAINT fk_cancellations_submitter FOREIGN KEY (submitted_by) REFERENCES users(id)'
);
PREPARE flyhigh_upgrade FROM @flyhigh_sql;
EXECUTE flyhigh_upgrade;
DEALLOCATE PREPARE flyhigh_upgrade;
