# FlyHigh

Base Code website đặt tour du lịch bằng PHP thuần, MVC, MySQL và PDO.

## Yêu cầu

- PHP 8.1+, extension `pdo_mysql`
- MySQL/MariaDB
- Laragon hoặc PHP built-in server

## Cấu hình

Ứng dụng đọc các biến môi trường `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`. Mặc định lần lượt là `127.0.0.1`, `3306`, `flyhigh`, `root`, chuỗi rỗng.

## Chạy local

```bash
php -S localhost:8000 -t public
```

Mở `http://localhost:8000`. Với Laragon, có thể trỏ document root vào thư mục `public`; `public/index.php` chuyển request về entry point chung.

Nếu PHP CLI của Laragon báo lỗi quyền ghi phiên, chạy trong PowerShell với thư mục tạm của người dùng.

```powershell
php -d "session.save_path=$env:TEMP" -S localhost:8000 -t public
```

## Cấu trúc

- `index.php`, `public/index.php`: front controller và điểm vào web.
- `routes/web.php`: toàn bộ route và controller action.
- `app/Controllers`: nhận request, điều phối Model/View.
- `app/Models`: truy cập dữ liệu; các model module hiện là bộ khung.
- `app/Views`: giao diện, layout dùng chung và trang lỗi.
- `app/Helpers`: escape HTML, redirect, flash và CSRF.
- `app/Middleware`: kiểm tra đăng nhập và vai trò.
- `config`: cấu hình ứng dụng và PDO.
- `uploads`: chỗ lưu file upload, không commit file người dùng.
- `database`: nơi đặt SQL sau khi schema được xác nhận.

## Route

- Khách hàng xem tour tại `/tours`, xem lịch khởi hành tại `/tour/{id}` và đặt chỗ tại `/departures/{id}/book`.
- Sau khi đăng nhập, khách có thể cập nhật hồ sơ tại `/account`, xem đơn tại `/bookings` và gửi yêu cầu hủy từ trang chi tiết đơn.
- Trạng thái thanh toán hiển thị trong chi tiết đơn. Tích hợp thanh toán trực tuyến và duyệt yêu cầu hủy thuộc các module nghiệp vụ tiếp theo.

## Database

- `database/flyhigh_schema.sql`: tạo 29 bảng theo ERD `FlyHigh_ERD_Completed.drawio`, không xóa bảng và không chèn dữ liệu tour mẫu.
- `database/seed_roles.sql`: tạo ba role hệ thống `customer`, `staff`, `admin` để đăng ký/đăng nhập phân quyền hoạt động.
- `database/seed_demo_tours.sql`: dữ liệu tour và lịch khởi hành mẫu để thử luồng khách hàng trên máy phát triển.

Chạy theo thứ tự:

```bash
mysql -u root -p < database/flyhigh_schema.sql
mysql -u root -p < database/seed_roles.sql
# Tùy chọn trên môi trường phát triển
mysql -u root -p flyhigh < database/seed_demo_tours.sql
```

Với database cũ đã có `bookings.points_used` và chưa có `tour_departures.booked_seats`, chạy `mysql -u root -p flyhigh < database/upgrade_legacy_customer.sql` một lần trước khi thêm dữ liệu mẫu.

## Bảo mật

Form POST có CSRF token, mật khẩu dùng `password_hash/password_verify`, truy vấn dữ liệu dùng prepared statement. Không commit mật khẩu thật hoặc file `.env` lên Git.
