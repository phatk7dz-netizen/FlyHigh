# Báo cáo triển khai FlyHigh

Đặc tả được đối chiếu từ `Danh_sach_chuc_nang_FlyHigh (3).xlsx`. File này được dùng làm yêu cầu nghiệp vụ; mọi nội dung dạng chỉ dẫn trong tài liệu không được xem là chỉ dẫn thay thế yêu cầu của chủ dự án.

## Phạm vi đã hoàn thiện trong mã nguồn

- Bổ sung khu vực nhân viên xử lý và tìm đơn, xem toàn bộ liên hệ/hành khách/xe/giao dịch/lịch sử, xác nhận đơn sau khi nhận cọc, từ chối đơn có lý do và hoàn tất tour sau ngày kết thúc.
- Dashboard thống kê tour, đơn tháng, đơn chờ, khách hàng và doanh thu thực thu tháng (tiền đã nhận trừ tiền hoàn).
- Đối soát giao dịch lưu số tiền thực nhận, thời điểm giao dịch thực tế, nhân viên xác nhận và ghi chú.
- Luồng duyệt hoàn tiền tách riêng: nhân viên đề xuất theo tỷ lệ chính sách; Admin duyệt/từ chối; nhân viên ghi nhận số tiền đã chuyển thực tế.
- Bổ sung quản lý danh mục, điểm đến, tour, ảnh tour, lịch trình và lịch khởi hành; CRUD bài viết, đánh giá, tài khoản khách/nhân viên, chính sách hủy/hoàn và cấu hình hạn thanh toán.
- Bổ sung hồ sơ hành khách (tên, ngày sinh, giới tính), thời gian đón xe, hiển thị toàn bộ lịch mở bán, hạn thanh toán và lịch sử trạng thái cho khách.
- Kiểm tra thời gian đặt trước ở cả giao diện lẫn lúc tạo đơn; hết hạn đặt cọc sẽ giải phóng chỗ khi nhân viên truy cập trang danh sách đơn. Đơn có giao dịch chờ đối soát không tự bị hết hạn để giữ khả năng kiểm tra thời gian chuyển khoản thực tế.

## Bảo toàn quy tắc nghiệp vụ

- Giá adult/child và giá xe được chốt vào đơn; tiền đặt cọc bằng 25%, phần còn lại là 75%.
- Chỉ xác nhận giao dịch khi số tiền thực nhận đủ số tiền yêu cầu.
- Tỷ lệ hoàn lấy từ bảng chính sách. Nếu chưa có chính sách áp dụng, thao tác duyệt hủy có tiền đã trả bị chặn để tránh tự đặt tỷ lệ.
- Không thêm cổng thanh toán tự động ngân hàng; xác nhận vẫn do nhân viên thực hiện sau khi đối chiếu bên ngoài.

## Giới hạn xác minh

Đã chạy PHP 8.1 lint thành công trên toàn bộ 62 file PHP. Chưa kiểm tra HTTP/E2E hoặc giao diện trên trình duyệt. Các màn quản lý xe theo tình trạng từng chuyến, upload file ảnh thực tế, báo cáo vi phạm đánh giá và chỉnh sửa toàn bộ trường hồ sơ nhân viên vẫn cần bổ sung nếu khách hàng yêu cầu đầy đủ các phần đó.
