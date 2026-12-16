# FlyHigh

Ứng dụng website du lịch FlyHigh, viết bằng PHP MVC và MySQL. Giao diện web được phục vụ từ thư mục `FlyHigh/public`; file `index.php` ở thư mục gốc chuyển request vào ứng dụng này.

## 1. Yêu cầu môi trường

- Laragon với Apache và MySQL đang chạy.
- PHP 8.1 trở lên. Bật các extension `pdo_mysql`, `curl`, `openssl` và `mbstring` trong `php.ini`.
- MySQL 8.0 trở lên hoặc phiên bản tương thích với các câu lệnh trong schema và migration.
- Apache `mod_rewrite` và cho phép `.htaccess` (`AllowOverride All`).
- Composer và npm không cần thiết: repository hiện không có `composer.json` hoặc `package.json`.

## 2. Tải source code

Mở Terminal của Laragon hoặc PowerShell, chuyển đến thư mục `www` (hoặc thư mục con của nó), rồi clone đúng branch:

```powershell
git clone --single-branch --branch khachhang https://github.com/phatk7dz-netizen/FlyHigh.git FlyHigh-khachhang
```

Cấu trúc chính:

- `FlyHigh/app`: controller, model, service và view.
- `FlyHigh/config`: cấu hình database và gửi email.
- `FlyHigh/database/flyhigh_schema.sql`: schema nền cho database mới.
- `FlyHigh/database/migrations` và `FlyHigh/migrations`: các script migration.
- `FlyHigh/public`: điểm vào ứng dụng và rewrite cho route.
- `assets`: CSS/JavaScript dùng chung và chatbot.

## 3. Tạo file cấu hình `.env`

1. Mở thư mục `FlyHigh`.
2. Sao chép `FlyHigh/.env.example` thành `FlyHigh/.env`.
3. Điền cấu hình MySQL của máy bạn. Giá trị mặc định trong mẫu phù hợp cấu hình Laragon thường gặp, nhưng cần khớp với MySQL cục bộ.
4. Chỉ điền cấu hình Google OAuth, SMTP, ngân hàng hoặc AI khi bạn muốn bật dịch vụ tương ứng.
5. Không commit `.env`, không gửi mật khẩu/API Key vào chat hoặc đưa chúng vào frontend. `.gitignore` đã loại `.env` và các biến thể; `.env.example` được phép commit.

Ứng dụng đọc các dòng `TEN_BIEN=gia_tri` từ `FlyHigh/.env` khi khởi động request. Mỗi biến nên nằm trên một dòng riêng; không thêm chú thích ở cuối dòng giá trị.

### Biến môi trường

| Nhóm | Biến | Bắt buộc khi nào |
|---|---|---|
| MySQL | `FLYHIGH_DB_HOST`, `FLYHIGH_DB_PORT`, `FLYHIGH_DB_NAME`, `FLYHIGH_DB_USER`, `FLYHIGH_DB_PASSWORD` | Cần khớp database cục bộ. Password có thể để trống nếu tài khoản MySQL của bạn không có mật khẩu. |
| Ứng dụng | `APP_ENV` | Tùy chọn; dùng `development` khi phát triển. `test` chỉ dành cho test harness. |
| Google OAuth | `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` | Cần đủ cả ba biến nếu muốn đăng nhập Google. |
| Email OTP | `FLYHIGH_SMTP_URL`, `FLYHIGH_SMTP_FROM`, `FLYHIGH_SMTP_USER`, `FLYHIGH_SMTP_PASSWORD` | Cần cấu hình SMTP hợp lệ để gửi email đăng ký/quên mật khẩu. |
| OTP cũ | `FLYHIGH_OTP_KEY` | Chỉ dùng cho luồng tương thích cũ dựa trên bảng `email_otps`; tối thiểu 32 ký tự ngẫu nhiên. Không dùng giá trị cố định trong mã nguồn. |
| Chuyển khoản | `FLYHIGH_BANK_NAME`, `FLYHIGH_BANK_ACCOUNT`, `FLYHIGH_BANK_OWNER`, `FLYHIGH_BANK_QR_URL`, `FLYHIGH_BANK_BIN` | Tùy chọn; chỉ cấu hình thông tin đã được FlyHigh xác nhận. |
| Chatbot | `CHATBOT_ENABLED`, `CHATBOT_PROVIDER`, `GEMINI_API_KEY`, `GEMINI_MODEL`, `CHAT_MAX_HISTORY_TURNS`, `CHAT_MAX_MESSAGE_CHARS`, `CHATBOT_CONNECT_TIMEOUT`, `CHATBOT_TIMEOUT`, `CHATBOT_MAX_OUTPUT_TOKENS`, `CHAT_USER_PER_MINUTE_LIMIT`, `CHAT_USER_DAILY_LIMIT`, `CHAT_USER_HISTORY_DAYS`, `CHAT_GUEST_PER_MINUTE_LIMIT`, `CHAT_GUEST_DAILY_LIMIT` | Chỉ cần API Key/model nếu bật chatbot AI. FAQ và dữ liệu MySQL vẫn là fallback khi AI chưa cấu hình hoặc không khả dụng. |
| Chatbot OpenAI tùy chọn | `OPENAI_API_KEY`, `OPENAI_MODEL`, `OPENAI_CONNECT_TIMEOUT`, `OPENAI_TIMEOUT`, `OPENAI_MAX_OUTPUT_TOKENS` | Chỉ dùng khi chọn `CHATBOT_PROVIDER=openai`. |

Các biến `CHATBOT_TEST_DISABLE_GEMINI_KEY`, `CHATBOT_TEST_GEMINI_URL`, `CHATBOT_TEST_GEMINI_MODELS_URL`, `CHATBOT_TEST_OPENAI_URL` và `FLYHIGH_TEST_SESSION_DIR` chỉ dành cho test harness. Không cần cấu hình chúng khi chạy website thông thường. `APP_URL` không được ứng dụng hiện tại sử dụng.

## 4. Database

### Cài đặt database mới

1. Tạo database trống, ví dụ `flyhigh`, dùng charset `utf8mb4`.
2. Import `FlyHigh/database/flyhigh_schema.sql` vào database đó.
3. Chạy `FlyHigh/migrations/002_guest_defaults.sql` một lần để thêm role khách hàng và thiết lập mặc định cần thiết.
4. Chạy `FlyHigh/database/migrations/2026_12_16_create_chatbot_tables.sql` để tạo các bảng hội thoại và giới hạn sử dụng chatbot.
5. Kiểm tra `FlyHigh/.env` trỏ đến đúng database.

Schema nền hiện đã có các cột/bảng Google OAuth, đăng ký OTP, quên mật khẩu và thông tin hồ sơ khách hàng. Vì vậy không cần chạy lại các migration tương ứng khi vừa import schema mới. Ứng dụng không tự chạy migration.

### Database đã tồn tại

Không import schema nền lên database đang có dữ liệu. Trước mỗi migration, kiểm tra bảng/cột hiện tại và chỉ chạy script còn thiếu theo lịch sử triển khai của nhóm. Một số script trong `FlyHigh/migrations` dành cho schema cũ và không an toàn để chạy lặp: `001_guest_dates.sql` có bước thêm `reviews.created_at`, cột này đã có trong schema nền; `003_client_profile_phone.sql` thêm cột hồ sơ đã có trong schema nền. `Article` hiện hỗ trợ trường hợp `posts.published_at` chưa có. Hãy để quản trị viên database điều chỉnh migration cũ trước khi cần thêm ngày xuất bản.

Các file SQL chỉ là hướng dẫn triển khai; không chạy toàn bộ chúng một cách tự động hoặc trên production mà chưa kiểm tra backup và schema đích.

## 5. Google OAuth

Để bật đăng nhập Google, tạo OAuth Client ID cho từng môi trường và điền `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET` cùng `GOOGLE_REDIRECT_URI` vào `.env`.

Redirect URI phải đúng tuyệt đối với domain đang chạy và kết thúc bằng `/auth/google/callback`. Thêm cùng địa chỉ vào danh sách Authorized redirect URIs trong Google Cloud Console. Mỗi máy local, staging và production cần callback phù hợp riêng; ứng dụng chỉ chấp nhận HTTP cho `localhost` và HTTPS cho domain khác.

Nếu thiếu hoặc sai cấu hình, đăng nhập Google không thể hoàn tất. Không commit Client Secret.

## 6. Gmail SMTP và OTP

Đăng ký OTP và quên mật khẩu cần gửi email thật. Với Gmail, bật 2-Step Verification, tạo App Password, rồi cấu hình:

```dotenv
FLYHIGH_SMTP_URL=smtp://smtp.gmail.com:587
FLYHIGH_SMTP_FROM=dia-chi-gmail-cua-ban
FLYHIGH_SMTP_USER=dia-chi-gmail-cua-ban
FLYHIGH_SMTP_PASSWORD=app-password-cua-ban
```

Dùng App Password, không dùng mật khẩu Gmail thông thường. Không đưa các giá trị thật vào GitHub.

Nếu SMTP chưa cấu hình hoặc gửi lỗi, trang đăng ký/resend sẽ báo email chưa được cấu hình hoặc không gửi được; người dùng không thể hoàn tất xác minh cho đến khi SMTP hoạt động. Luồng quên mật khẩu cũng không gửi mã nên không thể đặt lại mật khẩu bằng email. Ứng dụng hiện không có chế độ `FLYHIGH_OTP_MOCK` để giả lập gửi OTP trong website.

`FLYHIGH_OTP_KEY` chỉ phục vụ luồng OTP cũ. Nếu môi trường cần luồng này, tạo khóa ngẫu nhiên cục bộ (ví dụ `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`) và lưu riêng trong `.env`; không dùng lại khóa giữa các môi trường.

## 7. Gemini Chatbot

1. Tạo API Key riêng tại [Google AI Studio](https://aistudio.google.com/app/apikey).
2. Điền `GEMINI_API_KEY` vào file `FlyHigh/.env` trên máy hoặc server.
3. Đặt `CHATBOT_PROVIDER=gemini`, `CHATBOT_ENABLED=true` và chọn `GEMINI_MODEL` được Gemini Interactions API hỗ trợ; service hiện gọi endpoint `/v1beta/interactions`. Tra cứu model/API tương thích trong [Gemini API Interactions quickstart](https://ai.google.dev/gemini-api/docs/get-started). Để trống API Key/model nếu chưa có cấu hình thật.
4. Khởi động lại Apache/Laragon nếu biến được cấp từ môi trường hệ thống; khi dùng file `.env`, request tiếp theo sẽ đọc cấu hình mới.
5. Mở website, gửi câu hỏi thử và kiểm tra phản hồi.

API Key được backend sử dụng để gọi dịch vụ AI; không đặt key trong JavaScript, HTML hoặc request từ trình duyệt. Khi triển khai production, quản trị viên cấu hình key một lần trên server. Khách truy cập không phải tự nhập key. Thành viên thử AI trên máy riêng cần key riêng, trừ khi nhóm cung cấp backend dùng chung.

Nếu không có key, chatbot vẫn có thể trả lời bằng FAQ và dữ liệu FlyHigh/MySQL theo logic hiện tại. Không có cấu hình AI thì không thể kiểm thử phản hồi Gemini thật.

## 8. Chạy website

1. Mở Laragon và chọn **Start All**.
2. Đảm bảo Apache có `mod_rewrite` và `.htaccess` được phép.
3. Mở địa chỉ theo vị trí clone. Ví dụ:
   - Clone vào `<Laragon>\www\FlyHigh-khachhang`: `http://localhost/FlyHigh-khachhang/`
   - Clone vào `<Laragon>\www\Projects\FlyHigh-khachhang`: `http://localhost/Projects/FlyHigh-khachhang/`
4. Đăng nhập hoặc đăng ký để kiểm tra luồng khách hàng. Tài khoản Google cần OAuth; OTP qua email cần SMTP.

File root `index.php` chuyển request vào `FlyHigh/public/index.php`; rewrite rules ở root và trong thư mục `FlyHigh/public` xử lý route MVC. Nếu gặp 404 trên route con, kiểm tra `mod_rewrite`, `AllowOverride All` và cấu hình Virtual Host của Laragon.

## 9. Kiểm tra mã nguồn

Trong Terminal đã mở PHP từ Laragon, có thể kiểm tra cú pháp PHP:

```powershell
Get-ChildItem FlyHigh -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }
```

Một số bài kiểm thử tích hợp cần database biệt lập hoặc SMTP mock; không chạy chúng với database/người dùng thật. Không gửi email OTP thật khi đang thử nghiệm.
