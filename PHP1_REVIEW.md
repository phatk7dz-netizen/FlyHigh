# Rà soát FlyHigh theo phạm vi PHP 1

Đối chiếu với bản gốc `db17157`. Mã ứng dụng vẫn chia theo Model, View và Controller. Toàn bộ 132 khai báo route giữ nguyên phương thức HTTP, đường dẫn và thứ tự. Các mục chưa có màn hình ở bản gốc vẫn trả 404, gồm `/departures`, `/passengers`, `/vehicles`, `/vehicle-consultations` và `/cancellation-policies`. Quản lý lịch khởi hành, hành khách và xe vẫn hoạt động trong các màn hình tour, đơn hàng và hỗ trợ tương ứng.

CSS, JavaScript giao diện, ảnh, cơ sở dữ liệu, các migration, Composer và cấu hình riêng của máy được giữ nguyên. Những thay đổi trong View chỉ đổi lời gọi sang hàm PHP. Bộ kiểm thử đọc cấu trúc database hiện có để tạo database QA riêng, dùng dữ liệu giả và bắt email vào hộp thư QA cục bộ.

## Chức năng được giữ lại

| Nhóm | Chức năng |
| --- | --- |
| Khách vãng lai | Trang chủ, danh sách và bộ lọc tour, thông tin tour và lịch khởi hành, điểm đến, bài viết, đánh giá công khai, chính sách, đăng ký OTP, đăng nhập, quên mật khẩu và bắt đầu đăng nhập Google. |
| Khách hàng | Hồ sơ, liên kết Google, chọn lịch, nhập người đại diện và số người lớn/trẻ em, chọn xe, tính tiền, giữ chỗ, thanh toán, lịch sử và chi tiết đơn, yêu cầu hủy, xem kết quả hoàn, hỗ trợ và đánh giá sau khi đi tour. |
| Nhân viên | Đăng nhập riêng, dashboard, lọc và xử lý đơn, đối soát giao dịch, ghi nhận đặt cọc và tiền mặt, xử lý đơn quá hạn, gửi đề xuất hủy, ghi nhận hoàn tiền, hoàn tất chuyến đi, xử lý phản ánh đánh giá và yêu cầu hỗ trợ. |
| Quản trị viên | Đăng nhập riêng, thống kê, quản lý khách hàng và nhân viên, danh mục, điểm đến, tour, lịch trình, ảnh, lịch và giá, đơn hàng, chính sách hủy, duyệt hủy và hoàn, bài viết, đánh giá và cấu hình. |
| Thanh toán và thông báo | QR thử nghiệm có đặt cọc, phần còn lại và toàn bộ. VietQR/SePay giữ luồng xác minh và đối soát. SMTP giữ email OTP, đăng ký thành công, tiếp nhận và xác nhận đơn, tiếp nhận và xác nhận hủy. |

## Mã đã đơn giản hóa

- Các Controller, Model, kiểm tra quyền và dịch vụ tự viết chuyển từ lớp và phương thức sang hàm thông thường. Model nhận kết nối PDO rõ ràng từ Controller. Các tham số đặt cọc và thời hạn đặt tour được trả về dưới dạng mảng.
- Router lấy tên hàm trong bảng route. Các màn hình quản trị danh mục dùng chung hàm xem, lưu, xóa và một mảng khai báo trường hợp lệ. Tách rõ đọc dữ liệu, kiểm tra biểu mẫu và ghi database.
- Dùng mảng tra cứu, `if/elseif`, `switch` và `foreach` trong các nhánh phân quyền, trạng thái thanh toán và sắp xếp. Dùng lại hàm kiểm tra CSRF và truy vấn tìm đơn gần nhất có thể thanh toán.
- Tách nội dung xử lý QR giả lập, tạo URL VietQR và xác thực webhook để có thể đọc từng luồng từ Controller vào Model.
- Giữ `try/catch/finally`, prepared statement, transaction, khóa dòng và khóa MySQL ở các chỗ có thể xảy ra cập nhật cùng lúc. Kiểm tra chữ ký HMAC, thời hạn, số tiền, trạng thái giao dịch, quyền sở hữu và vai trò vẫn thực hiện ở server. Mật khẩu dùng `password_hash()` và `password_verify()`.
- PHP vẫn dùng đối tượng PDO, PHPMailer, thư viện Google, thư viện HTTP và bộ xử lý ngày tích hợp. Các lớp thư viện vẫn thực hiện kết nối SMTP, trao đổi mã OAuth và kiểm tra chữ ký token. Một số hàm dùng callback để chia sẻ logic dựng danh sách hoặc đảm bảo nhả khóa khi có lỗi.

## Danh sách tệp

Các tên bên dưới tính từ thư mục FlyHigh.

| Thư mục | Tệp sửa |
| --- | --- |
| Gốc, cấu hình và route | `index.php`, `config/database.php`, `routes/web.php` |
| `app/Controllers` | `AccountController.php`, `AdminBookingController.php`, `AdminCancellationPolicyController.php`, `AdminController.php`, `AdminOperationsController.php`, `AuthController.php`, `BookingController.php`, `CategoryController.php`, `ClientContentController.php`, `ClientController.php`, `ErrorController.php`, `GoogleAuthController.php`, `HomeController.php`, `ModuleController.php`, `PaymentController.php`, `StaffAuthController.php`, `StaffController.php`, `StaffOperationsController.php`, `TourController.php` |
| `app/Models` | `Account.php`, `Booking.php`, `BookingRules.php`, `CancellationPolicy.php`, `ClientContent.php`, `PasswordResetOtp.php`, `Payment.php`, `RegistrationOtp.php`, `StaffOperations.php`, `Tour.php`, `User.php` |
| `app/Middleware` | `AuthMiddleware.php`, `RoleMiddleware.php`, `StaffMiddleware.php` |
| `app/Helpers` và `app/Services` | `Helpers/helpers.php`, `Services/GoogleOAuthService.php`, `Services/OtpMailer.php` |
| `app/Views` | `admin/_cancellation-review.php`, `admin/cancellation-policies.php`, `client/policies.php`, `layouts/footer.php` |
| `tools` | `db-inspect.php`, `flyhigh-qa-browser.mjs`, `flyhigh-qa-mail.php`, `flyhigh-qa-scenario.mjs` |

Các tệp lớp trung gian đã bỏ sau khi chuyển route hoặc xác nhận chúng không thực hiện nghiệp vụ riêng:

- `app/Controllers/`: `AdminDepartureController.php`, `AdminTourController.php`, `CancellationPolicyController.php`, `CustomerController.php`, `DepartureController.php`, `DestinationController.php`, `ItineraryController.php`, `PassengerController.php`, `TourImageController.php`, `VehicleConsultationController.php`, `VehicleController.php`.
- `app/Models/`: `BaseModel.php`, `Category.php`, `Departure.php`, `Destination.php`, `Passenger.php`, `Vehicle.php`, `VehicleConsultation.php`.

## Kiểm thử

- PHP CLI 8.1.10 kiểm tra cú pháp 106 tệp. Nhật ký PHP của bộ kiểm thử không có warning, fatal error hay parse error.
- Chạy cùng bộ kiểm thử trên bản gốc và bản đã chỉnh. So sánh đủ 100 ca theo tên và trạng thái cho kết quả giống nhau **98 đạt, 0 thất bại, 2 cần dịch vụ ngoài**. [Bản gốc](/C:/Users/Admin/AppData/Local/Temp/flyhigh-qa-8qng9F/results.json), [bản đã chỉnh](/C:/Users/Admin/AppData/Local/Temp/flyhigh-qa-EWhhXV/results.json).
- Các ca đã chạy gồm đăng ký, xác thực OTP sai và hết hạn, đặt lại mật khẩu, bắt đầu OAuth, phân quyền, quyền sở hữu đơn, đặt tour và tính giá cho người lớn, trẻ em và xe, gửi lại biểu mẫu, hai phiên cùng đặt chỗ cuối, QR thử nghiệm, cọc, số dư, đối soát webhook cục bộ, tiền mặt, hủy, hoàn và đánh giá. Đã kiểm tra email đăng ký, đặt tour và hủy trong hộp thư QA. Kiểm thử trình duyệt bao gồm thao tác đặt tour và màn hình ở các chiều rộng 390, 768 và 1440 px.
- Chưa thử callback đầy đủ bằng tài khoản Google được cấp quyền. Chưa thử giao thư SMTP tới Gmail, tải ảnh QR từ VietQR hoặc nhận giao dịch từ SePay qua môi trường bên ngoài. Các ca cục bộ dùng thư bắt tại máy, QR thử nghiệm và sự kiện thanh toán ký bằng khóa QA.
- Sửa dữ liệu của bộ kiểm thử để gửi `child_count` như biểu mẫu hiện tại, kiểm tra người đại diện, đọc đúng nút gửi, dùng lịch riêng cho ca trình duyệt và đối chiếu tiêu đề của email đang dùng.

## Chạy trên Laragon

1. Bật Apache và MySQL trong Laragon. Dùng PHP 8.1 trở lên với `pdo_mysql`, `fileinfo` và `openssl`. Trong thư mục FlyHigh, chạy `composer install` nếu thiếu `vendor`.
2. Với cài đặt mới, tạo `.env` từ `.env.example`. Với cài đặt trên máy hiện tại, dùng `.env` và database có sẵn. Danh sách migration dành cho database khác nằm trong [README](README.md).
3. Mở `http://localhost/FlyHigh/`. Các trang đăng nhập riêng nằm ở `/staff/login` và `/admin/login` dưới cùng đường dẫn gốc. Có thể dùng PHP CLI từ thư mục dự án với `php -S 127.0.0.1:8000 -t public router.php`.
4. Để trình diễn QR thử nghiệm, dùng `APP_ENV=development` và `PAYMENT_MODE=mock`. Tạo đơn bằng tài khoản khách hàng, gửi kết quả giả lập rồi mở mục Giao dịch ở Staff để duyệt. Sau khi đủ tiền cọc, trang chi tiết cho phép thanh toán phần còn lại.
5. Chạy `node tools/flyhigh-qa.mjs` để kiểm thử cục bộ trên cấu trúc database FlyHigh hiện có. Bộ kiểm thử dùng Node, PHP CLI, MySQL CLI và Edge. Nếu cài ở đường dẫn khác, đặt `FLYHIGH_QA_PHP`, `FLYHIGH_QA_MYSQL` hoặc `FLYHIGH_QA_EDGE`. Công cụ tạo database QA và dọn database QA khi chạy xong.

## Trình bày luồng chính khi bảo vệ

1. **Router.** `index.php` đọc URL và GET/POST rồi đối chiếu `routes/web.php`. Controller gọi hàm Model và truyền mảng kết quả cho View.
2. **Đăng nhập và OTP.** Đăng ký lưu yêu cầu chờ xác minh, gửi OTP, sau đó mới tạo tài khoản khi mã đúng và còn hạn. Tài khoản, mã OTP và quyền được kiểm tra ở server. Khách, Staff và Admin dùng các phiên riêng.
3. **Đặt tour.** Controller kiểm tra thông tin người đại diện và số khách. Model khóa dòng lịch khởi hành, tính giá từ database và lưu đơn trong cùng transaction để tránh bán vượt chỗ. Khách xem lại đơn theo tài khoản đang đăng nhập.
4. **Thanh toán.** Mã QR chứa tham chiếu giao dịch và số tiền được tính từ đơn. Gửi chứng từ giả lập đưa giao dịch vào hàng chờ. Staff xác nhận giao dịch rồi hệ thống cập nhật tiền đã nhận, số còn lại và trạng thái đơn. Webhook SePay được kiểm tra chữ ký và chỉ ghi nhận dữ liệu chờ đối soát.
5. **Hủy và hoàn.** Khách gửi yêu cầu, Staff chuyển đề xuất, Admin duyệt theo chính sách hoặc quyết định trong phạm vi được phép. Sau khi duyệt, hệ thống trả chỗ và tạo khoản hoàn nếu cần. Staff ghi nhận khoản hoàn có chứng từ.
