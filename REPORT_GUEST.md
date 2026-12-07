# FlyHigh — Báo cáo chức năng khách vãng lai

## Trạng thái 13 chức năng

| STT | Chức năng | Kết quả |
| --- | --- | --- |
| 1 | Xem trang chủ | Banner và bố cục hiện tại, tour đang mở bán, điểm đến, đánh giá công khai và liên hệ từ cấu hình. Hiện chưa có đánh giá hoặc thông tin liên hệ. |
| 2 | Xem danh sách tour | Dữ liệu MySQL, ảnh đại diện, điểm đến, số ngày, lịch gần nhất, giá từ và tình trạng chỗ. Tour ẩn bị loại. Có phân trang sau 12 kết quả. |
| 3 | Tìm kiếm tour | GET theo tên tour hoặc điểm đến. Dọn khoảng trắng, dùng PDO và giữ từ khóa trong biểu mẫu. |
| 4 | Lọc và sắp xếp tour | Kết hợp điểm đến, giá, số ngày, ngày khởi hành và số khách. Kiểm tra khoảng giá, số ngày và giới hạn kiểu sắp xếp. |
| 5 | Xem chi tiết tour | Tra theo ID, trả 404 khi tour không có hoặc bị ẩn. Có ảnh, mô tả, lịch trình, dịch vụ, lịch và đánh giá. Nút đặt tour dẫn đến đăng nhập rồi quay lại đúng tour. Tạo đơn nằm ngoài phạm vi khách vãng lai. |
| 6 | Xem lịch khởi hành và giá | Chỉ đọc lịch mở bán còn trong hạn, áp dụng thời gian đặt trước từ cấu hình. Số chỗ bằng sức chứa trừ chỗ đã đặt. Hiển thị hết chỗ và tính giá dự kiến theo từng lịch. |
| 7 | Xem đánh giá | Chỉ dùng đánh giá công khai hợp lệ, có tổng số, điểm trung bình, sao, tên và nhận xét. Ngày đánh giá xuất hiện khi cột ngày đã được bổ sung và có dữ liệu. |
| 8 | Xem chính sách | Đọc thời hạn thanh toán, tỷ lệ hoàn tiền, điều kiện hủy từ database. FAQ dùng phần tử details. Bảng hoàn tiền hiện trống. |
| 9 | Xem danh sách bài viết | Chỉ lấy bài xuất bản, có tóm tắt và trạng thái trống. Sắp xếp theo ngày xuất bản khi cột đó có sẵn, theo ID giảm dần trước migration. |
| 10 | Đọc bài viết | Tra theo ID, 404 với bài chưa công khai hoặc không tồn tại. Hiển thị nội dung dưới dạng văn bản đã escape và bảo toàn xuống dòng. Ngày đăng cần migration và dữ liệu xuất bản. |
| 11 | Đăng ký | POST với CSRF, kiểm tra dữ liệu, mật khẩu băm, role customer cố định và email UNIQUE. Tài khoản mới có trạng thái pending. |
| 12 | Xác thực OTP | Đã triển khai mã 6 số, hết hạn sau 5 phút, băm HMAC, sử dụng một lần, tối đa 5 lần nhập sai và chờ 60 giây giữa hai lần gửi. Đã kiểm tra vòng đời ở tầng model. Gửi email thật chưa kiểm thử vì Laragon thiếu cấu hình SMTP và khóa OTP. |
| 13 | Đăng nhập | POST với CSRF, password_verify, kiểm tra trạng thái, email đã xác thực và vai trò customer. Đổi session ID, giới hạn lượt thử và chỉ nhận đường dẫn quay về nội bộ. Vai trò nhân viên và admin nằm ngoài luồng đăng nhập khách vì checkout hiện chưa có trang đích cho hai vai trò đó. |

## Mã nguồn và dữ liệu

- Model: `FlyHigh/app/Models/Tour.php`, `User.php`, `Article.php` và `GuestContent.php`. Tái sử dụng `Database.php` và cấu hình MySQL có sẵn.
- Controller: `HomeController.php`, `TourController.php`, `ContentController.php` và `AuthController.php`.
- View: `home.php`, `articles.php`, `article-cards.php`, `reviews.php`, `policies.php`, `tours/index.php`, `tours/cards.php`, `tours/show.php`, `auth/account.php`, `auth/verify.php` và layout chung. CSS và JavaScript nằm trong `assets`.
- Route GET: `/`, `/tours`, `/tours/{id}`, `/articles`, `/articles/{id}`, `/policies`, `/login`, `/register`, `/verify-email`.
- Route POST: `/login`, `/register`, `/verify-email`. GET không sửa đơn, thanh toán hoặc tài khoản.
- Bảng: `tours`, `destinations`, `tour_images`, `tour_itineraries`, `tour_departures`, `reviews`, `bookings`, `users`, `roles`, `email_otps`, `posts`, `system_settings`, `cancellation_policies` và `cancellation_conditions`.
- Quan hệ được dùng: vị trí của tour qua `tours.destination_id`; ảnh, lịch trình và lịch khởi hành qua `tour_id`; đánh giá qua `reviews.booking_id → bookings.departure_id → tour_departures.tour_id` và tài khoản qua `bookings.user_id`; vai trò qua `users.role_id`; OTP qua `email_otps.user_id`.
- `FlyHigh/migrations/002_guest_defaults.sql` đã chạy trên Laragon. File thêm vai trò customer nếu thiếu và cấu hình mặc định 3 ngày, giữ nguyên các giá trị đã có.
- `FlyHigh/migrations/001_guest_dates.sql` chưa chạy. File bổ sung `posts.published_at` và `reviews.created_at`. Khi áp dụng, phần quản lý bài viết cần ghi ngày xuất bản lúc công khai bài. Ngày lịch sử chưa có nguồn để điền chính xác.

## Kiểm thử thực tế

- PHP 8.1 và Node kiểm tra cú pháp. Apache trả 200 cho các trang công khai và biểu mẫu, 404 cho ID không tồn tại và 403 khi truy cập trực tiếp cấu hình.
- HTTP: tìm theo tên và điểm đến có dấu, không có kết quả, lọc điểm đến, giá, số ngày, tìm kết hợp lọc, từ chối khoảng giá đảo và truy cập ba chế độ sắp xếp.
- MySQL với dữ liệu tổng hợp trong transaction: tìm kiếm loại tour ẩn, tour ẩn không truy cập được, loại lịch đóng và lịch quá gần, đọc đúng giá và số chỗ, loại đánh giá ẩn và tính điểm trung bình, chỉ đọc bài đã xuất bản. Dữ liệu thử đã rollback.
- HTTP với tài khoản tạm: CSRF, đăng ký thiếu hoặc sai dữ liệu, đăng ký hợp lệ, email trùng, trạng thái pending, từ chối mật khẩu sai và tài khoản khóa, đăng nhập thành công và quay lại tour. Đã xóa tài khoản thử và các OTP liên quan.
- OTP tại model: đã kiểm tra chờ gửi lại, mã sai năm lần, hết hạn, kích hoạt thành công và từ chối dùng lại. Website hiển thị lỗi gửi khi chưa có SMTP. Luồng nhận email từ SMTP vẫn chưa kiểm thử.
- Lỗi đã sửa: biểu mẫu tài khoản bị vô hiệu hóa, tìm kiếm chỉ dựa vào chuỗi PHP, tour không có lịch bị bỏ khỏi danh sách, đánh giá và chính sách chưa lấy dữ liệu, URL cấu hình truy cập được qua Apache.
- Playwright MCP chưa được cung cấp trong phiên. Lần thử npm lấy gói `@playwright/mcp` ở môi trường này trả `ECONNREFUSED 127.0.0.1:9`. Giữ giao diện hiện có. Chưa đối chiếu Lovable, Browser Console hoặc kiểm tra bằng trình duyệt ở các chiều rộng yêu cầu.

## Chạy trên Laragon

1. Bật Apache và MySQL. Dùng database `flyhigh` và cấu hình trong `FlyHigh/config/database.php`.
2. Nếu dùng bản database khác, chạy file `002_guest_defaults.sql` một lần để có vai trò khách hàng và cấu hình đặt trước. Áp dụng riêng `001_guest_dates.sql` nếu cần hiển thị ngày đăng và ngày nhận xét.
3. Mở `http://localhost/Vanglai/`. PHP cần các extension `pdo_mysql`, `mbstring` và `curl` cho gửi OTP.
4. Cấu hình biến môi trường cho tiến trình Apache/PHP và khởi động lại Apache. Dùng `FLYHIGH_SMTP_URL` với `smtp://<máy-chủ>:587` cho STARTTLS hoặc `smtps://<máy-chủ>:465` cho TLS. Điền `FLYHIGH_SMTP_FROM`, `FLYHIGH_SMTP_USER` và `FLYHIGH_SMTP_PASSWORD` theo tài khoản gửi. Đặt `FLYHIGH_OTP_KEY` riêng, tối thiểu 32 ký tự ngẫu nhiên. Có thể sinh khóa bằng `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`. Giữ khóa và mật khẩu ngoài mã nguồn, thư mục public và log.
5. Thử đăng ký bằng hộp thư kiểm thử do bạn kiểm soát. Nếu tài khoản đã tạo trong lúc SMTP chưa có cấu hình, đăng nhập bằng đúng thông tin sẽ mở lại màn hình xác thực để yêu cầu mã mới.
