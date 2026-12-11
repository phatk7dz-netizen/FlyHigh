-- Additional travel articles linked to the eight newly added tours.
-- Re-running this file will not create duplicate article titles.
SET NAMES utf8mb4;
START TRANSACTION;

INSERT INTO posts (author_id, tour_id, title, thumbnail, summary, content, status)
SELECT author.id, tour.id, article.title, article.thumbnail, article.summary, article.content, 'published'
FROM (
    SELECT 'Hạ Long 2 ngày 1 đêm: chuẩn bị gì cho chuyến du thuyền?' AS title,
           'Hạ Long 2 ngày 1 đêm: Du thuyền và hang động' AS tour_name,
           'https://images.unsplash.com/photo-1528127269322-539801943592?w=1200' AS thumbnail,
           'Gợi ý hành lý gọn nhẹ, lưu ý an toàn và cách tận hưởng chuyến nghỉ ngắn trên vịnh.' AS summary,
           'Một chuyến du thuyền hai ngày một đêm phù hợp khi bạn muốn đổi không khí mà không cần nghỉ dài ngày. Hãy đọc kỹ điểm đón, giờ tập trung, thời gian lên tàu và những dịch vụ được ghi trong chương trình để chuẩn bị vừa đủ.\n\nHành lý nên gọn, dễ mang khi di chuyển giữa xe và tàu. Áo khoác mỏng, giày đế bám tốt, thuốc cá nhân và túi chống nước nhỏ thường hữu ích. Nếu bạn dễ say sóng, hãy chuẩn bị theo hướng dẫn của bác sĩ hoặc dược sĩ và báo cho người phụ trách đoàn khi cần.\n\nTrên tàu, nghe hướng dẫn an toàn, mặc áo phao khi được yêu cầu và không tự ý đi vào khu vực hạn chế. Lịch tham quan có thể đổi theo thời tiết hoặc điều phối tại bến, vì vậy hãy ưu tiên thông báo của thủy thủ đoàn.\n\nTrước khi xác nhận, kiểm tra mục bao gồm và không bao gồm của tour. Đồ uống riêng, chi tiêu cá nhân hoặc hoạt động ngoài chương trình có thể cần dự trù riêng.' AS content
    UNION ALL SELECT 'Hạ Long 3 ngày: sắp xếp thời gian giữa vịnh và thành phố',
           'Hạ Long 3 ngày: Biển, hang động và nhịp phố',
           'https://images.unsplash.com/photo-1501785888041-af3ef285b470?w=1200',
           'Cách tận dụng hành trình ba ngày để có thời gian tham quan vịnh, nghỉ ngơi và khám phá khu vực thành phố.',
           'Ba ngày ở Hạ Long cho phép chuyến đi có nhịp độ chậm hơn một lịch trình cuối tuần ngắn. Bạn có thể dành một ngày cho tuyến tham quan trên vịnh, một phần thời gian cho khu vực lưu trú và để lại khoảng nghỉ thay vì xếp quá nhiều điểm liên tiếp. Hãy đối chiếu các hoạt động này với lịch tour thực tế trước ngày đi.\n\nKhi tham quan hang động hoặc lên xuống tàu, giày kín chân có độ bám sẽ thuận tiện hơn dép trơn. Mang theo nước uống cá nhân, giữ đồ dùng cần thiết trong một túi nhỏ và nghe hướng dẫn về giờ tập trung để tránh lỡ phương tiện.\n\nNếu có thời gian tự do, hãy hỏi người phụ trách tour về phương án di chuyển và thời gian quay lại điểm hẹn. Không phải mọi dịch vụ tại điểm đến đều nằm trong giá tour, vì vậy hãy xem kỹ phần bao gồm, vé tham quan và khoản tự túc.\n\nBiển và cảnh quan vịnh thay đổi theo điều kiện thời tiết. Lịch trình trên tour là căn cứ chính; đơn vị tổ chức có thể sắp xếp lại thứ tự hoạt động để phù hợp với tình hình thực tế.'
    UNION ALL SELECT 'Đà Nẵng – Hội An 3 ngày: đi sao để không quá vội?',
           'Đà Nẵng – Hội An 3 ngày: Biển và phố cổ',
           'https://images.unsplash.com/photo-1559592413-7cec4d0cae2b?w=1200',
           'Gợi ý chuẩn bị cho chuyến đi kết hợp biển Đà Nẵng, quãng đường di chuyển và thời gian dạo phố cổ Hội An.',
           'Đà Nẵng và Hội An gần nhau nhưng mỗi nơi có nhịp riêng. Để chuyến đi ba ngày không bị vội, hãy xem trước các điểm đã có trong lịch trình và dành thời gian cho việc di chuyển, ăn uống và nghỉ giữa ngày. Buổi dạo Hội An thường dễ chịu hơn khi bạn có thể đi bộ thong thả thay vì phải chạy theo nhiều điểm.\n\nMang giày dễ đi bộ, một lớp áo mỏng và vật dụng chống nắng cơ bản. Nếu lịch có thời gian tự do ở bãi biển, hãy giữ các vật dụng giá trị bên mình và làm theo biển báo an toàn tại khu vực bơi.\n\nTại phố cổ, tôn trọng không gian sinh hoạt của cư dân và hỏi trước khi chụp ảnh trong nhà, cửa hiệu hoặc khu vực riêng. Khi dùng bữa, nếu có dị ứng thực phẩm hãy hỏi rõ thành phần trước khi gọi món.\n\nTrước khi đặt, kiểm tra ngày khởi hành, nơi lưu trú và các vé tham quan đã bao gồm. Những hoạt động tự chọn và chi phí cá nhân có thể không nằm trong giá tour.'
    UNION ALL SELECT 'Hội An 2 ngày: một cuối tuần chậm giữa phố cổ và làng quê',
           'Hội An 2 ngày: Phố cổ và làng quê ven sông',
           'https://images.unsplash.com/photo-1510414842594-a61c69b5ae57?w=1200',
           'Một vài lưu ý để chuyến đi ngắn tại Hội An có đủ thời gian dạo phố, nghỉ ngơi và tìm hiểu văn hóa địa phương.',
           'Hội An hợp với những chuyến đi không cần quá nhiều kế hoạch. Trong hai ngày, bạn có thể dành thời gian tham quan phố cổ, nghỉ ở khu vực lưu trú và tìm hiểu các hoạt động vùng ven có trong tour. Hãy xem giờ tập trung và thời gian di chuyển để chủ động sắp xếp hành lý.\n\nKhu phố cổ có nhiều đoạn phù hợp để đi bộ, vì vậy một đôi giày thoải mái sẽ giúp bạn dễ khám phá hơn. Mang theo tiền mặt vừa đủ cho những khoản nhỏ, nhưng nhớ hỏi giá trước khi mua hoặc sử dụng dịch vụ.\n\nKhi tham gia hoạt động tại làng nghề hoặc khu dân cư, hãy theo hướng dẫn của người địa phương và tôn trọng không gian riêng. Chọn mua sản phẩm từ người làm nghề cũng là cách thiết thực để ủng hộ cộng đồng.\n\nNếu lịch trình có hoạt động ven sông hoặc ngoài trời, thời tiết có thể ảnh hưởng đến thời gian tổ chức. Các điểm cụ thể và dịch vụ bao gồm được ghi tại trang tour và xác nhận cùng ngày khởi hành.'
    UNION ALL SELECT 'Sa Pa 4 ngày: chuẩn bị cho hành trình núi và Fansipan',
           'Sa Pa 4 ngày: Fansipan và sắc màu bản làng',
           'https://images.unsplash.com/photo-1464822759023-fed622ff2c3b?w=1200',
           'Những điều nên chuẩn bị khi dành bốn ngày khám phá Sa Pa, từ quần áo theo lớp đến kiểm tra dịch vụ tham quan.',
           'Sa Pa có địa hình và thời tiết khác nhau giữa khu vực trung tâm, sườn núi và các điểm tham quan cao. Mặc nhiều lớp mỏng giúp bạn dễ điều chỉnh khi nhiệt độ thay đổi. Giày có độ bám tốt, áo mưa gọn và một túi nhỏ đựng nước cùng vật dụng cá nhân sẽ phù hợp cho ngày đi ngoài trời.\n\nLịch trình có Fansipan cần được kiểm tra kỹ phần dịch vụ đã bao gồm, vé và phương tiện di chuyển. Nếu bạn có vấn đề sức khỏe liên quan đến độ cao hoặc đi lại, hãy trao đổi với đơn vị tổ chức trước khi khởi hành để được hướng dẫn phù hợp.\n\nBốn ngày cho phép bạn dành thời gian nghỉ giữa các hoạt động. Đừng quên giữ sức cho chặng đi bộ, nghe hướng dẫn viên và mang theo đồ dùng cá nhân cần thiết thay vì cố gắng tham gia mọi hoạt động tự chọn.\n\nKhi ghé bản làng, hãy xin phép trước khi chụp ảnh người dân, tôn trọng phong tục và không tự ý vào khu vực riêng. Việc giữ lối đi sạch sẽ cũng giúp bảo vệ cảnh quan cho cộng đồng địa phương.'
    UNION ALL SELECT 'Trekking Lao Chải – Tả Van: đi bộ an toàn và tôn trọng bản làng',
           'Sa Pa 2 ngày: Trekking Lao Chải – Tả Van',
           'https://images.unsplash.com/photo-1501785888041-af3ef285b470?w=1200',
           'Chuẩn bị giày, nước uống và cách ứng xử khi đi bộ qua các bản vùng Sa Pa.',
           'Một tuyến trekking nên bắt đầu bằng việc biết trước quãng đường dự kiến, độ khó và thời gian đi bộ. Hãy chọn giày đã đi quen, có đế bám, mang tất dự phòng và chỉ đem những vật dụng thật cần thiết. Nếu bạn ít đi bộ hoặc có hạn chế vận động, nên trao đổi trước với đơn vị tổ chức để kiểm tra tuyến có phù hợp không.\n\nĐi theo hướng dẫn viên, không tách đoàn và chú ý các đoạn dốc hoặc mặt đường trơn. Nước uống, áo mưa nhẹ và thuốc cá nhân có thể hữu ích; hãy chuẩn bị đồ dùng dựa theo hướng dẫn trước chuyến đi.\n\nLao Chải và Tả Van là nơi sinh sống của cộng đồng địa phương, không chỉ là điểm chụp ảnh. Hỏi trước khi chụp người dân, tôn trọng nhà cửa và ruộng vườn, đồng thời tránh để lại rác trên đường đi.\n\nTình trạng đường và thời tiết có thể ảnh hưởng đến tuyến đi bộ. Hướng dẫn viên có thể đổi lộ trình vì an toàn; hãy làm theo chỉ dẫn tại chỗ.'
    UNION ALL SELECT 'Phú Quốc 3 ngày: lưu ý khi tham gia hoạt động biển ở Nam đảo',
           'Phú Quốc 3 ngày: Nam đảo và trải nghiệm biển',
           'https://images.unsplash.com/photo-1500375592092-40eb2168fd21?w=1200',
           'Gợi ý an toàn và đồ dùng cho một chuyến đi ngắn kết hợp khám phá phía nam đảo với thời gian bên biển.',
           'Một hành trình ba ngày tại Phú Quốc thường kết hợp di chuyển giữa các điểm với khoảng thời gian nghỉ. Hãy xem trước lịch tour để biết hoạt động biển nào đã được sắp xếp, thời gian tập trung và những dịch vụ nào cần đăng ký riêng.\n\nKem chống nắng, mũ, kính râm và túi chống nước giúp bạn thoải mái hơn khi ở ngoài trời. Khi tham gia hoạt động dưới nước, sử dụng áo phao theo hướng dẫn, kiểm tra thiết bị và không bơi ra khỏi khu vực được phép. Trẻ em cần luôn ở cùng người lớn phụ trách.\n\nBiển và sinh vật biển cần được bảo vệ. Không chạm, nhặt hoặc mang sinh vật về, không xả rác và tuân thủ quy định tại điểm tham quan. Nếu có say sóng hoặc tình trạng sức khỏe cần lưu ý, hãy báo cho người phụ trách trước khi lên tàu.\n\nHoạt động ngoài biển phụ thuộc thời tiết và điều kiện an toàn. Lịch trình có thể được điều chỉnh hoặc thay bằng phương án phù hợp tại thời điểm khởi hành.'
    UNION ALL SELECT 'Phú Quốc 5 ngày: kế hoạch nghỉ dưỡng thoải mái cho cả nhà',
           'Phú Quốc 5 ngày: Nghỉ dưỡng và khám phá đảo',
           'https://images.unsplash.com/photo-1510414842594-a61c69b5ae57?w=1200',
           'Cách cân bằng thời gian nghỉ ngơi, tham quan và dự trù chi phí cá nhân trong kỳ nghỉ năm ngày tại Phú Quốc.',
           'Năm ngày trên đảo cho phép bạn có những khoảng nghỉ giữa các buổi tham quan. Trước chuyến đi, hãy đánh dấu các hoạt động cố định của tour và để thời gian tự do cho việc nghỉ ngơi, ăn uống hoặc khám phá gần nơi lưu trú. Cách sắp xếp này giúp cả gia đình không phải di chuyển liên tục.\n\nNếu đi cùng trẻ nhỏ hoặc người lớn tuổi, chuẩn bị thuốc cá nhân, đồ chống nắng và một bộ quần áo thay dự phòng. Hãy hỏi đơn vị tổ chức về thời gian di chuyển và mức độ đi bộ của từng ngày để chuẩn bị phù hợp.\n\nLập khoản dự trù riêng cho đồ uống, mua sắm và hoạt động tự chọn. Đọc mục dịch vụ bao gồm và không bao gồm trên trang tour để tránh nhầm lẫn giữa giá tour và chi phí tự túc.\n\nGiữ an toàn khi tham gia hoạt động trên biển, nghe hướng dẫn của nhân viên và làm theo biển báo tại điểm đến. Nếu thời tiết khiến lịch trình thay đổi, ưu tiên phương án được đơn vị tổ chức thông báo.'
) AS article
JOIN tours AS tour ON tour.name = article.tour_name AND tour.status = 'active'
CROSS JOIN (
    SELECT id FROM users
    WHERE role_id = (SELECT id FROM roles WHERE name = 'admin' LIMIT 1)
      AND status = 'active'
    ORDER BY id LIMIT 1
) AS author
WHERE NOT EXISTS (SELECT 1 FROM posts existing WHERE existing.title = article.title);

COMMIT;
