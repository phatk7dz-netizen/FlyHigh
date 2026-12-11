# PROJECT REPORT

## Phạm vi rà soát

Đã đọc bảng chức năng `Danh_sach_chuc_nang_FlyHigh (3).xlsx` (66 chức năng, các vai trò khách truy cập/khách hàng/nhân viên/Admin) và rà soát cấu trúc MVC, routes, controllers, models, views, migrations và schema SQL trong workspace. Mã nguồn có nhiều thay đổi chưa commit từ trước khi bắt đầu lượt này; các thay đổi đó được giữ nguyên.

## Thay đổi trong lượt này

- `app/Models/Booking.php`: áp dụng kiểm tra ngày đặt trước tối thiểu trong transaction khóa chỗ. Giá trị đọc từ `system_settings.minimum_booking_advance_days`, mặc định 3 ngày; điều kiện kiểm tra chỗ và thời điểm đặt dùng cùng một câu UPDATE để không thể giữ chỗ sai điều kiện.
- `app/Models/ClientContent.php`: đọc cấu hình số ngày đặt trước để hiển thị cho trang chính sách.
- `database/migrations/2026_12_11_minimum_booking_advance.sql`: migration bổ sung cấu hình mặc định bằng `INSERT IGNORE`; không xóa hoặc sửa dữ liệu hiện hữu.
- `FUNCTION_CHECKLIST.md`: đối chiếu đủ 66 chức năng, trạng thái source và việc cần xác minh.

## Đánh giá trạng thái chức năng

Các luồng cho tour, tài khoản, đặt chỗ, thanh toán thủ công, nhân viên và Admin đã có hiện diện trong source và được liệt kê theo từng chức năng trong `FUNCTION_CHECKLIST.md`. Danh sách đó đánh dấu rõ chức năng nào phụ thuộc cấu hình hoặc còn cần kiểm thử end-to-end. Việc hiện diện của code chưa được xem là bằng chứng vận hành hoàn chỉnh.

## Database

Không chạy migration và không thay đổi database cục bộ. Cần áp dụng migration mới để Admin có thể quản lý cấu hình `minimum_booking_advance_days`; nếu chưa áp dụng, hệ thống dùng mặc định 3 ngày. Schema nghiệp vụ có các bảng bookings, payments, passengers, departures, cancellation/refund, staff operations và nội dung. Cần xác minh với database đang chạy trước khi đánh dấu đồng bộ đầy đủ.

## Kiểm tra thực tế

- Đã thử chạy PHP lint cho 113 file PHP, nhưng môi trường hiện tại không có `php.exe` (các thư mục phiên bản Laragon chỉ có `php.ini`), do đó lint không thể chạy ở đây.
- `git diff --check` hoàn tất với cảnh báo chuyển đổi LF/CRLF trên các file đã thay đổi; không báo lỗi whitespace.
- Chưa chạy trình duyệt hoặc luồng giao dịch E2E. Không tạo booking/payment giả và không thay đổi dữ liệu giao dịch.

## Chưa thể xác nhận / cấu hình cần thiết

- SMTP và migration OTP cần sẵn sàng để xác minh email OTP thực tế.
- Google OAuth cần Client ID, Client Secret và redirect URI hợp lệ.
- QR chuyển khoản cần thông tin ngân hàng và cấu hình webhook SePay; webhook localhost không nhận được callback từ nhà cung cấp.
- Thanh toán tại văn phòng và các quyết định xác nhận/hoàn tiền là thao tác đối soát thủ công, cần tài khoản nhân viên/Admin và quy trình sandbox/thực tế để xác nhận end-to-end.
- Chưa xác minh giao diện theo vai trò thật do cần tài khoản nhân viên và Admin; không tự tạo/cấp quyền tài khoản.

## Hướng dẫn chạy

Chạy dự án trong Laragon với PHP 8.1+ và MySQL, cấu hình `.env` từ `.env.example`, tạo database theo `database/flyhigh_schema.sql`, áp dụng các migration cần thiết theo thứ tự, rồi truy cập `http://localhost/FlyHigh/`. Không đưa `.env` vào Git.

## Bổ sung liên kết đơn hàng giữa các vai trò

- Đặt tour của khách hàng và các trang Staff/Admin dùng chung `Database::connection()` đến database `flyhigh` từ `.env`.
- StaffController từng gọi các phương thức quản lý booking chưa có trong model `Booking`; đã bổ sung truy vấn dashboard, phân trang/tìm kiếm/lọc, chi tiết, hành khách, giao dịch, lịch sử, xác nhận và từ chối.
- Admin mở chi tiết đơn từ danh sách, xem dữ liệu liên quan và có thể xác nhận sau khi đã ghi nhận thanh toán hoặc từ chối đơn đang chờ. Từ chối cập nhật lịch sử và giải phóng chỗ trong transaction.
- Không sửa `.env`, không chạy migration hay thay đổi database. Không có `php.exe` trong môi trường nên chưa xác minh runtime; cần đăng nhập từng vai trò trên Laragon để xác nhận UI.

## Bổ sung chức năng Admin và Nhân viên

- Nhân viên: danh sách đơn có lọc trạng thái thanh toán; chi tiết đơn có hành khách, giá lịch sử, phương tiện, giao dịch và lịch sử trạng thái; danh sách đơn quá hạn phân biệt giao dịch chờ đối soát; xác nhận/từ chối đơn, xử lý yêu cầu hủy, đề xuất/ghi nhận hoàn tiền, hoàn thành chuyến và cập nhật booking liên quan.
- Admin: dashboard dùng số đơn/khách/tour và doanh thu thực thu tháng trừ các khoản hoàn đã ghi nhận; xem chi tiết booking; quản lý ảnh tour (tải ảnh và giữ một ảnh chính); duyệt/từ chối hoàn tiền, quản lý review và cấu hình có giới hạn hợp lệ.
- Thanh toán SePay: webhook chỉ ghi nhận giao dịch ngân hàng báo về ở trạng thái chờ nhân viên đối soát; không tự đánh dấu đã xác minh, không tự cập nhật booking là đã thanh toán. Giao diện phân biệt số tiền webhook báo với số tiền nhân viên đã xác minh.
- Nghiệp vụ hoàn tất chuyến và duyệt hủy giải phóng/cập nhật dữ liệu booking trong transaction; ghi nhận hoàn tiền chỉ cho phép sau khi Admin duyệt.
- `database/migrations/2026_12_11_minimum_booking_advance.sql` cần áp dụng để lưu cấu hình mặc định đặt trước 3 ngày. Các migration schema hiện có trong `database/migrations/` phải được áp dụng theo thứ tự phù hợp với database hiện tại.
- Chưa chạy lint hoặc end-to-end vì môi trường hiện không có `php.exe`; chưa chạy migration, chưa sửa database đang hoạt động. Các thay đổi source cần được khởi chạy trên Laragon để xác nhận tương thích schema và tài khoản vai trò.
