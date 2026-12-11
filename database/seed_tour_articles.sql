-- Bài viết giới thiệu các hành trình đang có trên FlyHigh.
-- Chạy lặp lại an toàn: bài có cùng tiêu đề sẽ không bị thêm lần nữa.
SET NAMES utf8mb4;
START TRANSACTION;

INSERT INTO posts (author_id, title, thumbnail, summary, content, status)
SELECT author.id, article.title, article.thumbnail, article.summary, article.content, 'published'
FROM (SELECT id FROM users
      WHERE role_id = (SELECT id FROM roles WHERE name = 'admin' LIMIT 1)
        AND status = 'active'
      ORDER BY id LIMIT 1) AS author
CROSS JOIN (
    SELECT 'Hạ Long 3 ngày: ngủ đêm giữa kỳ quan vịnh' AS title,
           'https://images.unsplash.com/photo-1528127269322-539801943592?w=1200' AS thumbnail,
           'Gợi ý chuẩn bị cho hành trình Hà Nội – Hạ Long: từ chọn du thuyền đến tận hưởng trọn vẹn một đêm trên vịnh.' AS summary,
           'Hạ Long là hành trình để đi chậm lại. Khi thuyền rời bến, những dãy đảo đá hiện ra trên mặt nước xanh, còn nhịp sinh hoạt trên tàu giúp chuyến đi có cảm giác nghỉ dưỡng thực sự. Với tour ba ngày, bạn có thời gian ngắm vịnh, nghỉ đêm trên tàu và dành thêm khoảng trống cho những trải nghiệm trên bờ.\n\nTrước khi khởi hành, hãy kiểm tra điểm đón, giờ tập trung và giấy tờ tùy thân theo thông tin của tour. Một chiếc áo khoác mỏng, giày đế bám tốt và túi chống nước nhỏ sẽ hữu ích khi lên xuống tàu hoặc tham quan hang động. Nếu dễ say sóng, hãy chuẩn bị thuốc cá nhân và dùng theo hướng dẫn phù hợp với bạn.\n\nTrên vịnh, ưu tiên nghe hướng dẫn của thủy thủ đoàn, mặc áo phao khi được yêu cầu và không xả rác xuống nước. Những việc nhỏ ấy giúp chuyến đi an toàn, đồng thời gìn giữ cảnh quan mà mọi người đến đây để chiêm ngưỡng.\n\nHãy xem kỹ lịch khởi hành và các dịch vụ đã bao gồm trong tour trước khi đặt. Thời tiết có thể ảnh hưởng đến hoạt động trên biển, nên lịch trình thực tế sẽ tuân theo thông báo và hướng dẫn tại điểm đến.' AS content
    UNION ALL
    SELECT 'Đà Nẵng – Hội An 4 ngày: kết hợp biển xanh và phố cổ',
           'https://images.unsplash.com/photo-1559592413-7cec4d0cae2b?w=1200',
           'Một vài gợi ý để cân bằng thời gian nghỉ biển, khám phá Đà Nẵng và dạo phố Hội An trong chuyến đi bốn ngày.',
           'Đà Nẵng và Hội An mang đến hai sắc thái rất khác nhau trong cùng một chuyến đi. Đà Nẵng rộng thoáng với bờ biển dài và những điểm ngắm cảnh ven thành phố; Hội An lại hợp với những buổi đi bộ chậm qua phố nhỏ, nhà cổ và các cửa hàng thủ công. Bốn ngày là khoảng thời gian vừa đủ để không phải vội vàng giữa hai nơi.\n\nBạn có thể dành một buổi cho biển, một khoảng riêng để khám phá thành phố, rồi chọn thời gian mát hơn trong ngày để dạo Hội An. Nếu lịch tour có sẵn các điểm tham quan, hãy xem trước giờ di chuyển để chuẩn bị giày đi bộ và trang phục phù hợp. Đừng quên mang theo nước uống và giữ lại một khoảng nghỉ giữa các hoạt động.\n\nỞ phố cổ, hãy tôn trọng không gian sinh hoạt của cư dân và hỏi trước khi chụp ảnh trong nhà hoặc cửa hiệu. Với các món ăn địa phương, bạn có thể hỏi nhân viên về thành phần nếu có dị ứng hoặc chế độ ăn cần lưu ý.\n\nTrước khi đặt, đối chiếu ngày khởi hành, khách sạn và các dịch vụ bao gồm trên trang tour. Các hoạt động tự chọn hoặc chi phí cá nhân có thể không nằm trong giá tour.'
    UNION ALL
    SELECT 'Sa Pa 3 ngày: chuẩn bị cho hành trình giữa núi rừng Tây Bắc',
           'https://images.unsplash.com/photo-1464822759023-fed622ff2c3b?w=1200',
           'Kinh nghiệm chọn trang phục, giày đi bộ và sắp xếp lịch khám phá Sa Pa trong chuyến đi ba ngày.',
           'Sa Pa thay đổi theo độ cao và thời điểm trong ngày, vì vậy chuẩn bị nhiều lớp áo sẽ linh hoạt hơn mang một chiếc áo thật dày. Hãy chọn giày đã đi quen, có độ bám tốt nếu lịch trình có đoạn đi bộ, và mang thêm tất khô để thay khi cần. Một áo mưa gọn nhẹ cũng hữu ích khi thời tiết chuyển nhanh.\n\nTrong chuyến đi ba ngày, hãy xem trước mức độ đi bộ của từng hoạt động để chuẩn bị thể lực và đồ dùng cá nhân phù hợp. Nếu muốn ghé các bản làng, nên dành thời gian tìm hiểu phong tục địa phương, xin phép trước khi chụp ảnh người dân và tôn trọng các khu vực riêng tư.\n\nSa Pa hấp dẫn bởi cảnh núi, ruộng bậc thang và nhịp sống của nhiều cộng đồng. Hãy mua sắm từ người bán địa phương một cách lịch sự, hỏi giá trước khi mua và hạn chế để lại rác trên đường đi.\n\nKhi chọn tour, kiểm tra điểm đón, phần dịch vụ bao gồm và thời gian di chuyển. Nếu có vấn đề sức khỏe hoặc cần hỗ trợ khi đi bộ, hãy báo với đơn vị tổ chức trước ngày khởi hành.'
    UNION ALL
    SELECT 'Phú Quốc 4 ngày: chọn trải nghiệm đảo theo nhịp của bạn',
           'https://images.unsplash.com/photo-1500375592092-40eb2168fd21?w=1200',
           'Gợi ý sắp xếp thời gian nghỉ ngơi, khám phá biển đảo và chuẩn bị đồ dùng cho tour Phú Quốc bốn ngày.',
           'Phú Quốc có thể là chuyến đi thư giãn bên bờ biển hoặc hành trình khám phá nhiều điểm trên đảo. Với bốn ngày, bạn nên xem lịch trình của tour trước để biết hoạt động nào đã được sắp xếp và khoảng thời gian nào còn tự do. Cách này giúp bạn chọn thêm trải nghiệm phù hợp mà vẫn có thời gian nghỉ ngơi.\n\nNếu tham gia hoạt động trên biển, hãy nghe hướng dẫn an toàn, sử dụng áo phao khi được yêu cầu và kiểm tra thiết bị trước khi xuống nước. Kem chống nắng, mũ, kính râm và túi chống nước là những món đồ gọn nhẹ hữu ích. Người không biết bơi nên báo trước với hướng dẫn viên và không tự ý tách khỏi nhóm.\n\nBiển đảo đẹp hơn khi được giữ gìn. Không chạm, nhặt hoặc mang sinh vật biển về, không xả rác và tuân thủ quy định tại khu bảo tồn hoặc điểm tham quan. Nếu mua hải sản hay đặc sản, hãy hỏi rõ giá và nguồn gốc trước khi chọn.\n\nTrang thông tin tour sẽ ghi giá, ngày khởi hành và dịch vụ bao gồm. Hãy đọc các mục này trước khi xác nhận để chọn đúng hành trình và dự trù các khoản chi cá nhân.'
) AS article
WHERE NOT EXISTS (SELECT 1 FROM posts existing WHERE existing.title = article.title);

UPDATE posts AS post
JOIN tours AS tour ON tour.status = 'active' AND tour.name LIKE '%Hạ Long%'
SET post.tour_id = tour.id
WHERE post.tour_id IS NULL AND post.title = 'Hạ Long 3 ngày: ngủ đêm giữa kỳ quan vịnh';

UPDATE posts AS post
JOIN tours AS tour ON tour.status = 'active' AND tour.name LIKE '%Hội An%'
SET post.tour_id = tour.id
WHERE post.tour_id IS NULL AND post.title = 'Đà Nẵng – Hội An 4 ngày: kết hợp biển xanh và phố cổ';

UPDATE posts AS post
JOIN tours AS tour ON tour.status = 'active' AND tour.name LIKE '%Sa Pa%'
SET post.tour_id = tour.id
WHERE post.tour_id IS NULL AND post.title = 'Sa Pa 3 ngày: chuẩn bị cho hành trình giữa núi rừng Tây Bắc';

UPDATE posts AS post
JOIN tours AS tour ON tour.status = 'active' AND tour.name LIKE '%Phú Quốc%'
SET post.tour_id = tour.id
WHERE post.tour_id IS NULL AND post.title = 'Phú Quốc 4 ngày: chọn trải nghiệm đảo theo nhịp của bạn';

COMMIT;
