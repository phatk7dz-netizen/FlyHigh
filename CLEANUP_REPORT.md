# Rà soát và tinh gọn FlyHigh

Phạm vi rà soát là workspace FlyHigh ở thời điểm bắt đầu công việc, gồm những thay đổi chưa commit đã có sẵn. Việc kiểm tra đối chiếu điểm vào web, bảng route, các lệnh nạp PHP, View được gọi động, form và AJAX, truy vấn SQL, tài nguyên tải từ layout và cấu hình autoload của Composer.

## Tệp đã xóa khỏi dự án

| Tệp | Lý do |
| --- | --- |
| `tatus` | Tệp ở thư mục gốc chỉ chứa cảnh báo xuống dòng của Git. |
| `app/Views/modules/placeholder.php` | View khung của phiên bản cũ. Các Controller hiện dùng hai View quản trị riêng. Kiểm tra các tên View truyền theo biến cũng không thấy đường dẫn tới tệp này. |
| `app/Views/errors/500.php` | Tệp chỉ được gọi từ `error_controller_server_error()`. Hàm này không có lời gọi, route, thiết lập trình xử lý lỗi hoặc chỉ thị Apache nào đăng ký. |

## Thư viện và tệp tạm đã đưa ra khỏi workspace

Metadata gói đã cài khớp với `composer.lock`. Các mục bên dưới nằm ngoài danh sách gói đang cài và các bảng autoload. Chúng được chuyển đến `C:\Users\Admin\AppData\Local\Temp\flyhigh-vendor-cleanup-5f83f0416e` để còn bản khôi phục. Bản staging `0fb1bd9e` nằm trong hai mục cùng tên gốc và hậu tố `-remainder` ở bản lưu.

| Mục gốc | Lý do |
| --- | --- |
| `vendor/google/apiclient`, `vendor/google/apiclient-services` | Hai thư mục gói cũ đã rỗng. OAuth hiện nạp `google/auth`. |
| `vendor/monolog` | Bản thư viện còn sót ngoài danh sách cài đặt và bảng autoload. |
| `vendor/composer/0fb1bd9e`, `c8a67528`, `fe59af0b` | Ba bản giải nén tạm của cùng một gói Google API Client Services. |
| `vendor/composer/067f5a60`, `0bf0bef4`, `0e22118f`, `142d07fc`, `1d9d5c81`, `4c3b374f`, `681db19f`, `878917ba`, `a316f3a6`, `d52ddeb4`, `ddabdcd0`, `f6679c47` | Mười hai thư mục staging rỗng của Composer. |
| `vendor/composer/tmp-0bf315561eeb0b1b8c4d6865da5ce6ff`, `tmp-0ff481f063fb85c32d4f9555a4f440cc`, `tmp-3e3c1d10c3cb2168fcf4007386506ec7`, `tmp-69f93e1c0fa4f3e5476dc724bb60a265`, `tmp-7c187659e52d250aa0707bea63d7ecfe`, `tmp-a0627427b8d2d30ea6c8ee692fe29acd`, `tmp-bede3daf4d79248740ca92ab1720b82a`, `tmp-d9bb988820123663112ff58b5899f1f5` | Tám tệp tải tạm của Composer. |

## Tệp đã chỉnh sửa

| Tệp | Thay đổi |
| --- | --- |
| `routes/web.php` | Bỏ chú thích đã lỗi thời và năm khai báo route vốn chỉ đi tới trang 404. |
| `app/Controllers/ErrorController.php` | Bỏ `error_controller_server_error()`, trình bày hàm 404 thành nhiều dòng. |
| `app/Models/User.php` | Bỏ hàm bọc `user_create()` không có caller. Luồng đăng ký đang ghi hash qua `user_create_from_password_hash()`. |
| `app/Models/PasswordResetOtp.php` | Bỏ `password_reset_otp_find_by_user_id()`. Nghiệp vụ gọi hàm đọc có khóa trong transaction. |
| `app/Models/StaffOperations.php` | Bỏ `staff_operations_status_allowed()` không có caller. |
| `app/Services/OtpMailer.php` | Bỏ ba mẫu thư cũ không có caller, gồm `otp_mailer_send_booking_confirmed()`, `otp_mailer_send_cancellation_requested()` và `otp_mailer_send_booking_cancelled()`. |
| `app/Views/tours/index.php` | Dùng `foreach` và `if/elseif` để lọc dữ liệu và dựng nhãn, giữ giá trị `0`, thứ tự và nội dung hiển thị. |
| `app/Views/client/policies.php` | Duyệt danh sách chính sách một lần và viết rõ các nhánh dựng khoảng ngày. |
| `app/Views/admin/cancellation-policies.php` | Kiểm tra chính sách đã kích hoạt bằng vòng lặp và dừng khi thấy chính sách phù hợp. |
| `app/Views/admin/booking-detail.php`, `app/Views/client/support.php`, `app/Views/payments/mock.php` | Dùng mảng tra nhãn để hiển thị giới tính hoặc trạng thái. |
| `app/Views/bookings/show.php`, `app/Views/staff/overdue.php` | Dùng `if/elseif` để chọn nhãn ở trang tiền cọc và đơn quá hạn. |
| `app/Views/modules/admin.php`, `app/Views/modules/admin_operations.php` | Dùng lại mảng trạng thái giữa bộ lọc và biểu mẫu, gom phần chọn nhãn và giá trị nút thay đổi trạng thái. |

## Tệp và kỹ thuật cần giữ

- `tools/db-inspect.php`, các báo cáo đã có và bộ QA có vai trò kiểm tra hoặc ghi lại hiện trạng dự án. Bộ QA dùng để kiểm thử lại các luồng sau khi dọn.
- `database/` giữ schema, migration, dữ liệu mẫu và các script cũ để còn đối chiếu khi bảo trì database được tạo từ bản trước. Một số script chỉ chạy thủ công và có thể không xuất hiện trong mã. Đợt này chỉ thực thi SQL trên cơ sở dữ liệu QA riêng.
- `config/cacert.pem` được giữ vì cấu hình TLS triển khai có thể trỏ tới tệp này bên ngoài mã nguồn.
- CSS, JavaScript, font, ảnh mặc định và thư viện QR có đường dẫn từ layout hoặc tính năng đang dùng. Ảnh tải lên còn được tham chiếu từ dữ liệu.
- Composer, OTP, Google OAuth, QR mock và SePay được giữ. Các giao dịch PDO, khóa chỗ, kiểm tra quyền và xác thực dữ liệu vẫn là thành phần của nghiệp vụ.
- Mã tự viết vẫn tổ chức theo hàm và MVC. Đợt này thay các biểu thức `match` trong View bằng mảng tra cứu hoặc nhánh `if`. Kiểu dữ liệu PHP 8.1, callback trong xử lý dùng chung và các tính năng tích hợp vẫn có trong dự án.

## Cấu trúc sau khi tinh gọn

```text
FlyHigh/
├── app/
│   ├── Controllers/
│   ├── Helpers/
│   ├── Middleware/
│   ├── Models/
│   ├── Services/
│   └── Views/
├── config/
├── database/
│   └── migrations/
├── public/
│   ├── assets/
│   └── index.php
├── routes/
│   └── web.php
├── tools/
├── uploads/
├── vendor/
├── composer.json
├── composer.lock
├── index.php
└── router.php
```

## Kết quả kiểm tra

- PHP 8.1.10 kiểm tra cú pháp thành công trên 104 tệp PHP của dự án và 743 tệp PHP của các gói Composer còn dùng.
- 127 route đang xử lý chức năng giữ nguyên phương thức, đường dẫn, handler, tham số và thứ tự. Cả 127 handler đều gọi được. Năm URL cũ gồm `/departures`, `/passengers`, `/vehicles`, `/vehicle-consultations` và `/cancellation-policies` vẫn trả cùng trang 404 qua xử lý mặc định.
- Đối chiếu HTML và nhãn bộ lọc tour trước và sau với ba trường hợp điểm đến hợp lệ, mã không tìm thấy và không chọn điểm đến.
- Composer nạp thành công các lớp cần cho Dotenv, Google Auth, PHPMailer, phpseclib và Guzzle sau khi dọn các thư mục tạm.
- Bộ QA có **98 ca đạt, 0 ca thất bại, 2 ca bị chặn do thiếu dịch vụ ngoài** ở cả hai lần chạy. Đã đối chiếu theo tên và trạng thái của đủ 100 ca. Log kiểm thử PHP không có cảnh báo, lỗi cú pháp hay lỗi nghiêm trọng. [Kết quả trước](/C:/Users/Admin/AppData/Local/Temp/flyhigh-qa-JmAsfi/results.json) · [Kết quả sau](/C:/Users/Admin/AppData/Local/Temp/flyhigh-qa-l9vVmg/results.json)

| Vai trò | Luồng cục bộ đã kiểm thử |
| --- | --- |
| Khách vãng lai | Trang chủ, tìm tour, lịch khởi hành, chi tiết, đăng ký, bắt đầu đăng nhập Google. |
| Khách hàng | OTP, đặt lại mật khẩu, đặt tour kèm trẻ em và xe, chống tạo đơn lặp, QR cọc 25% và phần còn lại, hủy, hỗ trợ và đánh giá. |
| Staff | Đăng nhập và phân quyền, đối soát cọc, xác nhận đơn, xử lý đơn quá hạn, trả lời yêu cầu tư vấn xe, gửi đề xuất hủy, ghi nhận hoàn tiền. |
| Admin | Quản lý danh mục, điểm đến, tour, ảnh, lịch, khách hàng, nhân viên, bài viết và cài đặt. Duyệt hủy và hoàn tiền. |
| Trình duyệt | Giao diện tại 390, 768 và 1440 px, menu trên điện thoại, đặt chỗ sau khi có mạng trở lại, lưu bài viết và chính sách hủy. |

## Phạm vi chưa thể kiểm thử

- Callback hoàn chỉnh cần tài khoản và cấu hình Google OAuth được cấp quyền. Bài kiểm thử đã xác nhận luồng chuyển hướng đến Google.
- Gửi email qua SMTP thật, tải QR từ VietQR và nhận sự kiện SePay từ bên ngoài cần môi trường dịch vụ tương ứng. Kiểm thử cục bộ dùng hộp thư QA, QR mô phỏng và sự kiện giao dịch giả lập.
