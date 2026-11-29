# FlyHigh

Ứng dụng web đặt tour du lịch viết bằng PHP thuần, sử dụng PDO để kết nối MySQL.

## Yêu cầu

- PHP 8.0 trở lên
- MySQL
- PDO và `pdo_mysql`

## Cấu hình

Mặc định ứng dụng kết nối tới database `flyhigh` với:

```text
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=flyhigh
DB_USER=root
DB_PASSWORD=
```

Có thể thay đổi các giá trị trên bằng biến môi trường trước khi chạy ứng dụng.

## Chạy local

Từ thư mục dự án, chạy:

```bash
php -S localhost:8000
```

Sau đó mở <http://localhost:8000>.

## Các route chính

- `/` — trang chủ
- `/tours` — danh sách tour
- `/tour/{id}` — chi tiết tour
- `/login` — đăng nhập
- `/register` — đăng ký
- `/admin/dashboard` — trang quản trị

## Cấu trúc chính

- `index.php` — entry point và router đơn giản
- `routes/web.php` — khai báo route
- `app/Controllers` — xử lý request
- `app/Models` — truy vấn dữ liệu
- `app/Views` — giao diện
- `config/database.php` — kết nối database

Không commit mật khẩu thật hoặc thông tin nhạy cảm lên GitHub.
