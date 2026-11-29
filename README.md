# FlyHigh

Website dat tour du lich viet bang PHP thuan theo mo hinh MVC, PDO va MySQL.

## Cau truc

- `app/Controllers`: xu ly nghiep vu.
- `app/Models`: truy van database bang PDO prepared statements.
- `app/Views`: giao dien.
- `routes/web.php`: dinh tuyen GET/POST.
- `config/database.php`: ket noi database `flyhigh`.
- `tools/db-inspect.php`: kiem tra bang va du lieu.

## Chay du an

1. Khoi dong Apache va MySQL trong XAMPP.
2. Dam bao database co ten `flyhigh`.
3. Chay:

```bash
C:\xampp\php\php.exe -S localhost:8000
```

Mo `http://localhost:8000`.

## Database da kiem tra

Database `flyhigh` ket noi thanh cong va co 27 bang, gom `users`, `roles`, `tours`, `tour_departures`, `bookings` va `payments`.

Model da dung dung schema hien tai:

- User: `full_name`, `role_id`, `email`, `password`, `status`.
- Tour: `name`, `destination_id`, `description`, `status`.

## Luong hien tai

Trang chu -> dang ky/dang nhap -> phan quyen -> danh sach tour -> chi tiet tour -> admin dashboard.

PHP XAMPP 8.0 da duoc kiem tra syntax cho toan bo file PHP.
