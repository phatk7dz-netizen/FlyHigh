ALTER TABLE tours MODIFY COLUMN name VARCHAR(255) NOT NULL;

UPDATE system_settings SET setting_value = '25' WHERE setting_key = 'deposit_percent';
