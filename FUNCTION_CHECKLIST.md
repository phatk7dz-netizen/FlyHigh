# FUNCTION CHECKLIST

Đối chiếu với `Danh_sach_chuc_nang_FlyHigh (3).xlsx` (66 chức năng). Trạng thái dưới đây là rà soát source; chưa hàm ý đã kiểm thử giao diện/nghiệp vụ end-to-end.

| # | Vai trò | Chức năng | Trạng thái | Bằng chứng / phần còn xác minh |
|---:|---|---|---|---|
| 1 | Khách truy cập | Xem trang chủ | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 2 | Khách truy cập | Xem danh sách tour | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 3 | Khách truy cập | Tìm kiếm tour | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 4 | Khách truy cập | Lọc và sắp xếp tour | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 5 | Khách truy cập | Xem chi tiết tour | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 6 | Khách truy cập | Xem lịch khởi hành và giá | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 7 | Khách truy cập | Xem đánh giá | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 8 | Khách truy cập | Xem chính sách | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 9 | Khách truy cập | Xem danh sách bài viết | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 10 | Khách truy cập | Đọc bài viết | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 11 | Khách truy cập | Đăng ký tài khoản | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 12 | Khách truy cập | Xác thực OTP email | Đã triển khai; cần cấu hình/migration và kiểm thử | OTP 6 số có trong source; cần SMTP và migration OTP |
| 13 | Khách truy cập | Đăng nhập | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 14 | Khách hàng | Đăng xuất khách hàng | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 15 | Khách hàng | Quản lý hồ sơ cá nhân | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 16 | Khách hàng | Đặt tour - Chọn lịch và số khách | Source có luồng liên quan; chưa kiểm thử E2E | Luồng booking có kiểm tra sức chứa, giá và xe; cần E2E |
| 17 | Khách hàng | Đặt tour - Nhập thông tin hành khách | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 18 | Khách hàng | Đặt tour - Nhập thông tin liên hệ | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 19 | Khách hàng | Đặt tour - Xác nhận đơn | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 20 | Khách hàng | Tạo đơn và giữ chỗ | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 21 | Khách hàng | Chọn phương thức thanh toán | Một phần; cần cấu hình/hoàn thiện | QR phụ thuộc cấu hình ngân hàng/webhook; đối soát thủ công; cần xác minh luồng thanh toán văn phòng |
| 22 | Khách hàng | Thanh toán qua mã QR | Một phần; cần cấu hình/hoàn thiện | QR phụ thuộc cấu hình ngân hàng/webhook; đối soát thủ công; cần xác minh luồng thanh toán văn phòng |
| 23 | Khách hàng | Thanh toán tại văn phòng | Một phần; cần cấu hình/hoàn thiện | QR phụ thuộc cấu hình ngân hàng/webhook; đối soát thủ công; cần xác minh luồng thanh toán văn phòng |
| 24 | Khách hàng | Gửi thông tin thanh toán | Một phần; cần cấu hình/hoàn thiện | QR phụ thuộc cấu hình ngân hàng/webhook; đối soát thủ công; cần xác minh luồng thanh toán văn phòng |
| 25 | Khách hàng | Xem danh sách đơn | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 26 | Khách hàng | Xem chi tiết đơn | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 27 | Khách hàng | Theo dõi thanh toán | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 28 | Khách hàng | Yêu cầu hủy tour | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 29 | Khách hàng | Đánh giá tour | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 30 | Khách hàng | Gửi yêu cầu hỗ trợ | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 31 | Nhân viên | Đăng nhập nhân viên | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 32 | Nhân viên | Đăng xuất nhân viên | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 33 | Nhân viên | Dashboard nhân viên | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 34 | Nhân viên | Quản lý danh sách đơn | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 35 | Nhân viên | Xem chi tiết đơn nhân viên | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 36 | Nhân viên | Quản lý đơn quá hạn | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 37 | Nhân viên | Kiểm tra giao dịch | Source có luồng liên quan; chưa kiểm thử E2E | Có xử lý giao dịch trong source; cần xác minh với tài khoản nhân viên và chứng từ |
| 38 | Nhân viên | Xác nhận thanh toán | Source có luồng liên quan; chưa kiểm thử E2E | Có xử lý giao dịch trong source; cần xác minh với tài khoản nhân viên và chứng từ |
| 39 | Nhân viên | Xử lý giao dịch không có tiền | Source có luồng liên quan; chưa kiểm thử E2E | Có xử lý giao dịch trong source; cần xác minh với tài khoản nhân viên và chứng từ |
| 40 | Nhân viên | Xác nhận đơn | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 41 | Nhân viên | Từ chối đơn | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 42 | Nhân viên | Quản lý yêu cầu hủy | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 43 | Nhân viên | Duyệt yêu cầu hủy | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 44 | Nhân viên | Đề xuất hoàn tiền | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 45 | Nhân viên | Ghi nhận hoàn tiền | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 46 | Nhân viên | Xem lịch khởi hành nhân viên | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 47 | Nhân viên | Đánh dấu tour hoàn thành | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 48 | Nhân viên | Báo cáo đánh giá vi phạm | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 49 | Nhân viên | Tiếp nhận yêu cầu hỗ trợ | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 50 | Admin | Đăng nhập Admin | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 51 | Admin | Đăng xuất Admin | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 52 | Admin | Dashboard Admin | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 53 | Admin | Quản lý danh mục | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 54 | Admin | Quản lý điểm đến | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 55 | Admin | Quản lý tour | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 56 | Admin | Quản lý lịch trình | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 57 | Admin | Quản lý ảnh tour | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 58 | Admin | Quản lý giá tour | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 59 | Admin | Quản lý lịch khởi hành | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 60 | Admin | Quản lý khách hàng | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 61 | Admin | Quản lý nhân viên | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 62 | Admin | Quản lý chính sách hủy và hoàn tiền | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 63 | Admin | Phê duyệt hoàn tiền | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 64 | Admin | Quản lý bài viết | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 65 | Admin | Quản lý đánh giá | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |
| 66 | Admin | Cấu hình hệ thống | Source có luồng liên quan; chưa kiểm thử E2E | Cần xác minh với DB, tài khoản vai trò và đường đi UI tương ứng |

## Các luồng Admin/Nhân viên đã được nối ở source

- Staff booking list/detail, lọc thanh toán, giao dịch chờ đối soát, xác nhận/từ chối đơn, quản lý hủy/hoàn tiền, hoàn thành chuyến và support được nối với database dùng chung.
- Admin dashboard/booking detail, quản lý ảnh tour, nhân viên, chính sách, refund, bài viết, review và cấu hình có handler source tương ứng.
- Webhook ngân hàng chỉ tạo bằng chứng giao dịch chờ nhân viên kiểm tra; trạng thái verified cần thao tác xác nhận thủ công. Không đánh dấu hoàn tất kiểm thử runtime: môi trường không có PHP CLI và chưa đăng nhập các vai trò trên Laragon.
