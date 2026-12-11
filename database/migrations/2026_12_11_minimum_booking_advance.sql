-- Configure the default advance booking window from the FlyHigh functional specification.
-- Existing settings and business data are preserved.
INSERT IGNORE INTO system_settings (setting_key, setting_value)
VALUES ('minimum_booking_advance_days', '3');
