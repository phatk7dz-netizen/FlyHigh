-- Idempotent guest defaults. In particular, a fresh roles table has no customer role.
INSERT INTO roles (name) VALUES ('customer')
ON DUPLICATE KEY UPDATE name = roles.name;

INSERT INTO system_settings (setting_key, setting_value)
SELECT 'min_booking_days_before_departure', '3'
WHERE NOT EXISTS (
    SELECT 1 FROM system_settings WHERE setting_key = 'min_booking_days_before_departure'
);
