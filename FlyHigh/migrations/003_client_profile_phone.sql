-- Required by the client profile and booking contact flow.
ALTER TABLE users ADD COLUMN phone VARCHAR(30) NULL AFTER email;
ALTER TABLE bookings ADD COLUMN contact_phone VARCHAR(30) NULL AFTER contact_email;
