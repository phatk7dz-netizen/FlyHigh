-- Chỉ dùng để thử luồng đặt tour trên môi trường phát triển.
START TRANSACTION;

INSERT INTO categories (name)
SELECT 'Tour trong nước' WHERE NOT EXISTS (SELECT 1 FROM categories WHERE name = 'Tour trong nước');
SET @demo_category_id = (SELECT MIN(id) FROM categories WHERE name = 'Tour trong nước');

INSERT INTO destinations (name, description)
SELECT 'Đà Nẵng', 'Thành phố biển miền Trung.'
WHERE NOT EXISTS (SELECT 1 FROM destinations WHERE name = 'Đà Nẵng');
SET @demo_destination_id = (SELECT MIN(id) FROM destinations WHERE name = 'Đà Nẵng');

INSERT INTO tours (category_id, destination_id, name, duration_days, description, included_services, excluded_services)
SELECT @demo_category_id, @demo_destination_id, '[Demo] Đà Nẵng – Hội An 3 ngày', 3,
       'Khám phá bãi biển Mỹ Khê và phố cổ Hội An trong chuyến đi ba ngày.',
       'Khách sạn hai đêm và xe đưa đón theo lịch trình.', 'Chi phí cá nhân.'
WHERE NOT EXISTS (SELECT 1 FROM tours WHERE name = '[Demo] Đà Nẵng – Hội An 3 ngày');
SET @demo_tour_id = (SELECT MIN(id) FROM tours WHERE name = '[Demo] Đà Nẵng – Hội An 3 ngày');

INSERT INTO tour_itineraries (tour_id, day_number, title)
SELECT @demo_tour_id, days.day_number, days.title
FROM (
    SELECT 1 AS day_number, 'Đón khách và tham quan biển Mỹ Khê' AS title
    UNION ALL SELECT 2, 'Khám phá phố cổ Hội An'
    UNION ALL SELECT 3, 'Tham quan tự do và kết thúc tour'
) days
WHERE NOT EXISTS (
    SELECT 1 FROM tour_itineraries i WHERE i.tour_id = @demo_tour_id AND i.day_number = days.day_number
);

INSERT INTO tour_departures (tour_id, departure_date, return_date, capacity, adult_price, child_price, booking_deadline)
SELECT @demo_tour_id, schedule.departure_date, DATE_ADD(schedule.departure_date, INTERVAL 2 DAY),
       20, 3290000, 2490000, DATE_SUB(schedule.departure_date, INTERVAL 1 DAY)
FROM (
    SELECT DATE_ADD(CURDATE(), INTERVAL 14 DAY) AS departure_date
    UNION ALL SELECT DATE_ADD(CURDATE(), INTERVAL 28 DAY)
) schedule
WHERE NOT EXISTS (
    SELECT 1 FROM tour_departures d WHERE d.tour_id = @demo_tour_id AND d.departure_date = schedule.departure_date
);

COMMIT;
