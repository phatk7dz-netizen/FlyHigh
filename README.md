# FlyHigh

Base Code website đặt tour du lịch bằng PHP thuần, MVC, MySQL và PDO.

## Yêu cầu

- PHP 8.0+ (khuyến nghị 8.1+), extension `pdo_mysql`
- MySQL/MariaDB
- Laragon hoặc PHP built-in server

## Cấu hình

Ứng dụng đọc các biến môi trường `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`. Mặc định lần lượt là `127.0.0.1`, `3306`, `flyhigh`, `root`, chuỗi rỗng.

Chưa có file SQL trong repository và môi trường kiểm tra hiện tại chưa cung cấp PHP/MySQL, nên không tạo dữ liệu giả hay tự thay đổi schema.

## Chạy local

```bash
php -S 127.0.0.1:8000 router.php
```

Mở `http://localhost:8000`. Với Laragon, có thể trỏ document root vào thư mục `public`; `public/index.php` chuyển request về entry point chung.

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

`/`, `/tours`, `/tour/{id}`, `/login`, `/register`, `/logout`, `/admin/dashboard`, `/staff/dashboard`.
Các route module như `/bookings`, `/vehicles`, `/payments` đã có controller/model/view placeholder để nhóm tiếp tục triển khai.

## Database

- `database/flyhigh_schema.sql`: tạo 29 bảng theo ERD `FlyHigh_ERD_Completed.drawio`, không xóa bảng và không chèn dữ liệu tour mẫu.
- `database/seed_roles.sql`: tạo ba role hệ thống `customer`, `staff`, `admin` để đăng ký/đăng nhập phân quyền hoạt động.

Chạy theo thứ tự:

```bash
mysql -u root -p < database/flyhigh_schema.sql
mysql -u root -p < database/seed_roles.sql
```

## Bảo mật

Form POST có CSRF token, mật khẩu dùng `password_hash/password_verify`, truy vấn dữ liệu dùng prepared statement. Không commit mật khẩu thật hoặc file `.env` lên Git.
