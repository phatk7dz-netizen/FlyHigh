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
php -S 127.0.0.1:8000 router.php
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
# Thanh toán QR SePay

1. Copy `.env.example` thành `.env`; điền DB và `SEPAY_WEBHOOK_SECRET` bằng HMAC secret trong cấu hình webhook SePay. Không commit `.env`.
2. Chạy `database/upgrade_sepay.sql` một lần trên database FlyHigh hiện có (phpMyAdmin Laragon → SQL). Migration thêm unique SePay transaction ID và bảng log webhook, không thay bảng thanh toán hiện hữu.
3. Trong SePay, tạo webhook nhận giao dịch tiền vào và chọn HMAC-SHA256. Khi ứng dụng chạy dưới Laragon ở `http://localhost/FlyHigh`, URL là `http://localhost/FlyHigh/sepay/webhook` (để nhận từ SePay Live cần domain HTTPS công khai; không dùng localhost).
4. Sandbox: bật Test mode, tạo webhook kiểu nhận qua CLI và HMAC secret; chạy CLI theo command SePay hiển thị, forward vào `localhost/FlyHigh/sepay/webhook`. Nếu app chạy bằng virtual host, forward `localhost/sepay/webhook`. Chỉ dùng SePay sandbox test data.
5. Sau khi webhook xác nhận tiền cọc, đơn chuyển sang partial và lần mở thanh toán kế tiếp tạo QR số dư. Webhook chỉ hoàn tất khi HMAC đúng, timestamp trong 5 phút, tiền vào đúng tài khoản, transfer reference khớp và số tiền bằng chính xác khoản phải trả. Thiếu/thừa/sai nội dung/hết hạn được ghi ở `sepay_webhook_events.processing_status`, không tự xác nhận đơn.

Polling giao diện chạy mỗi 5 giây. QR được sinh động qua endpoint `vietqr.app` theo hướng dẫn SePay, với số tài khoản, số tiền và transfer reference per payment. Chức năng thanh toán thật chưa thể được xác nhận cho tới khi migration và webhook secret/account settings được cấu hình trên môi trường của bạn.

## Admin, nhân viên và đăng nhập Google

- Admin/nhân viên: các màn hình và route được tích hợp từ nhánh `feature/admin` (nhánh này đã chứa lịch sử `nhanvien`). Chạy migration `database/migrations/2026_12_04_staff_operations.sql` và `database/migrations/2026_12_06_admin_operations.sql` một lần trên môi trường mới.
- Google sign-in: cài dependency bằng `composer install`, sau đó cấu hình `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` và `GOOGLE_REDIRECT_URI` trong `.env`. Thêm cùng callback URI vào Google Cloud OAuth client. Local Laragon mặc định: `http://localhost/FlyHigh/auth/google/callback`.
- Cơ sở dữ liệu hiện tại đã được bổ sung migration Google, staff/admin và SePay trong môi trường làm việc này. Với database khác, chạy lần lượt các migration tương ứng trong `database/` và `database/migrations/`.
- Nhánh GitHub `feature/khach-hang` là công cụ xem cấu trúc database thay thế entry point website; không gộp để tránh thay luồng khách hàng FlyHigh bằng API kiểm tra schema. Luồng khách hàng hiện tại tiếp tục được giữ từ nhánh `khachhang`.
