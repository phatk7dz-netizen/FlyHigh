# FlyHigh

Base Code website đặt tour du lịch bằng PHP thuần, MVC, MySQL và PDO.

## Yêu cầu

- PHP 8.1+, extension `pdo_mysql`
- MySQL/MariaDB
- Laragon hoặc PHP built-in server

## Cấu hình

Sao chép `.env.example` thành `.env`. Ứng dụng đọc cấu hình database từ `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`; SMTP từ `SMTP_*`; Google OAuth từ `GOOGLE_*`; và thanh toán SePay từ `FLYHIGH_BANK_*` cùng `SEPAY_WEBHOOK_SECRET`. Không đưa `.env` thật lên Git.

## Chạy local

```bash
php -S 127.0.0.1:8000 -t public public/index.php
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
- `app/Models`: truy cập dữ liệu đặt tour, thanh toán, quản trị và nhân viên.
- `app/Views`: giao diện, layout dùng chung và trang lỗi.
- `app/Helpers`: escape HTML, redirect, flash và CSRF.
- `app/Middleware`: kiểm tra đăng nhập và vai trò.
- `config`: cấu hình ứng dụng và PDO.
- `uploads`: chỗ lưu file upload, không commit file người dùng.
- `database`: nơi đặt SQL sau khi schema được xác nhận.

## Route

- Khách hàng đăng ký qua OTP email, đăng nhập hoặc dùng Google OAuth; có thể đặt lại mật khẩu bằng OTP.
- Khách hàng xem tour tại `/tours`, xem lịch khởi hành tại `/tour/{id}`, đặt chỗ tại `/departures/{id}/book`, theo dõi đơn tại `/bookings` và gửi yêu cầu hủy.
- Thanh toán QR SePay, quản lý tour và nội dung admin, cùng hàng đợi nghiệp vụ nhân viên đã được tích hợp. Các dịch vụ ngoài cần cấu hình SMTP, Google OAuth và SePay trước khi dùng.

## Database

- `database/flyhigh_schema.sql`: tạo 29 bảng theo các chức năng FlyHigh, không xóa bảng và không chèn dữ liệu tour mẫu.
- `database/seed_roles.sql`: tạo ba role hệ thống `customer`, `staff`, `admin` để đăng ký/đăng nhập phân quyền hoạt động.
- `database/seed_demo_tours.sql`: dữ liệu tour và lịch khởi hành mẫu để thử luồng khách hàng trên máy phát triển.

Chạy theo thứ tự:

```bash
mysql -u root -p < database/flyhigh_schema.sql
mysql -u root -p < database/seed_roles.sql
# Tùy chọn trên môi trường phát triển
mysql -u root -p flyhigh < database/seed_demo_tours.sql
```

Với database hiện hữu, chỉ chạy migration phù hợp với schema đó và mỗi migration một lần. Các migration OTP là `database/add_registration_otps.sql`, `database/migrations/2026_12_03_registration_otp_send_logs.sql` và `database/migrations/2026_12_04_password_reset_otps.sql`. SePay dùng `database/upgrade_sepay.sql`; admin/staff dùng migrations ngày 12_04 và 12_06. Migrations 12_07–12_10 là cầu nối tương thích cho schema cũ đang chạy ở nhánh này; chúng thêm cột/triggers và không được áp dụng mù quáng lên database mới đã có các cột đó.

Để cài chính sách hủy tour mặc định sau khi đã chạy migrations admin/staff, chạy lần lượt các migrations `2026_12_12_policy_description_and_booking_history.sql`, `2026_12_13_default_unpaid_cancellation_policy.sql` và `2026_12_14_default_paid_cancellation_policy.sql` trong `database/migrations/`. Các mức mặc định chỉ được thêm cho nhóm đơn chưa có chính sách.

Để dùng Trợ lý FlyHigh trên giao diện khách hàng, chạy `database/migrations/2026_12_16_create_chatbot_tables.sql`. Chatbot trả lời bằng dữ liệu tour và hướng dẫn có sẵn khi chưa cấu hình AI. Để dùng một nhà cung cấp AI, đặt `CHATBOT_PROVIDER` cùng khóa và tên mô hình tương ứng trong `.env`. Đặt `CHATBOT_ENABLED=false` để tắt chatbot.

Luồng nhân viên gửi đề xuất hủy để quản trị viên duyệt dùng migration `database/migrations/2026_12_15_admin_cancellation_review.sql`.

Để gửi OTP thật, cấu hình SMTP trong `.env` bằng Gmail App Password hoặc một SMTP server hợp lệ. Google OAuth cần callback URL khớp cấu hình Google Cloud. SePay cần tài khoản nhận tiền, secret HMAC và webhook URL HTTPS công khai; môi trường local không nhận webhook trực tiếp từ SePay.

## Bảo mật

Form POST có CSRF token, mật khẩu dùng `password_hash/password_verify`, truy vấn dữ liệu dùng prepared statement. Không commit mật khẩu thật hoặc file `.env` lên Git.
# Thanh toán QR SePay

1. Copy `.env.example` thành `.env`; điền DB và `SEPAY_WEBHOOK_SECRET` bằng HMAC secret trong cấu hình webhook SePay. Không commit `.env`.
2. Chạy `database/upgrade_sepay.sql` một lần trên database FlyHigh hiện có (phpMyAdmin Laragon → SQL). Migration thêm unique SePay transaction ID và bảng log webhook, không thay bảng thanh toán hiện hữu.
3. Trong SePay, tạo webhook nhận giao dịch tiền vào và chọn HMAC-SHA256. Khi ứng dụng chạy dưới Laragon ở `http://localhost/FlyHigh`, URL là `http://localhost/FlyHigh/sepay/webhook` (để nhận từ SePay Live cần domain HTTPS công khai; không dùng localhost).
4. Sandbox: bật Test mode, tạo webhook kiểu nhận qua CLI và HMAC secret; chạy CLI theo command SePay hiển thị, forward vào `localhost/FlyHigh/sepay/webhook`. Nếu app chạy bằng virtual host, forward `localhost/sepay/webhook`. Chỉ dùng SePay sandbox test data.
5. Webhook chỉ lưu thông tin SePay gửi về làm dữ liệu đối soát và đưa giao dịch vào hàng chờ. Nhân viên phải kiểm tra giao dịch thực tế trên tài khoản ngân hàng rồi xác nhận thủ công; webhook không tự đánh dấu đã thanh toán hoặc xác nhận booking. Giao dịch thiếu/thừa tiền, sai nội dung hoặc hết hạn được ghi trong sepay_webhook_events.processing_status để xử lý.

Trang thanh toán có thể hiển thị trạng thái sau khi nhân viên đối soát; không coi callback ngân hàng là xác nhận thanh toán. QR được sinh theo số tài khoản, số tiền và nội dung chuyển khoản riêng của từng khoản thanh toán. Cần cấu hình bank BIN, số tài khoản và webhook secret để bật đầy đủ tích hợp.

## Admin, nhân viên và đăng nhập Google

- Admin/nhân viên: các màn hình và route được tích hợp từ nhánh `feature/admin` (nhánh này đã chứa lịch sử `nhanvien`). Chạy migration `database/migrations/2026_12_04_staff_operations.sql` và `database/migrations/2026_12_06_admin_operations.sql` một lần trên môi trường mới.
- Google sign-in: tạo OAuth Client ID loại Web application trong Google Cloud, thêm Authorized redirect URI chính xác là `http://localhost/FlyHigh/auth/google/callback`, rồi điền `GOOGLE_CLIENT_ID` và `GOOGLE_CLIENT_SECRET` trong `.env`. Callback phải trùng URI đã khai báo trên Google Cloud. Local Laragon mặc định: `http://localhost/FlyHigh/auth/google/callback`.
- Cơ sở dữ liệu hiện tại đã được bổ sung migration Google, staff/admin và SePay trong môi trường làm việc này. Với database khác, chạy lần lượt các migration tương ứng trong `database/` và `database/migrations/`.
- Nhánh GitHub `feature/khach-hang` là công cụ xem cấu trúc database thay thế entry point website; không gộp để tránh thay luồng khách hàng FlyHigh bằng API kiểm tra schema. Luồng khách hàng hiện tại tiếp tục được giữ từ nhánh `khachhang`.
