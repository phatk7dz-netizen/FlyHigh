# Bộ test FlyHigh

Ngày chạy: 2026-12-04. Các test có ghi PASS đã được thực thi; PASS không đại diện cho các hạng mục BLOCKED hoặc NOT TESTED.

| ID | Phạm vi / thao tác | Kết quả mong đợi | Trạng thái | Bằng chứng |
|---|---|---|---|---|
| TC-01 | Chạy `php -l` cho toàn bộ PHP ngoài `vendor` | Không có lỗi cú pháp | PASS | 63 file PHP |
| TC-02 | Kết nối MySQL bằng cấu hình local | Kết nối và truy vấn metadata thành công | PASS | MySQL local trả lời truy vấn chỉ đọc |
| TC-03 | Kiểm tra cấu trúc database | Bảng dùng InnoDB và có khóa chính | PASS | 31 bảng; 31 bảng có PK; không có bảng non-InnoDB |
| TC-04 | Kiểm tra khóa ngoại, orphan và email/Google ID trùng | Không có bản ghi mồ côi hoặc khóa định danh trùng | PASS | 42 cột FK, 0 orphan; 0 email trùng, 0 Google ID trùng |
| TC-05 | GET trang chủ, đăng nhập, đăng ký và danh sách tour | HTTP 200 | PASS | Đã gọi localhost bằng HTTP |
| TC-06 | Tải CSS và JavaScript qua document root `public` | Trả đúng nội dung asset, HTTP 200 | PASS | `/assets/css/app.css`, `/assets/js/app.js` |
| TC-07 | Route không tồn tại, ID tour rỗng/âm/quá lớn | Trang 404, không lộ stack trace | PASS | HTTP 404 |
| TC-08 | POST thiếu CSRF tới login/register/OTP/logout | Bị từ chối HTTP 403 | PASS | Đã gửi request trực tiếp không có token |
| TC-09 | Đăng nhập email/mật khẩu, xoay session ID và đăng xuất | Đăng nhập đúng; session mới; logout xóa session | PASS | Integration test trên database và session tạm |
| TC-10 | Quyền Customer, Staff, Admin | Chỉ role đúng vào được dashboard tương ứng | PASS | Integration test: truy cập trái role trả 403 |
| TC-11 | OTP: hash, hết hạn 5 phút, sai 5 lần, dùng một lần, resend 60 giây, quota 5/15 phút, email cố định, concurrency | Backend áp dụng giới hạn và chỉ tạo user sau OTP đúng | PASS | 35 assertions trên database/session tạm |
| TC-12 | Google OAuth: URL, state, nonce, PKCE, callback lỗi/hủy/hết hạn, collision, liên kết và concurrency | Từ chối callback không hợp lệ; không liên kết email tự động | PASS | 47 assertions trên database/session tạm; không gọi Google thật |
| TC-13 | Email đang chờ OTP rồi đăng nhập Google | Không tạo user Google và không bỏ qua OTP | PASS | Assertion riêng trong bộ test OAuth |
| TC-14 | Tìm kiếm tour với kết quả hoạt động và tham số đặc biệt | Truy vấn prepared statement chạy ổn định; chỉ hiển thị tour active | PASS | Fixture tour trong database tạm; endpoint trả HTTP 200 |
| TC-15 | Mở trực tiếp tour active/inactive | Tour inactive không được hiển thị | PASS | Fixture tour trong database tạm; active 200, inactive 404 |
| TC-16 | SQL injection qua tham số tìm kiếm | Không làm thay đổi truy vấn hoặc gây lỗi SQL | PASS | Chuỗi `' OR 1=1 --` trả HTTP 200 sau sửa |
| TC-17 | XSS qua tham số tìm kiếm | Giá trị được escape trước khi render | PASS | HTML chứa `&lt;script&gt;`, không có script thô |
| TC-18 | Truy cập `.env`, composer, SQL và `tools/db-inspect.php` qua web | Không đọc được file hoặc dữ liệu | PASS | Các URL trả HTTP 404 trên cấu hình `public` |
| TC-19 | Gây lỗi kết nối database trong tiến trình kiểm thử riêng | HTTP 500 chung, không lộ exception/stack trace | PASS | Đã chạy kiểm tra lỗi an toàn trong lượt QA trước; log chỉ ghi loại exception |
| TC-20 | Gửi OTP tới Gmail thật | Email OTP đến hộp thư kiểm thử | BLOCKED | Không có địa chỉ nhận test được chỉ định; không gửi mail tới tài khoản thật |
| TC-21 | Hoàn tất OAuth thật qua Google consent và callback | Đăng nhập được bằng Google thật | BLOCKED | Bộ test không dùng token giả để kết luận; cần thao tác trình duyệt sau thay đổi clock skew |
| TC-22 | Quan sát giao diện trên desktop và điện thoại bằng browser automation | Bố cục, nút và form hiển thị đúng trực quan | BLOCKED | Không có browser automation trong môi trường hiện tại; CSS media query chỉ được kiểm tra tĩnh |
| TC-23 | Thử rewrite bằng Apache/Laragon | Các URL MVC chạy qua `public/index.php` | BLOCKED | Apache không lắng nghe trên máy lúc kiểm tra; đã thêm cấu hình `.htaccess` nhưng chỉ xác minh với PHP built-in server |
| TC-24 | Quên mật khẩu / đặt lại mật khẩu | Có route và luồng reset an toàn | NOT TESTED | Không tìm thấy route hoặc triển khai trong code |
| TC-25 | Đặt tour, thanh toán, hoàn tiền, hủy và đánh giá | Giao dịch hoạt động và không tạo trùng | NOT TESTED | Route module hiện chỉ dùng placeholder; chưa có nghiệp vụ thực thi |
| TC-26 | Quản lý tour/danh mục/địa điểm/nhân viên và nghiệp vụ Staff | CRUD và kiểm tra quyền hoạt động | NOT TESTED | Không tìm thấy route CRUD; dashboard chỉ là trang khung |
| TC-27 | Ảnh, lịch trình, ngày khởi hành và giá trong trang chi tiết | Hiển thị đầy đủ thông tin tour | NOT TESTED | View/model hiện chỉ lấy dữ liệu cơ bản; database local không có tour mẫu |

## Cách chạy lại các test tự động

Từ thư mục gốc repo trên Laragon:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File tools/run_registration_otp_tests.ps1
powershell -NoProfile -ExecutionPolicy Bypass -File tools/run_google_oauth_tests.ps1
```

Hai script tạo database và thư mục session tạm có tên ngẫu nhiên, sau đó dọn chúng trong `finally`. Không chạy các script này nếu tài khoản MySQL không được phép tạo/xóa database kiểm thử.
