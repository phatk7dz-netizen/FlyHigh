# FlyHigh implementation report

## Đã hoàn thành

- Trang chủ, danh sách tour, tìm kiếm/lọc và chi tiết tour.
- Lịch khởi hành, giá người lớn/trẻ em và số chỗ.
- Đăng ký, OTP email, giới hạn lần nhập và gửi lại OTP.
- Đăng nhập, session, phân quyền cơ bản và đăng xuất.
- Dashboard khách hàng và hồ sơ cá nhân.
- Đặt tour, nhập liên hệ/hành khách, giữ chỗ và tạo đơn.
- Danh sách/chi tiết đơn.
- Gửi thông tin thanh toán.
- Gửi yêu cầu hủy tour.
- Gửi đánh giá sau khi tour hoàn thành.
- Gửi yêu cầu hỗ trợ.
- Schema database nghiệp vụ được import từ repository GitHub.

## Kiểm thử

- PHP 8.1 lint: các file đã chỉnh sửa không có lỗi syntax.
- MySQL: các bảng nghiệp vụ và dữ liệu tour/lịch khởi hành đã được kiểm tra.
- HTTP: route công khai và route yêu cầu đăng nhập đã được kiểm tra.
- SMTP Gmail: gửi SMTP thành công sau khi sửa stream Windows và proxy.

## Còn thiếu

- Giao diện/nghiệp vụ nhân viên và admin đầy đủ.
- Nhân viên xác nhận thanh toán thực tế.
- Phê duyệt hoàn tiền.
- QR và cấu hình tài khoản ngân hàng thật.
- Kiểm thử trình duyệt end-to-end trên nhiều kích thước màn hình.

## Cấu hình

- Sao chép FlyHigh/.env.example thành FlyHigh/.env.
- Điền Gmail App Password.
- Bật curl, openssl, pdo_mysql trong PHP.
