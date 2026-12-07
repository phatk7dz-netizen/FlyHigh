-- Optional additive migration. Existing records retain NULL dates.
ALTER TABLE posts ADD COLUMN published_at DATETIME NULL DEFAULT NULL;
ALTER TABLE reviews ADD COLUMN created_at DATETIME NULL DEFAULT NULL;
ALTER TABLE reviews ALTER COLUMN created_at SET DEFAULT CURRENT_TIMESTAMP;
