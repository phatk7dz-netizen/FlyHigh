# Báo cáo kiểm thử FlyHigh

Ngày 08/12/2026. Đối chiếu với 66 mục trong [FUNCTION_CHECKLIST.md](FUNCTION_CHECKLIST.md), tài liệu chức năng hiện có trong workspace. Bộ kiểm thử dựng bản sao ứng dụng, sao chép cấu trúc MySQL và tạo dữ liệu mới trong schema riêng. Tài khoản, OTP và giao dịch thanh toán đều là dữ liệu kiểm thử. Schema thử được xóa khi kết thúc.

## Kết quả

| Chỉ số | Kết quả |
| --- | ---: |
| Mục chức năng đã kiểm tra runtime theo checklist | 63/66 |
| Ca đã thực thi | 86 |
| PASS | 86 |
| FAIL | 0 |
| BLOCKED | 2 |
| Kiểm tra cú pháp | 120 PHP, 5 JavaScript |

Trong 63 mục, phần báo cáo đánh giá (#48) đã kiểm tra Staff mở và xử lý một báo cáo mẫu từ database. Luồng tạo báo cáo qua giao diện chưa có bằng chứng. Ba mục còn lại là chọn phương thức thanh toán (#21), thanh toán văn phòng (#23) và gửi thông tin thanh toán (#24). Đã kiểm tra phần QR và đối soát hiện có. Các số đếm chức năng và ca kiểm thử dùng hai đơn vị khác nhau vì một chức năng có thể được kiểm tra qua nhiều vai trò hoặc nhiều trường hợp dữ liệu.

| Vai trò | Bằng chứng thực thi |
| --- | --- |
| Guest | Trang chủ, menu, điểm đến, bài viết, chính sách, tìm/lọc tour, lịch, giá và chỗ trống. Khách chọn lịch được đưa đến đăng nhập và quay lại đúng form. Đăng ký và đặt lại mật khẩu qua OTP bắt tại hộp thư local. Đã thử OTP sai và hết hạn, đăng ký sai, mật khẩu sai và URL 404. Đã kiểm tra bước chuyển sang Google OAuth. |
| Customer | Đăng nhập/đăng xuất, sửa hồ sơ, xác thực điện thoại, đặt người lớn/trẻ em và xe, chặn khi vượt chỗ. Thử gửi lại form, tải lại mã QR, xem đơn, hành khách, giao dịch và lịch sử. Gửi hỗ trợ, hủy và đánh giá sau chuyến hoàn thành. |
| Staff | Dashboard, tìm/lọc và xem chi tiết đơn, danh sách quá hạn, xác minh giao dịch và ghi nhận không thấy tiền, chặn xác nhận trước đủ cọc. Xử lý hỗ trợ, duyệt hủy, ghi nhận lần hoàn thất bại rồi thành công, hoàn tất chuyến, xử lý báo cáo mẫu và xem lịch sử. |
| Admin | Dashboard, CRUD danh mục, điểm đến, tour, lịch trình, ảnh, giá và lịch khởi hành theo các thao tác đã thực thi. Tìm/lọc và phân trang. Tạo, khóa/mở khóa Staff, sửa và ngừng hoạt động Customer, thay đổi cấu hình và chính sách, xuất bản và ẩn bài, ẩn đánh giá, duyệt hoàn tiền. |

## Liên kết nghiệp vụ

| Kịch bản | Kết quả |
| --- | --- |
| Đặt tour và thanh toán | Admin tạo tour và lịch. Guest tìm thấy tour. Customer đặt 1 người lớn, 1 trẻ em và 1 xe. Tổng 2.000.000 ₫, cọc 500.000 ₫, số dư 1.500.000 ₫. Webhook thiếu tiền mô phỏng vào hàng chờ một lần. Staff đối soát đủ cọc, xác nhận đơn và ghi nhận khoản còn lại. Customer, Admin và database có trạng thái đồng nhất. |
| Hủy và hoàn tiền | Đã đối soát cọc mẫu 300.000 ₫. Staff duyệt yêu cầu hủy theo tỷ lệ 60%. Hệ thống giải phóng chỗ và ghi đề xuất 180.000 ₫. Staff thấy form ghi nhận sau khi Admin duyệt. Lịch sử có một lần hoàn thất bại và một lần thành công. Customer thấy kết quả trên chi tiết đơn. |
| Đặt tour kèm yêu cầu xe | Yêu cầu xe lưu kèm đơn, tính phí vào tổng và hiển thị điểm đón/trả. Customer gửi yêu cầu qua mục hỗ trợ, Staff phản hồi và Customer thấy kết quả. Bước Admin phân xe riêng chưa có trong luồng hiện tại. |
| Phân quyền | Guest được chuyển đến trang đăng nhập. Customer và Staff nhận 403 khi mở khu vực sai vai trò. Customer thứ hai nhận 404 khi mở đơn, trang thanh toán và API trạng thái của tài khoản khác. |
| Tranh chỗ cuối | Hai PHP worker cùng đợi khóa của dòng lịch khởi hành trong MySQL. Sau khi nhả khóa, một yêu cầu giữ được chỗ, một yêu cầu nhận 409, database ghi đúng một chỗ. |

## Lỗi đã phát hiện và sửa

| Mức | Lỗi và nguyên nhân | Cách sửa |
| --- | --- | --- |
| Critical | Khi chạy từ thư mục gốc trên Apache, cấu hình cũ bỏ qua rewrite với tệp thật, tạo nguy cơ lộ cấu hình và cấu trúc nội bộ. Phát hiện qua đọc cấu hình. | Từ chối phục vụ tệp ẩn và thư mục ứng dụng, database, công cụ nội bộ. |
| High | Tải lại QR có thể báo 500. Trường của giao dịch ghi đè lên trường của khoản thanh toán. Trạng thái sau đủ cọc cũng không khớp luồng số dư. | Giữ riêng số tiền khoản thanh toán và mã chuyển khoản. Tính số còn thiếu theo tiền đã xác minh. Chỉ chuyển sang phần số dư sau khi đủ cọc. Thêm đường dẫn mở mã số dư và hiện còn phải trả bằng 0 sau khi đã thanh toán đủ. |
| High | Luồng từ chối có thể đóng đơn đã nhận tiền. Xử lý quá hạn có thể đóng đơn có cọc thiếu đã xác minh. | Kiểm tra tiền đã nhận trước khi từ chối hoặc đóng đơn do không thấy tiền. Đơn đã nhận tiền dùng luồng yêu cầu hủy và hoàn. |
| High | Staff không thấy nút ghi nhận hoàn tiền sau khi Admin duyệt. Điều kiện ở template lệch với điều kiện máy chủ. | Hiển thị form khi đề xuất đã được duyệt và chưa được hoàn. |
| High | Form chính sách ghi vào cột thiếu. Một phần dữ liệu hoàn tiền chỉ được lưu vào cột cũ, khiến số đề xuất hiển thị sai. | Thêm cột mô tả, lưu số đã nhận, phần trăm, đề xuất và ID chính sách. Giữ người duyệt khi Staff ghi chứng từ. Hiển thị riêng khoản đã thực hoàn. |
| High | JSON quản lý Customer trả cả trường tài khoản nội bộ. Tra cứu chi tiết và sửa cần giới hạn theo vai trò. | Trả các trường cần cho form và giới hạn bản ghi chi tiết/sửa trong module Customer. |
| Medium | Tìm tour có thể báo lỗi tên cột trùng. Số trang quá lớn trả danh sách trống. | Chỉ rõ alias truy vấn và tính OFFSET sau khi giới hạn số trang. |
| Medium | Một số lịch xuất hiện dù thời hạn đặt hoặc thanh toán đã qua. | Dùng cùng cấu hình thời hạn trên danh sách, form và khi giữ chỗ. |
| Medium | Ảnh tải từ Admin bị bỏ qua trên chi tiết tour. | Ánh xạ URL ảnh tải lên theo thư mục public. |
| Medium | Danh sách Admin không phản ánh thao tác vừa lưu hoặc đổi trạng thái. | Nạp lại dữ liệu cùng thông báo. Thêm xác nhận xóa và quyết định hoàn tiền. |
| Medium | Trang chi tiết đơn Staff tràn ngang ở 390 px. | Cho cột và chuỗi dài xuống dòng, giữ bảng dài cuộn trong phần nội dung. |
| Medium | Staff duyệt báo cáo vi phạm nhưng đánh giá cũ ở trạng thái visible vẫn hiện. | Ẩn khi duyệt với cả hai trạng thái đánh giá công khai được hỗ trợ. |
| Low | Dòng hướng dẫn hạn đặt tour hiển thị sai dấu tiếng Việt. | Sửa văn bản UTF-8. |

Migration đã áp dụng trên Laragon và chạy lại để kiểm tra khả năng áp dụng lặp. Lịch sử cũ thiếu ngày giữ giá trị rỗng, lần cập nhật mới có dấu thời gian. Trang chủ, tour, chính sách và trang đăng nhập hai vai trò quản trị trả HTTP 200 sau cập nhật.

## Trình duyệt, bảo mật và giới hạn

- Edge chạy JavaScript thật. Kiểm tra trang chủ, form đặt tour, chi tiết đơn Staff và danh mục Admin ở 390, 768 và 1440 px, kèm 12 ảnh chụp. Kiểm tra bấm chọn lịch, nhập thông tin, báo giá và lưu bài từ giao diện Admin. Giả lập trình duyệt mất mạng trước khi gửi form, rồi kết nối lại và xác nhận chỉ có một đơn được tạo. Ca cuối không ghi nhận tràn ngang ở bốn trang hay ngoại lệ JavaScript chưa được bắt.
- Kiểm tra phân quyền và quyền sở hữu theo các phiên đăng nhập bình thường. Rà soát prepared statements, escape HTML, CSRF, tái tạo session ID, cookie, dạng lưu password và giới hạn MIME/dung lượng. Upload định dạng sai và vượt giới hạn đã bị từ chối trên máy chủ. Chữ ký webhook hợp lệ và tính lặp an toàn được thử bằng sự kiện QA. Chưa thực hiện thử khai thác SQL injection, XSS hoặc dò đường dẫn cấu hình.
- Hai ca BLOCKED là hoàn tất Google OAuth bằng tài khoản thử đã cấp quyền và chạy qua SMTP/VietQR/SePay bên ngoài. Luồng OTP ứng dụng đã chạy đến xác minh và đặt lại mật khẩu. Thanh toán đã dùng chữ ký và tài khoản QA local, không chuyển tiền.
- Chưa xác nhận luồng tạo báo cáo đánh giá qua giao diện, ngắt kết nối ngay sau khi máy chủ bắt đầu ghi database, hình ảnh/dàn trang trên thiết bị vật lý hoặc toàn bộ tổ hợp tìm/lọc. Chưa có bằng chứng runtime cho chọn phương thức, thanh toán văn phòng, form gửi chứng từ của Customer, phân xe riêng, khuyến mãi, thay avatar và trung tâm thông báo. Khách đã xem được trạng thái đơn và phản hồi trong tài khoản.

## Tệp sửa trong lượt này

- Phục vụ tệp và đường dẫn ảnh: .htaccess, config/app.php, app/Helpers/helpers.php.
- Nghiệp vụ: app/Models/BookingRules.php, app/Models/Booking.php, app/Models/Tour.php, app/Models/Payment.php, app/Models/StaffOperations.php, app/Controllers/PaymentController.php.
- Giao diện khách hàng và Staff: app/Models/ClientContent.php, app/Views/client/policies.php, app/Views/bookings/show.php, app/Views/payments/index.php, app/Views/staff/refund.php, public/assets/js/payments.js, public/assets/css/app.css.
- Quản trị: app/Controllers/ModuleController.php, app/Views/modules/admin_operations.php.
- Database: [migration chính sách và lịch sử đơn](database/migrations/2026_12_12_policy_description_and_booking_history.sql).
- Kiểm thử: [flyhigh-qa.mjs](tools/flyhigh-qa.mjs), tools/flyhigh-qa-scenario.mjs, tools/flyhigh-qa-browser.mjs, tools/flyhigh-qa-mail.php.

## Chạy lại và bằng chứng

Bật MySQL Laragon cổng 3306 và cài các thư viện PHP theo composer.lock. Bộ kiểm thử dùng Node.js 24, PHP Laragon và Edge. Từ thư mục FlyHigh, chạy:

~~~powershell
node tools/flyhigh-qa.mjs
~~~

Có thể đặt FLYHIGH_QA_PHP, FLYHIGH_QA_MYSQL và FLYHIGH_QA_EDGE để chỉ định đường dẫn khác. Chương trình in vị trí ARTIFACTS và lưu results.json, ảnh PNG và log PHP. Cấu hình mặc định chỉ sao chép cấu trúc từ schema flyhigh và dọn schema thử khi xong.

- [Danh sách từng ca của lượt cuối](/C:/Users/Admin/AppData/Local/Temp/flyhigh-qa-8vMAvO/results.json)
- [Trang chủ 390 px](/C:/Users/Admin/AppData/Local/Temp/flyhigh-qa-8vMAvO/guest-home-390.png)
- [Đặt tour 390 px](/C:/Users/Admin/AppData/Local/Temp/flyhigh-qa-8vMAvO/customer-checkout-390.png)
- [Chi tiết đơn Staff 768 px](/C:/Users/Admin/AppData/Local/Temp/flyhigh-qa-8vMAvO/staff-booking-768.png)
- [Danh mục Admin 1440 px](/C:/Users/Admin/AppData/Local/Temp/flyhigh-qa-8vMAvO/admin-tours-1440.png)

Các luồng đặt tour, đối soát cọc và số dư, hủy và hoàn tiền đã đạt trong môi trường local với dữ liệu mô phỏng. Nghiệm thu dịch vụ thực cần chạy lại hai ca bị chặn trên sandbox của bên cung cấp.
