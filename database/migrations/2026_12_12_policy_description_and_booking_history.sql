-- Safe to run on both the current Laragon schema and new FlyHigh databases.
SET @flyhigh_sql = IF(
    EXISTS (SELECT 1 FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'cancellation_policies' AND column_name = 'description'),
    'DO 0',
    'ALTER TABLE cancellation_policies ADD COLUMN description VARCHAR(500) NULL'
);
PREPARE flyhigh_upgrade FROM @flyhigh_sql;
EXECUTE flyhigh_upgrade;
DEALLOCATE PREPARE flyhigh_upgrade;

-- Keep missing historical dates unknown. New entries receive their actual timestamp.
SET @flyhigh_sql = IF(
    EXISTS (SELECT 1 FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'booking_status_histories' AND column_name = 'created_at'),
    'DO 0',
    'ALTER TABLE booking_status_histories ADD COLUMN created_at DATETIME NULL DEFAULT NULL'
);
PREPARE flyhigh_upgrade FROM @flyhigh_sql;
EXECUTE flyhigh_upgrade;
DEALLOCATE PREPARE flyhigh_upgrade;
SET @flyhigh_sql = IF(
    EXISTS (SELECT 1 FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'booking_status_histories' AND column_name = 'created_at'
              AND is_nullable = 'YES' AND column_default IS NULL),
    'ALTER TABLE booking_status_histories MODIFY COLUMN created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP',
    'DO 0'
);
PREPARE flyhigh_upgrade FROM @flyhigh_sql;
EXECUTE flyhigh_upgrade;
DEALLOCATE PREPARE flyhigh_upgrade;
