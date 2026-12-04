# Báo cáo kiểm thử tổng thể FlyHigh

**Ngày kiểm thử:** 2026-12-04  
**Repo:** `FlyHigh-GitHub`, nhánh hiện tại `feature/authentication`  
**Môi trường:** PHP 8.1.10, MySQL 8.0.30, PHP built-in server trên localhost  
**Phạm vi:** 26 khai báo route, Authentication/OTP/Google, tour công khai, middleware, database, lỗi HTTP và tài nguyên giao diện.

## A. Tổng quan

| Chỉ số | Kết quả |
|---|---:|
| Khai báo route được khảo sát | 26 |
| Test case đã lập | 27 |
| PASS | 19 |
| FAIL | 0 |
| BLOCKED | 4 |
| NOT TESTED | 4 |
| PHP lint | 63 file, 0 lỗi |
| OTP integration | 35 assertions, PASS |
| OAuth/role/tour integration | 47 assertions, PASS |

**Đánh giá:** Không thể kết luận toàn bộ hệ thống PASS. Authentication cốt lõi, OTP, kiểm soát role, các route tour cơ bản và một số kiểm tra bảo mật đã PASS trong môi trường local. Gửi Gmail thật, giao dịch OAuth thật, kiểm tra trực quan bằng trình duyệt và rewrite Apache còn BLOCKED. Nhiều nghiệp vụ đặt tour và quản trị mới là placeholder hoặc chưa có.

### Chức năng tìm thấy trong code

- Trang chủ; danh sách tour active, tìm theo tên/địa điểm và trang chi tiết cơ bản.
- Đăng ký email/mật khẩu bằng OTP; đăng nhập, đăng xuất, session và CSRF.
- Google OAuth Authorization Code Flow với `state`, `nonce`, PKCE, kiểm tra ID token, tạo tài khoản Customer và luồng bắt đầu liên kết tài khoản.
- Trang tài khoản, dashboard Admin và dashboard Staff/Employee có kiểm tra role.
- Các trang lỗi 403/404/500.
- Có 9 route module: categories, destinations, departures, bookings, passengers, vehicles, vehicle consultations, payments và cancellation policies. Các route này đang dùng `ModuleController` để hiển thị trang placeholder; chưa có nghiệp vụ CRUD/đặt tour/thanh toán.

Không tìm thấy route hoặc triển khai quên/đặt lại mật khẩu, đánh giá, hoàn tiền, hủy tour, upload, quản lý nhân viên hay CRUD tour/danh mục/địa điểm.

## B. Database và dữ liệu kiểm thử

- Kết nối MySQL local thành công bằng truy vấn chỉ đọc.
- Database có 31 bảng; tất cả dùng InnoDB và có khóa chính.
- Có 42 cột khóa ngoại; truy vấn orphan trả 0 bản ghi mồ côi.
- Không có email hoặc Google ID trùng.
- Dữ liệu hiện có: 1 user, 0 tour, 0 tour departure, 0 booking, 0 payment; không có dòng trong bảng `email_otps` legacy.
- Không chạy migration và không sửa database hiện tại. Hai bộ integration test tạo database riêng có tên ngẫu nhiên, dùng dữ liệu tổng hợp và dọn database/session khi kết thúc; truy vấn cuối xác nhận không còn database test.
- `.env` không được sửa hoặc đưa vào output. Test runner chỉ đọc cấu hình kết nối trong bộ nhớ.

Do database không có tour mẫu, kiểm tra tìm kiếm/chi tiết active và inactive dùng fixture trong database test riêng. Không có dữ liệu test nào được ghi vào database FlyHigh hiện tại.

## C. Kết quả kiểm thử

Danh sách đầy đủ 27 case và trạng thái nằm trong [TEST_CASES.md](TEST_CASES.md). Các điểm đã chạy:

- `php -l` trên 63 file PHP: PASS.
- OTP: hash, hạn 5 phút, hiển thị lượt còn lại, sai tối đa 5 lần, khóa, xác minh một lần, hết hạn, gửi lại trước 60 giây, quota 5/15 phút, khóa email chờ xác minh và request gửi đồng thời: 35 assertions PASS.
- Email/mật khẩu: đăng nhập hợp lệ, password `NULL` của Google-only không đăng nhập được bằng mật khẩu, session ID đổi sau login và logout hủy session: PASS trong database/session tạm.
- Google test suite: state/nonce/PKCE, hủy, state sai/hết hạn, callback thiếu code, email trùng, user không hoạt động, session và phân quyền, migration, concurrency, email đang chờ OTP không thể bỏ qua OTP: 47 assertions PASS.
- HTTP localhost: trang chủ/login/register/tours trả 200; asset CSS/JS trả 200; URL tour sai và route lạ trả 404; POST thiếu CSRF bị 403; trang bảo vệ chuyển hướng khách về login.
- Role: Customer bị từ chối dashboard Admin/Staff; Staff và Admin chỉ vào dashboard tương ứng.
- Tìm kiếm tour với chuỗi SQL injection trả 200; đầu vào XSS được escape. Tour inactive không hiện trong tìm kiếm và URL chi tiết trả 404 trong fixture test.
- `/.env`, `composer.json`, SQL schema và `/tools/db-inspect.php` không được phục vụ qua cấu hình `public` đã chạy.
- Kiểm tra lỗi database cô lập trả trang chung HTTP 500, không lộ stack trace; log chỉ giữ loại exception.

### Các lỗi đã xác định và sửa

| Mã | Mức độ | Tái hiện/kết quả trước sửa | Nguyên nhân | Sửa và kiểm tra lại |
|---|---|---|---|---|
| BUG-01 | Medium | `GET /tours?q=...` trả HTTP 500; danh sách không có query trả 200 | [Tour.php](../app/Models/Tour.php#L12) dùng lại cùng named placeholder hai lần trong PDO MySQL với native prepares | Dùng hai placeholder riêng cho tên tour và địa điểm; thêm fixture test. Query thường và chuỗi SQL injection trả 200 |
| BUG-02 | Medium | Truy vấn chi tiết chỉ lọc ID; tour inactive có thể mở bằng URL trực tiếp | `Tour::find()` thiếu điều kiện `status = 'active'` dù trang danh sách đã lọc active | Thêm lọc trạng thái; test fixture xác nhận active 200, inactive 404 |
| BUG-03 | Medium | CSS/JS trả 404 với cách chạy PHP built-in server; lệnh README cũ thiếu router nên URL MVC không được xử lý | Asset URL không xét document root `public`; router không trả asset tĩnh cho built-in server | Điều chỉnh [config/app.php](../config/app.php#L12), [public/index.php](../public/index.php#L1), tạo `public/.htaccess`, sửa lệnh local trong README và test CSS/JS 200 cùng route MVC 200 |

### Rủi ro còn lại

- Login email/mật khẩu chưa có rate limit hoặc khóa tạm sau nhiều lần thử sai. Chưa sửa vì cần chính sách giới hạn/khôi phục tài khoản và kiểm thử riêng.
- `AuthController::login()` chỉ kiểm tra tài khoản active và password; không kiểm tra `email_verified_at`. Quy trình OTP mới chỉ tạo user sau xác minh và user hiện tại đã được xác minh, nhưng tài khoản cũ được import thủ công với email chưa xác minh vẫn có thể đăng nhập.
- `tools/db-inspect.php` có thể trả tối đa 100 dòng và thông báo exception nếu bị chạy trực tiếp ngoài web root. Cấu hình public hiện tại chặn đường dẫn này; không đưa công cụ này vào document root khi triển khai.
- Schema còn bảng `email_otps` legacy có cột OTP plaintext nhưng code hiện tại không dùng bảng đó và database hiện không có dòng. Cần giữ bảng này ngoài luồng xác thực hiện tại hoặc xử lý riêng trước khi tái sử dụng.

Các điểm trên là backlog/rủi ro, không được tính PASS. Không có lỗi FAIL còn mở trong các test đã chạy.

## D. Những thay đổi trong lượt QA này

- `app/Models/Tour.php`: sửa bind tham số tìm kiếm và chỉ trả chi tiết tour active.
- `config/app.php`: tạo URL asset đúng với document root `public` hoặc project root.
- `public/index.php`: cho PHP built-in server phục vụ trực tiếp file có thật trong `public/assets`.
- `public/.htaccess`: tạo rewrite cho Apache document root `public`.
- `README.md`: sửa lệnh PHP server, thông tin SQL/migration và số bảng.
- `tools/google_oauth_integration.php`: thêm kiểm thử tour active/inactive, asset và chặn bỏ qua OTP đang chờ.
- `tools/run_google_oauth_tests.ps1`, `tools/run_registration_otp_tests.ps1`: chạy test server với document root `public` và router `public/index.php`.
- Tạo `docs/TEST_CASES.md` và báo cáo này.

Workspace cũng đang chứa các file đã được chỉnh trong các lượt triển khai OTP/Google được đồng ý trước đó, gồm AuthController, User/RegistrationOtp, GoogleAuthController/GoogleOAuthService, middleware/helper, routes, schema/migration, view, asset, Composer và bộ test tương ứng. Không có commit, push hoặc đổi nhánh.

## E. BLOCKED và thao tác cần làm thủ công

1. Chạy một lần đăng nhập Google thật qua trình duyệt với cấu hình hiện tại. Bộ test local không thể xác nhận Google token endpoint, consent, callback và Google public keys; trạng thái thực tế vẫn chưa được xác nhận sau lần chỉnh clock skew.
2. Gửi OTP tới hộp thư test được chỉ định để xác nhận Gmail SMTP thực tế. Không gửi thư trong QA tới địa chỉ cá nhân/thật khi chưa có người nhận test.
3. Nếu dùng Apache của Laragon, bật Apache/mod_rewrite rồi kiểm tra `/login`, `/tours` và `/assets/css/app.css`. Apache không lắng nghe trong môi trường kiểm thử nên `public/.htaccess` chưa được chạy thực tế.
4. Kiểm tra trực quan desktop/mobile bằng trình duyệt sau khi Apache hoặc PHP server chạy. CSS có breakpoint cho màn hình nhỏ nhưng đây chưa phải kiểm tra UI trực quan.

Lệnh PHP built-in server đã cập nhật trong README:

```bash
php -S localhost:8000 -t public public/index.php
```

Migration không cần chạy cho các sửa lỗi QA trong báo cáo này. Bộ migration OTP/Google có test riêng trên database tạm, không áp dụng lên database hiện tại.
