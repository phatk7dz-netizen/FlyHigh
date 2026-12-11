-- Add columns referenced by customer/staff workflows but absent from the live Laragon schema.
-- Existing rows stay NULL in these new timestamp fields; only new records receive timestamps.
ALTER TABLE cancellation_requests ADD COLUMN created_at DATETIME NULL;
ALTER TABLE refunds ADD COLUMN created_at DATETIME NULL, ADD COLUMN updated_at DATETIME NULL;
ALTER TABLE review_reports ADD COLUMN created_at DATETIME NULL;
ALTER TABLE support_requests ADD COLUMN contact_phone VARCHAR(30) NULL, ADD COLUMN created_at DATETIME NULL, ADD COLUMN updated_at DATETIME NULL;

DELIMITER $$
CREATE TRIGGER live_cancellations_bi BEFORE INSERT ON cancellation_requests FOR EACH ROW
BEGIN SET NEW.created_at=COALESCE(NEW.created_at,CURRENT_TIMESTAMP); END$$
CREATE TRIGGER live_refunds_bi BEFORE INSERT ON refunds FOR EACH ROW
BEGIN SET NEW.created_at=COALESCE(NEW.created_at,CURRENT_TIMESTAMP); SET NEW.updated_at=COALESCE(NEW.updated_at,CURRENT_TIMESTAMP); END$$
CREATE TRIGGER live_reports_bi BEFORE INSERT ON review_reports FOR EACH ROW
BEGIN SET NEW.created_at=COALESCE(NEW.created_at,CURRENT_TIMESTAMP); END$$
CREATE TRIGGER live_support_bi BEFORE INSERT ON support_requests FOR EACH ROW
BEGIN SET NEW.created_at=COALESCE(NEW.created_at,CURRENT_TIMESTAMP); SET NEW.updated_at=COALESCE(NEW.updated_at,CURRENT_TIMESTAMP); END$$
CREATE TRIGGER live_support_bu BEFORE UPDATE ON support_requests FOR EACH ROW
BEGIN SET NEW.updated_at=CURRENT_TIMESTAMP; END$$
DELIMITER ;
