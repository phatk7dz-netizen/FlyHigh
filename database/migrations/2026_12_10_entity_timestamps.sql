-- Timestamps used by account/admin/staff listings; existing rows remain NULL rather than receiving invented dates.
ALTER TABLE users ADD COLUMN created_at DATETIME NULL, ADD COLUMN updated_at DATETIME NULL;
ALTER TABLE bookings ADD COLUMN created_at DATETIME NULL, ADD COLUMN updated_at DATETIME NULL;
ALTER TABLE tours ADD COLUMN created_at DATETIME NULL;
ALTER TABLE tour_departures ADD COLUMN updated_at DATETIME NULL;
DELIMITER $$
CREATE TRIGGER timestamps_users_bi BEFORE INSERT ON users FOR EACH ROW
BEGIN SET NEW.created_at=COALESCE(NEW.created_at,CURRENT_TIMESTAMP); SET NEW.updated_at=COALESCE(NEW.updated_at,CURRENT_TIMESTAMP); END$$
CREATE TRIGGER timestamps_users_bu BEFORE UPDATE ON users FOR EACH ROW
BEGIN SET NEW.updated_at=CURRENT_TIMESTAMP; END$$
CREATE TRIGGER timestamps_bookings_bi BEFORE INSERT ON bookings FOR EACH ROW
BEGIN SET NEW.created_at=COALESCE(NEW.created_at,CURRENT_TIMESTAMP); SET NEW.updated_at=COALESCE(NEW.updated_at,CURRENT_TIMESTAMP); END$$
CREATE TRIGGER timestamps_bookings_bu BEFORE UPDATE ON bookings FOR EACH ROW
BEGIN SET NEW.updated_at=CURRENT_TIMESTAMP; END$$
CREATE TRIGGER timestamps_tours_bi BEFORE INSERT ON tours FOR EACH ROW
BEGIN SET NEW.created_at=COALESCE(NEW.created_at,CURRENT_TIMESTAMP); END$$
CREATE TRIGGER timestamps_departures_bu BEFORE UPDATE ON tour_departures FOR EACH ROW
BEGIN SET NEW.updated_at=CURRENT_TIMESTAMP; END$$
CREATE TRIGGER timestamps_departures_bi BEFORE INSERT ON tour_departures FOR EACH ROW
BEGIN SET NEW.updated_at=COALESCE(NEW.updated_at,CURRENT_TIMESTAMP); END$$
DELIMITER ;
