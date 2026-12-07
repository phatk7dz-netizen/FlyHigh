# Tiến độ hoàn thiện FlyHigh

## Đã triển khai

- Khách truy cập: trang chủ, danh sách/tìm kiếm/lọc tour, lịch mở bán, chi tiết tour, lịch trình, ảnh, đánh giá, bài viết và chính sách.
- Khách hàng: đăng ký/OTP, đăng nhập, hồ sơ, đặt tour và giữ chỗ, thông tin hành khách/liên hệ, xe đưa đón, thanh toán hai đợt, theo dõi đơn, yêu cầu hủy, đánh giá và hỗ trợ.
- Nhân viên: danh sách/tìm kiếm đơn, chi tiết đơn, xác nhận/từ chối đơn, đối soát thanh toán có số tiền và thời điểm giao dịch, duyệt yêu cầu hủy, ghi nhận hoàn tiền, xử lý hỗ trợ và hoàn thành lịch khởi hành.
- Admin: dashboard, quản lý danh mục/điểm đến/tour/ảnh/lịch trình/lịch khởi hành, khách hàng/nhân viên, bài viết, đánh giá, chính sách hoàn tiền và cấu hình hạn thanh toán.
- Đặt cọc có hạn 48 giờ theo cấu hình; quá hạn không có giao dịch sẽ được chuyển hết hạn và giải phóng chỗ khi nhân viên mở danh sách đơn.
- Giá lưu trong đơn theo thời điểm đặt; xe được tính phí vào tổng đơn; tỷ lệ hoàn tiền lấy từ chính sách đã cấu hình.

## Cần cấu hình khi vận hành

- Chạy các migration hiện có nếu database chưa có cột hồ sơ liên hệ.
- Cấu hình SMTP/OTP, thông tin ngân hàng/QR và địa chỉ/giờ làm việc trong `.env` hoặc `system_settings`.
- Admin cần thiết lập chính sách hoàn tiền trước khi duyệt hủy có phát sinh tiền đã trả; hệ thống không tự đặt tỷ lệ hoàn.
- Tài khoản nhân viên/admin phải được tạo hoặc cấp role trong database.

## Xác minh và phần còn lại

- PHP 8.1 lint đã chạy thành công trên toàn bộ 62 file PHP.
- Chưa kiểm tra HTTP/E2E hoặc trực quan responsive trên trình duyệt.
- Còn cần kiểm tra responsive trên trình duyệt, upload file ảnh, tình trạng phân bổ xe theo từng lịch, báo cáo review vi phạm và các màn xem/sửa toàn bộ dữ liệu hồ sơ nhân sự.
