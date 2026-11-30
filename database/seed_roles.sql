-- Dữ liệu hệ thống tối thiểu để đăng nhập/đăng ký hoạt động.
-- Chạy sau flyhigh_schema.sql.
USE `flyhigh`;
INSERT INTO `roles` (`name`) VALUES ('customer'), ('staff'), ('admin')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);
