# FlyHigh integration report

## Cập nhật 07/12/2026

Sau lần rà soát ngày 06/12, đã tích hợp luồng đăng ký OTP email và đặt lại mật khẩu bằng OTP từ `origin/feature/authentication`, giữ nguyên route khách hàng/admin/staff/SePay hiện có. Thêm migrations cho bảng OTP và cấu hình SMTP trong `.env.example`. Luồng đăng nhập tiếp tục yêu cầu email đã xác minh và giữ chuyển hướng đặt tour dang dở.

Đã sửa luồng booking/thanh toán để lưu tiền cọc và số dư theo `deposit_percent`, tạo deadline theo cấu hình, khóa booking khi khởi tạo khoản thanh toán, từ chối đơn đã đóng/quá hạn và chỉ đánh dấu `paid` khi đã thu đủ tổng tiền. Trang thanh toán không tạo payment nếu thông tin tài khoản ngân hàng thiếu/sai định dạng.

PHP lint thành công trên 101 file; `git diff --check` thành công. `google/apiclient`/`google/apiclient-services` đã được thay bằng thư viện `google/auth`, vì ứng dụng chỉ dùng OAuth/OpenID chứ không gọi Google APIs; Composer install hoàn tất, autoloader hoạt động, và `composer audit --no-dev` không còn advisory. Sau lần người dùng cấu hình Google OAuth, callback và Client ID/Secret hiện được ứng dụng nhận diện. Database hiện có `google_id` và `email_verified_at`. Log callback cho thấy thiếu runtime dependency `phpseclib` khi xác minh chữ ký RS256; đã thêm dependency `phpseclib/phpseclib` trực tiếp và xác nhận lớp xác minh đã nạp được. Không migration nào được chạy lên database trong lần cập nhật này; OTP cần áp dụng các migration tương ứng trước khi bật đăng ký/đặt lại mật khẩu.

Các nội dung bên dưới ghi nhận trạng thái tại lần rà ngày 06/12 và đã được thay thế ở những điểm được nêu trong cập nhật này.

Ngày rà soát: 06/12/2026

## Phạm vi và kiến trúc

FlyHigh hiện là ứng dụng PHP MVC tự triển khai, dùng router trong `index.php`, route khai báo tại `routes/web.php`, controller/view trong `app/`, PDO/MySQL qua `config/database.php`, và chạy trên Laragon. Các nhánh yêu cầu trước đó đã được hợp nhất vào nhánh `khachhang`: phần nhân viên và quản trị từ `feature/admin` (lịch sử nhánh này gồm `nhanvien`), Google OAuth được lấy riêng từ `feature/authencation`; không lấy luồng OTP/đặt lại mật khẩu.

Database Laragon đang dùng có dữ liệu thật cục bộ (3 người dùng customer, có bookings, payments, giao dịch QR, cancellation requests và departures). Bảng nghiệp vụ hiện có gồm `bookings`, `payments`, `payment_transactions`, `cancellation_requests`, `refunds`, `review_reports`, `support_requests`, `reviews`, `tours`, `tour_departures`, `roles` và các bảng nội dung/quản trị. Các tên cột legacy cần cho module admin/staff đã hiện diện trong DB cùng các cột chuẩn hóa; migration `2026_12_07`–`2026_12_09` đã được phản ánh trong schema đang chạy.

## Sửa chữa trong lượt tích hợp

- Sửa đăng nhập mật khẩu để chỉ xác thực tài khoản đang active và không gọi `password_verify` với mật khẩu NULL (tài khoản Google).
- Trả 404 cho route module quản trị rỗng thay vì gọi module mặc định không hợp lệ.
- Sửa truy vấn review admin để tìm chủ review qua booking, vì bảng `reviews` không có `user_id`.
- Sửa cập nhật `system_settings` theo schema hiện có, không giả định cột `updated_at`.
- Gán `author_id` khi tạo bài viết quản trị.
- Thêm migration `2026_12_10_entity_timestamps.sql` cho timestamp còn thiếu trên users/bookings/tours/tour_departures. Migration này đã được áp dụng vào DB `flyhigh` cục bộ. Bản ghi cũ được để NULL thay vì tạo ngày giả; trigger gán thời gian cho bản ghi mới/cập nhật.

## Kết quả kiểm tra

- PHP lint: 94 file PHP, không có lỗi cú pháp.
- `git diff --check`: đạt.
- HTTP smoke test Laragon: `/`, `/tours`, `/login`, `/register` trả 200; `/staff/transactions`, `/admin/bookings`, `/payments/1`, `/auth/google/start` trả 302 do chưa đăng nhập, phù hợp yêu cầu bảo vệ đăng nhập.
- Đọc database qua PDO thành công; migration timestamp mới đã bổ sung các cột còn thiếu.
- Staff model: dashboard queue chạy; danh sách transactions (3), cancellations (1), refunds (0), departures (8), reports (0), support (0) chạy; chi tiết review report không phát sinh lỗi.
- Không tạo booking/payment giả và không thay đổi dữ liệu giao dịch để thử xác nhận.

## Chưa thể xác nhận end-to-end

- DB hiện không có tài khoản role `staff` hoặc `admin` (customer=3, staff=0, admin=0), nên chưa thể đăng nhập và kiểm tra giao diện/ quyền các trang quản trị bằng người dùng có vai trò thật.
- Chưa có cấu hình Google OAuth client ID/secret; dependency `google/apiclient` chưa cài xong do Composer tải package lớn bị treo. Vì vậy Google sign-in chưa thể hoàn tất callback.
- Chưa có `SEPAY_WEBHOOK_SECRET` và chưa nhận webhook thật/sandbox từ SePay. Không thể xác nhận QR động, HMAC, đối soát giao dịch hoặc cập nhật thành công thực tế. `.env.example` liệt kê các biến; cấu hình `.env` cục bộ không được đưa vào Git.
- Chưa thực hiện luồng tạo booking → đặt cọc 25% → thanh toán 75% trong DB, vì dữ liệu đang có và việc tạo đơn mới cần kiểm tra tài khoản/slot tour thực tế. Không tuyên bố thanh toán hoạt động nếu chưa có xác thực SePay.
- OTP/đặt lại mật khẩu không được tích hợp theo phạm vi trước đó: chỉ lấy Google login từ nhánh authentication.

## Cấu hình còn cần thiết

Trong `FlyHigh/.env`, điền `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` khi cần Google login. Với SePay, điền `FLYHIGH_BANK_BIN`, `FLYHIGH_BANK_ACCOUNT`, `SEPAY_WEBHOOK_SECRET` và đặt `SEPAY_MODE` đúng môi trường sandbox/live. Webhook route là `POST /sepay/webhook`; trên cài đặt hiện tại tại Laragon, URL cục bộ là `http://localhost/FlyHigh/sepay/webhook`. SePay không thể gọi localhost trực tiếp, nên cấu hình dashboard cần URL HTTPS công khai từ domain hoặc tunnel trỏ về đúng route.

Để tiếp tục kiểm thử có vai trò: tạo hoặc cấp quyền cho một tài khoản nhân viên và admin qua giao diện quản trị/DB theo quy trình nội bộ, rồi chạy test bằng dữ liệu đặt tour thử nghiệm và SePay sandbox. Không dùng endpoint webhook công khai với secret giả.

## File đã thay đổi trong lượt này

- `app/Controllers/AuthController.php`
- `app/Controllers/ModuleController.php`
- `app/Controllers/AdminOperationsController.php`
- `database/migrations/2026_12_07_legacy_ops_compat.sql`
- `database/migrations/2026_12_08_live_schema_columns.sql`
- `database/migrations/2026_12_09_review_timestamp.sql`
- `database/migrations/2026_12_10_entity_timestamps.sql`

Không commit hoặc push thay đổi nào trong lượt này.
