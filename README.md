# FlyHigh

Ứng dụng PHP/MySQL cho website tour FlyHigh.

## Yêu cầu

- PHP 8.1+ với pdo_mysql, curl và openssl
- Apache với mod_rewrite
- MySQL/MariaDB

## Cài đặt

1. Đặt project trong thư mục web của Laragon.
2. Tạo database flyhigh và import schema nền nếu database chưa có các bảng users, roles, email_otps, tours.
3. Kiểm tra FlyHigh/config/database.php.
4. Sao chép FlyHigh/.env.example thành FlyHigh/.env.
5. Điền Gmail và App Password vào .env.
6. Bật extension=curl, extension=openssl và extension=pdo_mysql trong php.ini.
7. Restart Apache và MySQL.

## OTP email

Luồng: đăng ký, lưu thông tin tạm trong session, tạo OTP 6 số, gửi SMTP, xác nhận tối đa 5 lần trong 5 phút, ghi user active vào database, rồi đăng nhập.

Gmail cần bật 2-Step Verification và dùng App Password, không dùng mật khẩu Gmail thường. Nếu SMTP lỗi, xem error.log của Apache/Laragon; code không ghi password vào log.

Để test luồng không cần SMTP trên local, đặt APP_ENV=development và FLYHIGH_OTP_MOCK=true. Mock chỉ dùng để kiểm tra luồng; khi dùng thật đặt FLYHIGH_OTP_MOCK=false.

## Luồng khách hàng

- Khách đăng ký và xác thực OTP sẽ được chuyển vào khu vực khách hàng.
- Khách chọn tour, lịch khởi hành, số lượng khách và có thể yêu cầu xe đón.
- Hệ thống giữ chỗ trong database, tự tính 25% đặt cọc và 75% còn lại.
- Khách gửi thông tin chuyển khoản, theo dõi trạng thái giao dịch, yêu cầu hủy, gửi hỗ trợ và đánh giá sau khi tour hoàn tất.
- Điền `FLYHIGH_BANK_NAME`, `FLYHIGH_BANK_ACCOUNT`, `FLYHIGH_BANK_OWNER`, `FLYHIGH_BANK_QR_URL` nếu muốn hiển thị thông tin chuyển khoản/QR.

## Kiểm tra nhanh

```text
http://localhost/Vanglai/
http://localhost/Vanglai/tours
http://localhost/Vanglai/register
```

Sau khi sửa code, chạy PHP lint toàn bộ thư mục `FlyHigh` và tải lại trình duyệt bằng `Ctrl+F5` để bỏ cache CSS/JS.

## Route quản trị

Tài khoản có role `admin` hoặc `staff` có thể sử dụng:

- `/admin/payments`: xác nhận giao dịch thanh toán.
- `/admin/cancellations`: duyệt hoặc từ chối yêu cầu hủy tour.
- `/admin/refunds`: xác nhận số tiền hoàn thực tế.

Các route quản trị đều yêu cầu đăng nhập đúng role và CSRF token.
