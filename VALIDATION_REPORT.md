# Validation của FlyHigh

## Phạm vi

Đã rà 38 template có thẻ `form`, các bộ lọc, điểm nhận POST/DELETE và những hàm ghi dữ liệu tương ứng. Các biểu mẫu dùng JavaScript chung để kiểm tra khi nhập, rời ô và gửi. PHP vẫn kiểm tra dữ liệu trước khi ghi.

| Khu vực | Biểu mẫu đã rà |
| --- | --- |
| Khách vãng lai | Tìm tour, bộ lọc và sắp xếp, đăng nhập, đăng ký, xác minh OTP, gửi lại OTP, quên và đặt lại mật khẩu, trò chuyện với Trợ lý FlyHigh |
| Khách hàng | Cập nhật hồ sơ, liên kết Google, xác nhận đặt tour, liên hệ và đưa đón, chọn phương thức thanh toán, thanh toán thử nghiệm, hủy đơn, đánh giá, gửi hỗ trợ và quản lý lịch sử chat |
| Nhân viên | Đăng nhập, tìm và lọc đơn, xác nhận và từ chối đặt tour, đối soát giao dịch, ghi nhận chưa nhận tiền, gửi đề xuất hủy, ghi nhận hoặc báo thất bại hoàn tiền, hoàn tất chuyến đi, xử lý báo cáo và phản hồi hỗ trợ |
| Quản trị viên | Đăng nhập, lọc dữ liệu, danh mục, điểm đến, tour, lịch trình, ảnh, lịch khởi hành và giá, khách hàng, nhân viên, bài viết, cấu hình, đơn đặt, yêu cầu hủy, chính sách hoàn và trạng thái đánh giá |

Email là thông tin đăng nhập. Quy trình đặt tour hiện thu tên và thông tin liên hệ của người đại diện cùng số lượng người lớn và trẻ em. Phạm vi dữ liệu hiện tại chưa có trường tên đăng nhập riêng, thông tin cá nhân từng khách trong đoàn hoặc mã giảm giá. Không có biểu mẫu hay nghiệp vụ mới cho ba mục đó.

## Xử lý dữ liệu

- Họ tên dài 2–100 ký tự, gồm chữ cái, dấu cách hoặc gạch nối. Điện thoại có 10 chữ số, bắt đầu bằng 03, 05, 07, 08 hoặc 09. Email không có khoảng trắng và trùng email bị chặn khi đăng ký. FlyHigh chấp nhận các nhà cung cấp email hợp lệ. Luồng quên mật khẩu tra tài khoản đủ điều kiện trên máy chủ và trả thông báo giống nhau cho email đúng định dạng để bảo mật thông tin tài khoản.
- Mật khẩu mới dài 8–64 ký tự, có chữ hoa, chữ thường, chữ số và ký tự đặc biệt. Bảng điều kiện được cập nhật khi nhập. Mật khẩu mới được băm bằng Argon2id để giữ đầy đủ chuỗi UTF-8 dài và tài khoản cũ vẫn đăng nhập qua `password_verify()`. OTP giữ cấu hình sáu chữ số, thời hạn, hạn mức thử và gửi lại hiện có.
- Tên tour dài 5–255 ký tự. Các trường tham chiếu trong danh mục được kiểm tra mã và sự tồn tại. Lịch trình phải thuộc số ngày của tour. Lịch mới chỉ nhận ngày khởi hành từ hôm nay. Giá lớn hơn 0, ngày về từ ngày đi trở đi và sức chứa không thể thấp hơn số chỗ đã đặt.
- Ảnh tải lên tối đa 5 MB, định dạng JPG/JPEG, PNG hoặc WEBP. Máy chủ đối chiếu MIME, phần mở rộng và đầu ảnh, sau đó đổi sang tên ngẫu nhiên.
- Đặt tour kiểm tra lịch còn mở, giới hạn khách, sức chứa và xe. PHP khóa lịch lúc ghi đơn, tính lại giá tour và phí xe. Đơn mới dùng tiền cọc 25% và số dư bằng tổng trừ tiền cọc. Đơn cũ tiếp tục dùng số tiền đã lưu.
- Bình luận đánh giá tối đa 1.000 ký tự, điểm từ 1 đến 5 và quyền đánh giá dựa theo đơn tour hoàn tất của tài khoản. Nội dung liên hệ dài 10–2.000 ký tự.
- Trình duyệt hiển thị thông báo tiếng Việt dưới ô, đánh dấu viền đỏ, tự xóa lỗi sau khi sửa và ngăn gửi biểu mẫu chưa hợp lệ. PHP trả lỗi gắn với trường khi xác định được. Lỗi ở cấp giao dịch, chẳng hạn bản ghi vừa bị thay đổi, hiện ở thông báo của biểu mẫu.
- Biểu mẫu giữ lại dữ liệu phù hợp khi lỗi. Mật khẩu, OTP, token và tệp không được điền lại. Khi tắt JavaScript, PHP vẫn chặn dữ liệu sai. Các màn hình dựa vào JavaScript để gắn lỗi vào ô sẽ hiện thông báo chung nếu JavaScript bị tắt.

## Tệp đã sửa

Các tệp được cập nhật trong lượt siết quy tắc này:

| Thư mục | Tệp |
| --- | --- |
| `app/Helpers` | `helpers.php`, `form_validation.php` |
| `app/Controllers` | `AccountController.php`, `AdminOperationsController.php`, `AuthController.php`, `BookingController.php`, `ClientContentController.php`, `ModuleController.php`, `StaffAuthController.php` |
| `app/Models` | `Booking.php`, `BookingRules.php`, `Payment.php` |
| `app/Views` | `account.php`, `admin/_tour-images.php`, `auth/customer-form.php`, `auth/reset-password.php`, `bookings/form.php`, `bookings/show.php`, `client/policies.php`, `client/support.php`, `modules/admin.php`, `modules/admin_operations.php` |
| `public/assets` | `css/validation.css`, `js/validation.js` |
| `database` | `flyhigh_schema.sql`, `migrations/2026_12_16_validation_limits.sql` |
| `tools` | `flyhigh-qa.mjs`, `flyhigh-qa-browser.mjs`, `flyhigh-qa-scenario.mjs` |

Migration mở rộng `tours.name` từ 200 lên 255 ký tự và đồng bộ cấu hình cọc 25%. Migration đã được áp dụng vào cơ sở dữ liệu FlyHigh cục bộ.

Các tệp nền tảng của đợt triển khai validation trước:

| Thư mục | Tệp |
| --- | --- |
| `app/Helpers` | `helpers.php`, `form_validation.php` |
| `app/Controllers` | `AccountController.php`, `AdminBookingController.php`, `AdminCancellationPolicyController.php`, `AdminOperationsController.php`, `AuthController.php`, `BookingController.php`, `ClientContentController.php`, `ModuleController.php`, `StaffAuthController.php`, `StaffController.php`, `StaffOperationsController.php` |
| `app/Models` | `Booking.php`, `StaffOperations.php` |
| `app/Views` | `account.php` |
| `app/Views/admin` | `_cancellation-review.php`, `booking-detail.php`, `cancellation-policies.php`, `login.php` |
| `app/Views/auth` | `customer-form.php`, `forgot-password.php`, `forgot-password-verify.php`, `reset-password.php`, `verify-otp.php` |
| `app/Views/bookings` | `form.php`, `show.php` |
| `app/Views/client`, `app/Views/partials`, `app/Views/tours` | `support.php`, `chatbot.php`, `index.php` |
| `app/Views/layouts` | `header.php`, `footer.php` |
| `app/Views/modules` | `admin.php`, `admin_operations.php` |
| `app/Views/staff` | `booking.php`, `login.php`, `refund.php`, `review-report.php`, `support-request.php`, `transaction.php` |
| `public/assets` | `css/validation.css`, `js/app.js`, `js/validation.js` |
| `tools` | `flyhigh-qa-browser.mjs`, `flyhigh-qa-scenario.mjs` |

## Kiểm thử

Kết quả chạy `node tools/flyhigh-qa.mjs` bằng PHP 8.1 và Edge là **112 ca đạt, 0 ca lỗi, 2 ca cần môi trường thử nghiệm của nhà cung cấp**.

- Kiểm tra cú pháp PHP, JavaScript và khoảng trắng của bản thay đổi.
- Kiểm tra bằng Edge việc chặn form trống, hiển thị lỗi đúng trường, cập nhật bảng điều kiện mật khẩu và xóa lỗi khi sửa. Đã gửi bằng DevTools để bỏ qua JavaScript và kiểm tra lại bằng Edge với JavaScript bị tắt. PHP chặn cả hai lượt.
- Kiểm tra tên tour đủ 255 ký tự, mật khẩu Unicode đủ 64 ký tự có khoảng trắng được giữ nguyên, ảnh GIF và ảnh mang đuôi PHP bị từ chối.
- Gửi yêu cầu trực tiếp qua HTTP với dữ liệu trống, sai định dạng, trùng, số âm, vượt giới hạn, kiểu mảng sai, ngày không tồn tại, giá bị sửa và tệp sai. Kiểm thử dữ liệu hợp lệ và xác nhận văn bản chứa HTML hoặc từ khóa SQL được xử lý như dữ liệu văn bản.
- Kiểm tra tính riêng tư của chat, luồng đăng nhập, đặt tour, đối soát, hoàn tiền và vận hành hiện có bằng bộ kiểm thử FlyHigh. Google OAuth thật và SMTP/VietQR/SePay thật cần môi trường thử nghiệm của nhà cung cấp.
