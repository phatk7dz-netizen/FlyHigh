-- Restore Vietnamese accents on the existing FlyHigh demo catalog.
-- The original text and row must match before a field is changed.
SET NAMES utf8mb4;
START TRANSACTION;

UPDATE destinations
SET description = IF(BINARY description = BINARY 'Di san thien nhien the gioi voi hang nghin dao da voi, hang dong va lang chai tren vinh.', 'Di sản thiên nhiên thế giới với hàng nghìn đảo đá vôi, hang động và làng chài trên vịnh.', description),
    name = IF(BINARY name = BINARY 'Ha Long', 'Hạ Long', name)
WHERE id = 1 AND BINARY name = BINARY 'Ha Long';

UPDATE destinations
SET description = IF(BINARY description = BINARY 'Pho co ven song Hoai, noi bat voi kien truc xua, am thuc dia phuong va nhung dem den long.', 'Phố cổ ven sông Hoài, nổi bật với kiến trúc xưa, ẩm thực địa phương và những đêm đèn lồng.', description),
    name = IF(BINARY name = BINARY 'Hoi An', 'Hội An', name)
WHERE id = 2 AND BINARY name = BINARY 'Hoi An';

UPDATE destinations
SET description = IF(BINARY description = BINARY 'Vung nui Tay Bac voi ruong bac thang, ban lang va khi hau mat me quanh nam.', 'Vùng núi Tây Bắc với ruộng bậc thang, bản làng và khí hậu mát mẻ quanh năm.', description),
    name = IF(BINARY name = BINARY 'Sa Pa', 'Sa Pa', name)
WHERE id = 3 AND BINARY name = BINARY 'Sa Pa';

UPDATE destinations
SET description = IF(BINARY description = BINARY 'Dao ngoc phia Nam voi bai bien trong xanh, lang chai va cac trai nghiem tren bien.', 'Đảo ngọc phía Nam với bãi biển trong xanh, làng chài và các trải nghiệm trên biển.', description),
    name = IF(BINARY name = BINARY 'Phu Quoc', 'Phú Quốc', name)
WHERE id = 4 AND BINARY name = BINARY 'Phu Quoc';

UPDATE tours
SET description = IF(BINARY description = BINARY 'Hanh trinh 3 ngay 2 dem ket hop tham quan Vinh Ha Long, hang Sung Sot va dao Titop. Du khach nghi dem tren tau, thuong thuc bua an dia phuong va ngam binh minh tren vinh.', 'Hành trình 3 ngày 2 đêm kết hợp tham quan vịnh Hạ Long, hang Sửng Sốt và đảo Ti Tốp. Du khách nghỉ đêm trên tàu, thưởng thức bữa ăn địa phương và ngắm bình minh trên vịnh.', description),
    included_services = IF(BINARY included_services = BINARY 'Xe du lich Ha Noi – Ha Long khứ hồi; 2 dem nghi (1 dem tau ngu dem, 1 dem khach san); ve tham quan theo lich trinh; huong dan vien; cac bua an ghi trong chuong trinh; nuoc uong tren xe.', 'Xe du lịch Hà Nội – Hạ Long khứ hồi; 2 đêm nghỉ (1 đêm trên tàu, 1 đêm tại khách sạn); vé tham quan theo lịch trình; hướng dẫn viên; các bữa ăn ghi trong chương trình; nước uống trên xe.', included_services),
    excluded_services = IF(BINARY excluded_services = BINARY 'Ve may bay hoac tau den Ha Noi; do uong goi rieng; chi phi ca nhan; kayak neu khong bao gom trong goi; tien tip; phu thu phong don.', 'Vé máy bay hoặc tàu đến Hà Nội; đồ uống gọi riêng; chi phí cá nhân; chèo kayak nếu gói tour không bao gồm; tiền tip; phụ thu phòng đơn.', excluded_services),
    notes = IF(BINARY notes = BINARY 'Mang theo giay to tuy than hop le va giay de bam. Lich tren vinh co the thay doi theo dieu kien thoi tiet va quy dinh cang vu. Tre em di cung can co nguoi lon giam ho.', 'Mang theo giấy tờ tùy thân hợp lệ và giày có đế bám tốt. Lịch trình trên vịnh có thể thay đổi theo thời tiết và quy định cảng vụ. Trẻ em đi cùng cần có người lớn giám hộ.', notes),
    name = IF(BINARY name = BINARY 'Ha Noi – Ha Long: Ngu dem tren vinh di san', 'Hà Nội – Hạ Long: Ngủ đêm trên vịnh di sản', name)
WHERE id = 1 AND BINARY name = BINARY 'Ha Noi – Ha Long: Ngu dem tren vinh di san';

UPDATE tours
SET description = IF(BINARY description = BINARY 'Chuong trinh 4 ngay 3 dem dua du khach qua ban dao Son Tra, Ngu Hanh Son, pho co Hoi An va mot ngay tu do ben bien My Khe.', 'Chương trình 4 ngày 3 đêm đưa du khách qua bán đảo Sơn Trà, Ngũ Hành Sơn, phố cổ Hội An và một ngày tự do bên biển Mỹ Khê.', description),
    included_services = IF(BINARY included_services = BINARY 'Xe don tra san bay Da Nang; 3 dem khach san tieu chuan 3 sao; bua sang tai khach san; ve tham quan theo lich trinh; huong dan vien; xe dua don cac diem co trong chuong trinh.', 'Xe đón trả tại sân bay Đà Nẵng; 3 đêm khách sạn tiêu chuẩn 3 sao; bữa sáng tại khách sạn; vé tham quan theo lịch trình; hướng dẫn viên; xe đưa đón các điểm có trong chương trình.', included_services),
    excluded_services = IF(BINARY excluded_services = BINARY 'Ve may bay khứ hồi; bua trua va bua toi khong neu ro; chi phi ca nhan; dich vu tam bun hoac spa; phu thu phong don; hanh ly ky gui.', 'Vé máy bay khứ hồi; bữa trưa và bữa tối không ghi trong chương trình; chi phí cá nhân; dịch vụ tắm bùn hoặc spa; phụ thu phòng đơn; hành lý ký gửi.', excluded_services),
    notes = IF(BINARY notes = BINARY 'Thong bao gio den va gio roi it nhat 3 ngay truoc chuyen di. Nen mang mu, kem chong nang va giay de di bo. Hoat dong bien phu thuoc thoi tiet.', 'Thông báo giờ đến và giờ rời đi ít nhất 3 ngày trước chuyến đi. Nên mang mũ, kem chống nắng và giày đi bộ. Hoạt động biển phụ thuộc thời tiết.', notes),
    name = IF(BINARY name = BINARY 'Da Nang – Hoi An: Pho co va bien mien Trung', 'Đà Nẵng – Hội An: Phố cổ và biển miền Trung', name)
WHERE id = 2 AND BINARY name = BINARY 'Da Nang – Hoi An: Pho co va bien mien Trung';

UPDATE tours
SET description = IF(BINARY description = BINARY 'Hanh trinh 3 ngay 2 dem kham pha trung tam Sa Pa, ban Cat Cat va cac diem ngam nui theo dieu kien thoi tiet. Du khach co thoi gian tim hieu van hoa ban dia va thu am thuc vung cao.', 'Hành trình 3 ngày 2 đêm khám phá trung tâm Sa Pa, bản Cát Cát và các điểm ngắm núi tùy theo thời tiết. Du khách có thời gian tìm hiểu văn hóa bản địa và thử ẩm thực vùng cao.', description),
    included_services = IF(BINARY included_services = BINARY 'Xe giuong nam Ha Noi – Sa Pa khứ hồi; 2 dem khach san; bua sang; huong dan vien; ve vao cac diem ghi trong lich trinh; xe trung chuyen theo chuong trinh.', 'Xe giường nằm Hà Nội – Sa Pa khứ hồi; 2 đêm khách sạn; bữa sáng; hướng dẫn viên; vé vào các điểm ghi trong lịch trình; xe trung chuyển theo chương trình.', included_services),
    excluded_services = IF(BINARY excluded_services = BINARY 'Ve cap treo Fansipan; bua an khong ghi trong chuong trinh; chi phi ca nhan; do uong; phu thu phong don; tip cho huong dan vien va lai xe.', 'Vé cáp treo Fansipan; bữa ăn không ghi trong chương trình; chi phí cá nhân; đồ uống; phụ thu phòng đơn; tiền tip cho hướng dẫn viên và lái xe.', excluded_services),
    notes = IF(BINARY notes = BINARY 'Nhiet do buoi toi co the thap, nen mang ao am va ao khoac chong mua. Cac tuyen di bo co bac da va doc, can giay co do bam tot.', 'Nhiệt độ buổi tối có thể thấp, nên mang áo ấm và áo khoác chống mưa. Các tuyến đi bộ có bậc đá và dốc, cần giày có độ bám tốt.', notes),
    name = IF(BINARY name = BINARY 'Sa Pa: Ruong bac thang va ban lang Tay Bac', 'Sa Pa: Ruộng bậc thang và bản làng Tây Bắc', name)
WHERE id = 3 AND BINARY name = BINARY 'Sa Pa: Ruong bac thang va ban lang Tay Bac';

UPDATE tours
SET description = IF(BINARY description = BINARY 'Ky nghi 4 ngay 3 dem tai Phu Quoc voi thoi gian thu gian ben bai bien, tham quan mot so diem dac trung tren dao va lua chon tour cano theo nhu cau.', 'Kỳ nghỉ 4 ngày 3 đêm tại Phú Quốc với thời gian thư giãn bên bãi biển, tham quan một số điểm đặc trưng trên đảo và lựa chọn tour ca nô theo nhu cầu.', description),
    included_services = IF(BINARY included_services = BINARY '3 dem khach san; bua sang; xe don san bay theo khung gio thong bao; huong dan vien cho cac ngay tham quan; ve cac diem co trong lich trinh.', '3 đêm khách sạn; bữa sáng; xe đón sân bay theo khung giờ thông báo; hướng dẫn viên cho các ngày tham quan; vé các điểm có trong lịch trình.', included_services),
    excluded_services = IF(BINARY excluded_services = BINARY 'Ve may bay; tour cano va lan ngam san ho neu khong chon them; bua toi; do uong; chi phi ca nhan; phu thu phong don; hanh ly ky gui.', 'Vé máy bay; tour ca nô và lặn ngắm san hô nếu không chọn thêm; bữa tối; đồ uống; chi phí cá nhân; phụ thu phòng đơn; hành lý ký gửi.', excluded_services),
    notes = IF(BINARY notes = BINARY 'Cung cap thong tin chuyen bay khi dat tour. Hoat dong tau bien co the doi gio hoac huy neu thoi tiet xau. Tuan thu huong dan an toan tai bai bien.', 'Cung cấp thông tin chuyến bay khi đặt tour. Hoạt động tàu biển có thể đổi giờ hoặc hủy nếu thời tiết xấu. Tuân thủ hướng dẫn an toàn tại bãi biển.', notes),
    name = IF(BINARY name = BINARY 'Phu Quoc: Bien xanh va trai nghiem dao', 'Phú Quốc: Biển xanh và trải nghiệm đảo', name)
WHERE id = 4 AND BINARY name = BINARY 'Phu Quoc: Bien xanh va trai nghiem dao';

UPDATE tour_itineraries
SET description = IF(BINARY description = BINARY 'Khoi hanh tu Ha Noi, dung nghi tren duong. Den Ha Long, dung bua trua, lam thu tuc len tau va nghe pho bien quy dinh an toan. Buoi chieu tham quan vinh, dung bua toi va nghi dem tren tau.', 'Khởi hành từ Hà Nội, dừng nghỉ trên đường. Đến Hạ Long, dùng bữa trưa, làm thủ tục lên tàu và nghe phổ biến quy định an toàn. Buổi chiều tham quan vịnh, dùng bữa tối và nghỉ đêm trên tàu.', description),
    title = IF(BINARY title = BINARY 'Ha Noi – Ha Long – len tau', 'Hà Nội – Hạ Long – lên tàu', title)
WHERE tour_id = 1 AND day_number = 1 AND BINARY title = BINARY 'Ha Noi – Ha Long – len tau'
  AND EXISTS (SELECT 1 FROM tours WHERE id = 1 AND BINARY name = BINARY 'Hà Nội – Hạ Long: Ngủ đêm trên vịnh di sản');

UPDATE tour_itineraries
SET description = IF(BINARY description = BINARY 'Don binh minh tren vinh va dung bua sang. Tham quan hang Sung Sot, sau do ghe dao Titop de tam bien hoac len diem ngam canh neu thoi tiet cho phep. Tro lai tau, thu gian va nghi dem.', 'Đón bình minh trên vịnh và dùng bữa sáng. Tham quan hang Sửng Sốt, sau đó ghé đảo Ti Tốp để tắm biển hoặc lên điểm ngắm cảnh nếu thời tiết cho phép. Trở lại tàu, thư giãn và nghỉ đêm.', description),
    title = IF(BINARY title = BINARY 'Hang Sung Sot – dao Titop', 'Hang Sửng Sốt – đảo Ti Tốp', title)
WHERE tour_id = 1 AND day_number = 2 AND BINARY title = BINARY 'Hang Sung Sot – dao Titop'
  AND EXISTS (SELECT 1 FROM tours WHERE id = 1 AND BINARY name = BINARY 'Hà Nội – Hạ Long: Ngủ đêm trên vịnh di sản');

UPDATE tour_itineraries
SET description = IF(BINARY description = BINARY 'Dung bua sang, lam thu tuc roi tau va ghe tham mot diem tren tuyen ve neu dieu kien thuc te phu hop. Ket thuc chuong trinh tai Ha Noi vao buoi chieu.', 'Dùng bữa sáng, làm thủ tục rời tàu và ghé thăm một điểm trên tuyến về nếu điều kiện thực tế phù hợp. Kết thúc chương trình tại Hà Nội vào buổi chiều.', description),
    title = IF(BINARY title = BINARY 'Ha Long – Ha Noi', 'Hạ Long – Hà Nội', title)
WHERE tour_id = 1 AND day_number = 3 AND BINARY title = BINARY 'Ha Long – Ha Noi'
  AND EXISTS (SELECT 1 FROM tours WHERE id = 1 AND BINARY name = BINARY 'Hà Nội – Hạ Long: Ngủ đêm trên vịnh di sản');

UPDATE tour_itineraries
SET description = IF(BINARY description = BINARY 'Don khach tai san bay Da Nang theo gio da thong nhat. Nhan phong khach san, nghi ngoi va tu do kham pha am thuc quanh khu vuc luu tru.', 'Đón khách tại sân bay Đà Nẵng theo giờ đã thống nhất. Nhận phòng khách sạn, nghỉ ngơi và tự do khám phá ẩm thực quanh khu vực lưu trú.', description),
    title = IF(BINARY title = BINARY 'Den Da Nang – nhan phong', 'Đến Đà Nẵng – nhận phòng', title)
WHERE tour_id = 2 AND day_number = 1 AND BINARY title = BINARY 'Den Da Nang – nhan phong'
  AND EXISTS (SELECT 1 FROM tours WHERE id = 2 AND BINARY name = BINARY 'Đà Nẵng – Hội An: Phố cổ và biển miền Trung');

UPDATE tour_itineraries
SET description = IF(BINARY description = BINARY 'Tham quan Ngu Hanh Son va cac lang nghe trong khu vuc. Buoi chieu di Hoi An, dao bo cac tuyen pho co va tu do dung bua toi. Tro ve Da Nang nghi dem.', 'Tham quan Ngũ Hành Sơn và các làng nghề trong khu vực. Buổi chiều đi Hội An, dạo bộ trên các tuyến phố cổ và tự do dùng bữa tối. Trở về Đà Nẵng nghỉ đêm.', description),
    title = IF(BINARY title = BINARY 'Ngu Hanh Son – pho co Hoi An', 'Ngũ Hành Sơn – phố cổ Hội An', title)
WHERE tour_id = 2 AND day_number = 2 AND BINARY title = BINARY 'Ngu Hanh Son – pho co Hoi An'
  AND EXISTS (SELECT 1 FROM tours WHERE id = 2 AND BINARY name = BINARY 'Đà Nẵng – Hội An: Phố cổ và biển miền Trung');

UPDATE tour_itineraries
SET description = IF(BINARY description = BINARY 'Tham quan ban dao Son Tra theo tuyen duoc phep. Buoi chieu nghi ngoi hoac tam bien My Khe. Khach tu tuc bua toi va co the tham quan thanh pho ve dem.', 'Tham quan bán đảo Sơn Trà theo tuyến được phép. Buổi chiều nghỉ ngơi hoặc tắm biển Mỹ Khê. Khách tự túc bữa tối và có thể tham quan thành phố về đêm.', description),
    title = IF(BINARY title = BINARY 'Ban dao Son Tra – bien My Khe', 'Bán đảo Sơn Trà – biển Mỹ Khê', title)
WHERE tour_id = 2 AND day_number = 3 AND BINARY title = BINARY 'Ban dao Son Tra – bien My Khe'
  AND EXISTS (SELECT 1 FROM tours WHERE id = 2 AND BINARY name = BINARY 'Đà Nẵng – Hội An: Phố cổ và biển miền Trung');

UPDATE tour_itineraries
SET description = IF(BINARY description = BINARY 'Dung bua sang, tra phong va xe dua ra san bay theo gio bay. Ket thuc chuong trinh.', 'Dùng bữa sáng, trả phòng và ra sân bay theo giờ bay. Kết thúc chương trình.', description),
    title = IF(BINARY title = BINARY 'Da Nang – tra phong', 'Đà Nẵng – trả phòng', title)
WHERE tour_id = 2 AND day_number = 4 AND BINARY title = BINARY 'Da Nang – tra phong'
  AND EXISTS (SELECT 1 FROM tours WHERE id = 2 AND BINARY name = BINARY 'Đà Nẵng – Hội An: Phố cổ và biển miền Trung');

UPDATE tour_itineraries
SET description = IF(BINARY description = BINARY 'Di xe tu Ha Noi den Sa Pa, dung nghi tren duong. Den noi, nhan phong va tham quan khu vuc trung tam neu thoi gian cho phep.', 'Đi xe từ Hà Nội đến Sa Pa, dừng nghỉ trên đường. Đến nơi, nhận phòng và tham quan khu vực trung tâm nếu thời gian cho phép.', description),
    title = IF(BINARY title = BINARY 'Ha Noi – Sa Pa', 'Hà Nội – Sa Pa', title)
WHERE tour_id = 3 AND day_number = 1 AND BINARY title = BINARY 'Ha Noi – Sa Pa'
  AND EXISTS (SELECT 1 FROM tours WHERE id = 3 AND BINARY name = BINARY 'Sa Pa: Ruộng bậc thang và bản làng Tây Bắc');

UPDATE tour_itineraries
SET description = IF(BINARY description = BINARY 'Tham quan ban Cat Cat, tim hieu doi song va nghe truyen thong dia phuong. Buoi chieu tu do tham quan nha tho da va cho Sa Pa.', 'Tham quan bản Cát Cát, tìm hiểu đời sống và nghề truyền thống địa phương. Buổi chiều tự do tham quan nhà thờ đá và chợ Sa Pa.', description),
    title = IF(BINARY title = BINARY 'Ban Cat Cat – trung tam Sa Pa', 'Bản Cát Cát – trung tâm Sa Pa', title)
WHERE tour_id = 3 AND day_number = 2 AND BINARY title = BINARY 'Ban Cat Cat – trung tam Sa Pa'
  AND EXISTS (SELECT 1 FROM tours WHERE id = 3 AND BINARY name = BINARY 'Sa Pa: Ruộng bậc thang và bản làng Tây Bắc');

UPDATE tour_itineraries
SET description = IF(BINARY description = BINARY 'Dung bua sang, tra phong. Tham quan diem ngam canh gan trung tam theo tinh hinh thoi tiet, sau do len xe tro ve Ha Noi.', 'Dùng bữa sáng, trả phòng. Tham quan điểm ngắm cảnh gần trung tâm tùy tình hình thời tiết, sau đó lên xe trở về Hà Nội.', description),
    title = IF(BINARY title = BINARY 'Sa Pa – Ha Noi', 'Sa Pa – Hà Nội', title)
WHERE tour_id = 3 AND day_number = 3 AND BINARY title = BINARY 'Sa Pa – Ha Noi'
  AND EXISTS (SELECT 1 FROM tours WHERE id = 3 AND BINARY name = BINARY 'Sa Pa: Ruộng bậc thang và bản làng Tây Bắc');

UPDATE tour_itineraries
SET description = IF(BINARY description = BINARY 'Don khach tai san bay theo thong tin chuyen bay. Nhan phong, nghi ngoi va tu do tham quan khu vuc gan khach san.', 'Đón khách tại sân bay theo thông tin chuyến bay. Nhận phòng, nghỉ ngơi và tự do tham quan khu vực gần khách sạn.', description),
    title = IF(BINARY title = BINARY 'Den Phu Quoc – nhan phong', 'Đến Phú Quốc – nhận phòng', title)
WHERE tour_id = 4 AND day_number = 1 AND BINARY title = BINARY 'Den Phu Quoc – nhan phong'
  AND EXISTS (SELECT 1 FROM tours WHERE id = 4 AND BINARY name = BINARY 'Phú Quốc: Biển xanh và trải nghiệm đảo');

UPDATE tour_itineraries
SET description = IF(BINARY description = BINARY 'Tham quan mot so diem o Nam dao theo lich trinh xac nhan truoc chuyen di. Co thoi gian nghi tai bai bien va thuong thuc am thuc dia phuong.', 'Tham quan một số điểm ở Nam đảo theo lịch trình xác nhận trước chuyến đi. Có thời gian nghỉ tại bãi biển và thưởng thức ẩm thực địa phương.', description),
    title = IF(BINARY title = BINARY 'Kham pha Nam dao', 'Khám phá Nam đảo', title)
WHERE tour_id = 4 AND day_number = 2 AND BINARY title = BINARY 'Kham pha Nam dao'
  AND EXISTS (SELECT 1 FROM tours WHERE id = 4 AND BINARY name = BINARY 'Phú Quốc: Biển xanh và trải nghiệm đảo');

UPDATE tour_itineraries
SET description = IF(BINARY description = BINARY 'Khach co the nghi ngoi tai bai bien hoac dang ky tour cano rieng neu thoi tiet va lich van hanh cho phep. Cac dich vu phat sinh tinh phi rieng.', 'Khách có thể nghỉ ngơi tại bãi biển hoặc đăng ký tour ca nô riêng nếu thời tiết và lịch vận hành cho phép. Các dịch vụ phát sinh được tính phí riêng.', description),
    title = IF(BINARY title = BINARY 'Ngay tu do hoac trai nghiem bien', 'Ngày tự do hoặc trải nghiệm biển', title)
WHERE tour_id = 4 AND day_number = 3 AND BINARY title = BINARY 'Ngay tu do hoac trai nghiem bien'
  AND EXISTS (SELECT 1 FROM tours WHERE id = 4 AND BINARY name = BINARY 'Phú Quốc: Biển xanh và trải nghiệm đảo');

UPDATE tour_itineraries
SET description = IF(BINARY description = BINARY 'Dung bua sang, tra phong va xe dua ra san bay theo gio bay. Ket thuc chuong trinh.', 'Dùng bữa sáng, trả phòng và ra sân bay theo giờ bay. Kết thúc chương trình.', description),
    title = IF(BINARY title = BINARY 'Phu Quoc – tra phong', 'Phú Quốc – trả phòng', title)
WHERE tour_id = 4 AND day_number = 4 AND BINARY title = BINARY 'Phu Quoc – tra phong'
  AND EXISTS (SELECT 1 FROM tours WHERE id = 4 AND BINARY name = BINARY 'Phú Quốc: Biển xanh và trải nghiệm đảo');

COMMIT;
