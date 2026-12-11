-- Add eight bookable tours across the four destinations already used by FlyHigh.
-- Re-running this file does not duplicate tours, itineraries, images, or departures.
SET NAMES utf8mb4;
START TRANSACTION;

INSERT INTO tours (category_id, destination_id, name, duration_days, description, included_services, excluded_services, notes, status)
SELECT category.id, destination.id, tour.name, tour.duration_days, tour.description,
       tour.included_services, tour.excluded_services, tour.notes, 'active'
FROM (
    SELECT 'Tour trong nuoc' AS category_name, 'Hạ Long' AS destination_name,
           'Hạ Long 2 ngày 1 đêm: Du thuyền và hang động' AS name, 2 AS duration_days,
           'Tận hưởng chuyến đi ngắn ngày trên vịnh Hạ Long với thời gian ngắm cảnh, nghỉ đêm và khám phá hang động theo lịch trình. Hành trình phù hợp cho kỳ nghỉ cuối tuần hoặc chuyến đi cần ít ngày.' AS description,
           'Xe theo chương trình, lưu trú một đêm, các bữa ăn theo lịch trình và vé tham quan được ghi trong chương trình tour.' AS included_services,
           'Chi phí cá nhân, đồ uống riêng và dịch vụ không nêu trong mục bao gồm.' AS excluded_services,
           'Hoạt động trên vịnh có thể điều chỉnh theo điều kiện thời tiết và hướng dẫn của đơn vị khai thác.' AS notes,
           2890000 AS adult_price, 2190000 AS child_price,
           'https://images.unsplash.com/photo-1528127269322-539801943592?w=1200' AS image_url
    UNION ALL SELECT 'Tour trong nuoc', 'Hạ Long', 'Hạ Long 3 ngày: Biển, hang động và nhịp phố', 3,
           'Dành ba ngày để khám phá vịnh, thư giãn bên bờ biển và tìm hiểu thêm đời sống thành phố Hạ Long. Lịch trình cân bằng giữa thời gian tham quan và khoảng nghỉ.',
           'Xe theo chương trình, lưu trú hai đêm, các bữa ăn theo lịch trình và vé tham quan được ghi trong chương trình tour.',
           'Chi phí cá nhân, đồ uống riêng và dịch vụ không nêu trong mục bao gồm.',
           'Thứ tự tham quan có thể thay đổi để phù hợp với thời tiết và tình hình vận hành tại điểm đến.',
           4290000, 3290000, 'https://images.unsplash.com/photo-1501785888041-af3ef285b470?w=1200'
    UNION ALL SELECT 'Tour trong nuoc', 'Hội An', 'Đà Nẵng – Hội An 3 ngày: Biển và phố cổ', 3,
           'Kết hợp khoảng thời gian nghỉ bên biển Đà Nẵng với những buổi dạo bộ tại phố cổ Hội An. Chuyến đi ba ngày dành chỗ cho khám phá địa phương và thư giãn.',
           'Xe theo chương trình, lưu trú hai đêm, các bữa ăn theo lịch trình và vé tham quan được ghi trong chương trình tour.',
           'Chi phí cá nhân, đồ uống riêng và dịch vụ không nêu trong mục bao gồm.',
           'Một số khu vực phố cổ hạn chế phương tiện; vui lòng theo hướng dẫn của trưởng đoàn khi tham quan.',
           4990000, 3790000, 'https://images.unsplash.com/photo-1559592413-7cec4d0cae2b?w=1200'
    UNION ALL SELECT 'Tour trong nuoc', 'Hội An', 'Hội An 2 ngày: Phố cổ và làng quê ven sông', 2,
           'Một chuyến đi ngắn để cảm nhận vẻ yên bình của Hội An qua những con phố nhỏ, không gian ven sông và các hoạt động tìm hiểu nghề truyền thống.',
           'Xe theo chương trình, lưu trú một đêm, các bữa ăn theo lịch trình và vé tham quan được ghi trong chương trình tour.',
           'Chi phí cá nhân, đồ uống riêng và dịch vụ không nêu trong mục bao gồm.',
           'Hoạt động ngoài trời có thể đổi thứ tự theo thời tiết; vui lòng kiểm tra giờ tập trung trong lịch khởi hành.',
           3290000, 2490000, 'https://images.unsplash.com/photo-1510414842594-a61c69b5ae57?w=1200'
    UNION ALL SELECT 'Tour trong nuoc', 'Sa Pa', 'Sa Pa 4 ngày: Fansipan và sắc màu bản làng', 4,
           'Mở rộng hành trình Sa Pa với thời gian khám phá cảnh núi, các điểm tham quan vùng cao và trải nghiệm bản làng. Bốn ngày giúp chuyến đi có nhịp độ thư thả hơn.',
           'Xe theo chương trình, lưu trú ba đêm, các bữa ăn theo lịch trình và vé tham quan được ghi trong chương trình tour.',
           'Chi phí cá nhân, đồ uống riêng và dịch vụ không nêu trong mục bao gồm.',
           'Vé dịch vụ đặc thù được liệt kê riêng trong lịch trình; thời tiết vùng núi có thể làm thay đổi hoạt động ngoài trời.',
           5990000, 4490000, 'https://images.unsplash.com/photo-1464822759023-fed622ff2c3b?w=1200'
    UNION ALL SELECT 'Tour trong nuoc', 'Sa Pa', 'Sa Pa 2 ngày: Trekking Lao Chải – Tả Van', 2,
           'Hành trình ngắn dành cho du khách muốn đi bộ qua cảnh quan thung lũng và tìm hiểu cuộc sống tại các bản vùng Sa Pa cùng người hướng dẫn địa phương.',
           'Xe theo chương trình, lưu trú một đêm, hướng dẫn viên và các bữa ăn theo lịch trình.',
           'Chi phí cá nhân, đồ uống riêng và dịch vụ không nêu trong mục bao gồm.',
           'Đường đi bộ có thể trơn hoặc dốc. Hãy chọn giày phù hợp và báo trước nếu cần hỗ trợ di chuyển.',
           3190000, 2390000, 'https://images.unsplash.com/photo-1501785888041-af3ef285b470?w=1200'
    UNION ALL SELECT 'Tour bien dao', 'Phú Quốc', 'Phú Quốc 3 ngày: Nam đảo và trải nghiệm biển', 3,
           'Khám phá cảnh quan phía nam đảo, dành thời gian bên biển và lựa chọn hoạt động phù hợp với nhịp nghỉ của bạn trong chuyến đi ba ngày.',
           'Xe theo chương trình, lưu trú hai đêm, các bữa ăn theo lịch trình và vé tham quan được ghi trong chương trình tour.',
           'Chi phí cá nhân, đồ uống riêng và dịch vụ không nêu trong mục bao gồm.',
           'Hoạt động biển phụ thuộc thời tiết và điều kiện an toàn tại điểm đến; vui lòng làm theo hướng dẫn của nhân viên.',
           6290000, 4690000, 'https://images.unsplash.com/photo-1500375592092-40eb2168fd21?w=1200'
    UNION ALL SELECT 'Tour nghi duong', 'Phú Quốc', 'Phú Quốc 5 ngày: Nghỉ dưỡng và khám phá đảo', 5,
           'Kỳ nghỉ năm ngày để kết hợp thời gian thư giãn với các điểm tham quan trên đảo. Lịch trình có khoảng trống để du khách nghỉ ngơi và tự chọn hoạt động phù hợp.',
           'Xe theo chương trình, lưu trú bốn đêm, các bữa ăn theo lịch trình và vé tham quan được ghi trong chương trình tour.',
           'Chi phí cá nhân, đồ uống riêng và dịch vụ không nêu trong mục bao gồm.',
           'Vui lòng kiểm tra các hoạt động tự chọn và dịch vụ bao gồm trước khi đặt tour.',
           9290000, 6990000, 'https://images.unsplash.com/photo-1510414842594-a61c69b5ae57?w=1200'
) AS tour
JOIN categories AS category ON category.name = tour.category_name
JOIN destinations AS destination ON destination.name = tour.destination_name
WHERE NOT EXISTS (SELECT 1 FROM tours existing WHERE existing.name = tour.name);

INSERT INTO tour_itineraries (tour_id, day_number, title, description)
SELECT tour.id, itinerary.day_number, itinerary.title, itinerary.description
FROM (
    SELECT 'Hạ Long 2 ngày 1 đêm: Du thuyền và hang động' AS tour_name, 1 AS day_number, 'Khởi hành và khám phá vịnh' AS title,
           'Đón khách theo điểm hẹn, di chuyển đến Hạ Long và làm thủ tục lên tàu. Tham quan theo tuyến được xác nhận trong ngày, dùng bữa và nghỉ đêm theo chương trình.' AS description
    UNION ALL SELECT 'Hạ Long 2 ngày 1 đêm: Du thuyền và hang động', 2, 'Tham quan và trở về',
           'Dùng bữa sáng, tiếp tục hoạt động trên vịnh theo điều kiện thực tế. Trả phòng, trở về điểm hẹn và kết thúc hành trình.'
    UNION ALL SELECT 'Hạ Long 3 ngày: Biển, hang động và nhịp phố', 1, 'Đến Hạ Long và nhận phòng',
           'Di chuyển đến Hạ Long, nhận phòng và làm quen với khu vực lưu trú. Buổi chiều nghỉ ngơi hoặc tham quan theo chương trình.'
    UNION ALL SELECT 'Hạ Long 3 ngày: Biển, hang động và nhịp phố', 2, 'Khám phá cảnh quan vịnh',
           'Tham gia tuyến tham quan vịnh và các điểm dừng theo lịch được xác nhận. Dùng bữa và nghỉ ngơi theo sắp xếp của tour.'
    UNION ALL SELECT 'Hạ Long 3 ngày: Biển, hang động và nhịp phố', 3, 'Tự do ngắn và trở về',
           'Dùng bữa sáng, dành thời gian tham quan gần khu vực lưu trú nếu lịch trình cho phép, sau đó trả phòng và trở về.'
    UNION ALL SELECT 'Đà Nẵng – Hội An 3 ngày: Biển và phố cổ', 1, 'Đến Đà Nẵng và tham quan thành phố',
           'Đón khách, tham quan một số điểm trong thành phố theo chương trình và nhận phòng nghỉ.'
    UNION ALL SELECT 'Đà Nẵng – Hội An 3 ngày: Biển và phố cổ', 2, 'Khám phá Hội An',
           'Di chuyển đến Hội An, dạo phố cổ và tìm hiểu các điểm tham quan theo lịch. Trở về nơi lưu trú theo giờ hẹn.'
    UNION ALL SELECT 'Đà Nẵng – Hội An 3 ngày: Biển và phố cổ', 3, 'Nghỉ ngơi và kết thúc tour',
           'Dùng bữa sáng, trả phòng và tham quan ngắn theo thời gian còn lại trước khi ra điểm hẹn trở về.'
    UNION ALL SELECT 'Hội An 2 ngày: Phố cổ và làng quê ven sông', 1, 'Dạo phố cổ Hội An',
           'Đến Hội An, nhận phòng và tham quan phố cổ cùng hướng dẫn viên. Tìm hiểu kiến trúc, nếp sống và các điểm dừng trong chương trình.'
    UNION ALL SELECT 'Hội An 2 ngày: Phố cổ và làng quê ven sông', 2, 'Trải nghiệm vùng ven và trở về',
           'Tham gia hoạt động tại khu vực ven sông theo lịch trình, dùng bữa và trở về điểm hẹn.'
    UNION ALL SELECT 'Sa Pa 4 ngày: Fansipan và sắc màu bản làng', 1, 'Đến Sa Pa',
           'Khởi hành đến Sa Pa, nhận phòng và nghỉ ngơi. Thời gian còn lại dành cho tham quan khu vực trung tâm theo lịch.'
    UNION ALL SELECT 'Sa Pa 4 ngày: Fansipan và sắc màu bản làng', 2, 'Khám phá cảnh quan vùng cao',
           'Tham quan các điểm ngắm cảnh và bản làng theo chương trình. Hoạt động trong ngày được sắp xếp phù hợp với điều kiện thời tiết.'
    UNION ALL SELECT 'Sa Pa 4 ngày: Fansipan và sắc màu bản làng', 3, 'Trải nghiệm Fansipan',
           'Tham quan khu vực Fansipan theo dịch vụ đã chọn và thông tin ghi trên lịch khởi hành. Trở về nơi lưu trú nghỉ ngơi.'
    UNION ALL SELECT 'Sa Pa 4 ngày: Fansipan và sắc màu bản làng', 4, 'Tạm biệt Sa Pa',
           'Dùng bữa sáng, trả phòng và trở về điểm hẹn. Kết thúc chuyến đi.'
    UNION ALL SELECT 'Sa Pa 2 ngày: Trekking Lao Chải – Tả Van', 1, 'Đi bộ khám phá thung lũng',
           'Gặp hướng dẫn viên địa phương và bắt đầu tuyến đi bộ theo điều kiện thực tế. Dừng nghỉ, tìm hiểu cảnh quan và đời sống tại bản.'
    UNION ALL SELECT 'Sa Pa 2 ngày: Trekking Lao Chải – Tả Van', 2, 'Tham quan và trở về',
           'Tiếp tục hoạt động theo tuyến được xác nhận, dùng bữa và trở về điểm hẹn.'
    UNION ALL SELECT 'Phú Quốc 3 ngày: Nam đảo và trải nghiệm biển', 1, 'Đến đảo và nhận phòng',
           'Đón khách, di chuyển về nơi lưu trú và tham quan gần khu vực theo thời gian cho phép.'
    UNION ALL SELECT 'Phú Quốc 3 ngày: Nam đảo và trải nghiệm biển', 2, 'Khám phá phía nam đảo',
           'Tham quan các điểm phía nam đảo và nghỉ bên biển theo chương trình. Hoạt động trên biển tuân theo hướng dẫn an toàn tại điểm đến.'
    UNION ALL SELECT 'Phú Quốc 3 ngày: Nam đảo và trải nghiệm biển', 3, 'Kết thúc hành trình',
           'Dùng bữa sáng, trả phòng và di chuyển ra điểm hẹn kết thúc tour.'
    UNION ALL SELECT 'Phú Quốc 5 ngày: Nghỉ dưỡng và khám phá đảo', 1, 'Đến Phú Quốc',
           'Đón khách, nhận phòng và nghỉ ngơi sau hành trình di chuyển.'
    UNION ALL SELECT 'Phú Quốc 5 ngày: Nghỉ dưỡng và khám phá đảo', 2, 'Tham quan phía nam đảo',
           'Khám phá một số điểm phía nam đảo theo lịch trình và dành thời gian nghỉ bên biển.'
    UNION ALL SELECT 'Phú Quốc 5 ngày: Nghỉ dưỡng và khám phá đảo', 3, 'Ngày trải nghiệm tự chọn',
           'Tham gia hoạt động theo chương trình hoặc tự do nghỉ ngơi. Các dịch vụ tự chọn được tính theo thông tin tour.'
    UNION ALL SELECT 'Phú Quốc 5 ngày: Nghỉ dưỡng và khám phá đảo', 4, 'Khám phá phía bắc đảo',
           'Tham quan các điểm phía bắc đảo theo tuyến được xác nhận và trở về nơi lưu trú.'
    UNION ALL SELECT 'Phú Quốc 5 ngày: Nghỉ dưỡng và khám phá đảo', 5, 'Trả phòng và kết thúc tour',
           'Dùng bữa sáng, trả phòng và di chuyển ra điểm hẹn.'
) AS itinerary
JOIN tours AS tour ON tour.name = itinerary.tour_name AND tour.status = 'active'
WHERE NOT EXISTS (
    SELECT 1 FROM tour_itineraries existing
    WHERE existing.tour_id = tour.id AND existing.day_number = itinerary.day_number
);

INSERT INTO tour_images (tour_id, image_url, is_primary)
SELECT tour.id, image.image_url, 1
FROM (
    SELECT 'Hạ Long 2 ngày 1 đêm: Du thuyền và hang động' AS tour_name, 'https://images.unsplash.com/photo-1528127269322-539801943592?w=1200' AS image_url
    UNION ALL SELECT 'Hạ Long 3 ngày: Biển, hang động và nhịp phố', 'https://images.unsplash.com/photo-1501785888041-af3ef285b470?w=1200'
    UNION ALL SELECT 'Đà Nẵng – Hội An 3 ngày: Biển và phố cổ', 'https://images.unsplash.com/photo-1559592413-7cec4d0cae2b?w=1200'
    UNION ALL SELECT 'Hội An 2 ngày: Phố cổ và làng quê ven sông', 'https://images.unsplash.com/photo-1510414842594-a61c69b5ae57?w=1200'
    UNION ALL SELECT 'Sa Pa 4 ngày: Fansipan và sắc màu bản làng', 'https://images.unsplash.com/photo-1464822759023-fed622ff2c3b?w=1200'
    UNION ALL SELECT 'Sa Pa 2 ngày: Trekking Lao Chải – Tả Van', 'https://images.unsplash.com/photo-1501785888041-af3ef285b470?w=1200'
    UNION ALL SELECT 'Phú Quốc 3 ngày: Nam đảo và trải nghiệm biển', 'https://images.unsplash.com/photo-1500375592092-40eb2168fd21?w=1200'
    UNION ALL SELECT 'Phú Quốc 5 ngày: Nghỉ dưỡng và khám phá đảo', 'https://images.unsplash.com/photo-1510414842594-a61c69b5ae57?w=1200'
) AS image
JOIN tours AS tour ON tour.name = image.tour_name AND tour.status = 'active'
WHERE NOT EXISTS (SELECT 1 FROM tour_images existing WHERE existing.tour_id = tour.id);

INSERT INTO tour_departures (tour_id, departure_date, return_date, capacity, adult_price, child_price, status, booked_seats, min_participants, booking_deadline)
SELECT tour.id, schedule.departure_date,
       DATE_ADD(schedule.departure_date, INTERVAL (tour.duration_days - 1) DAY),
       24, price.adult_price, price.child_price, 'open', 0, 1,
       DATE_SUB(schedule.departure_date, INTERVAL 1 DAY)
FROM (
    SELECT 'Hạ Long 2 ngày 1 đêm: Du thuyền và hang động' AS tour_name, 2890000 AS adult_price, 2190000 AS child_price
    UNION ALL SELECT 'Hạ Long 3 ngày: Biển, hang động và nhịp phố', 4290000, 3290000
    UNION ALL SELECT 'Đà Nẵng – Hội An 3 ngày: Biển và phố cổ', 4990000, 3790000
    UNION ALL SELECT 'Hội An 2 ngày: Phố cổ và làng quê ven sông', 3290000, 2490000
    UNION ALL SELECT 'Sa Pa 4 ngày: Fansipan và sắc màu bản làng', 5990000, 4490000
    UNION ALL SELECT 'Sa Pa 2 ngày: Trekking Lao Chải – Tả Van', 3190000, 2390000
    UNION ALL SELECT 'Phú Quốc 3 ngày: Nam đảo và trải nghiệm biển', 6290000, 4690000
    UNION ALL SELECT 'Phú Quốc 5 ngày: Nghỉ dưỡng và khám phá đảo', 9290000, 6990000
) AS price
JOIN tours AS tour ON tour.name = price.tour_name AND tour.status = 'active'
CROSS JOIN (
    SELECT DATE_ADD(CURDATE(), INTERVAL 21 DAY) AS departure_date
    UNION ALL SELECT DATE_ADD(CURDATE(), INTERVAL 42 DAY)
) AS schedule
WHERE NOT EXISTS (SELECT 1 FROM tour_departures existing WHERE existing.tour_id = tour.id);

COMMIT;
