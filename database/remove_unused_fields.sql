-- Loại bỏ dữ liệu không có chức năng tương ứng trong FlyHigh_Yeu_cau_chuc_nang.md.
-- Kiểm tra backup trước khi chạy. Script này có tính phá hủy schema.
USE `flyhigh`;

-- min_participants không được dùng trong bất kỳ quy tắc nghiệp vụ nào.
ALTER TABLE `tour_departures`
  DROP COLUMN `min_participants`;

-- user_preferences là chức năng gợi ý/cá nhân hóa, không nằm trong danh sách chức năng.
DROP TABLE `user_preferences`;
