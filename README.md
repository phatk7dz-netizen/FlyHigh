# FlyHigh database model

Ứng dụng dùng PDO để kết nối MySQL database `flyhigh`.

## Chạy thử

1. Bật Apache/MySQL trong XAMPP và đảm bảo database `flyhigh` đã tồn tại.
2. Nếu cần, đặt các biến `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` trong môi trường PHP. Mặc định là `127.0.0.1:3306`, user `root`, mật khẩu rỗng.
3. Chạy tại thư mục dự án:

```bash
php -S localhost:8000
```

## API cho thành viên nhóm

- `http://localhost:8000/` — danh sách các bảng.
- `http://localhost:8000/?table=ten_bang` — cấu trúc cột và tối đa 100 dòng dữ liệu.
- `http://localhost:8000/?table=ten_bang&limit=20` — giới hạn số dòng trả về.

Model dùng trong code PHP:

```php
$model = new FlyHighModel(Database::connection());
$tables = $model->tables();
$data = $model->tableInfo('ten_bang');
```

Không commit mật khẩu thật; chỉ dùng `.env.example` làm mẫu cấu hình.
