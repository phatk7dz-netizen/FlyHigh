<?php
declare(strict_types=1);

final class ChatFaqFallbackService
{
    private const FALLBACK_NOTICE = 'Mình vẫn có thể hỗ trợ bạn bằng những thông tin hiện có của FlyHigh. Bạn cứ cho mình biết điều cần hỗ trợ nhé!';

    public function answer(string $question, array $facts, bool $authenticated = false): string
    {
        $workflowAnswer = $this->answerFlyHighWorkflow($question, $facts, $authenticated);
        if ($workflowAnswer !== null) {
            return self::FALLBACK_NOTICE . "\n\n" . $workflowAnswer;
        }

        $text = mb_strtolower($question, 'UTF-8');
        if (preg_match('/bạn là ai|bạn có phải.{0,30}(gemini|openai|google)|gemini|openai|google ai|trợ lý gì/iu', $text) === 1) {
            return self::FALLBACK_NOTICE . "\n\nMình là Trợ lý FlyHigh, sẵn sàng hỗ trợ bạn tìm tour và thông tin du lịch trên FlyHigh.";
        }
        if (preg_match('/quán ăn|nhà hàng|ăn gì|ăn uống/iu', $text) === 1) {
            return self::FALLBACK_NOTICE . "\n\nHiện FlyHigh chưa có thông tin đã xác nhận về quán ăn gần địa điểm này. Mình không muốn đoán tên quán, địa chỉ hay giá; bạn có thể hỏi nhân viên FlyHigh để được hỗ trợ.";
        }
        if (preg_match('/giá vé|vé tham quan|giờ mở cửa|mấy giờ mở cửa/iu', $text) === 1) {
            return self::FALLBACK_NOTICE . "\n\nHiện FlyHigh chưa có thông tin đã xác nhận về giá vé hoặc giờ mở cửa của địa điểm này. Bạn vui lòng kiểm tra kênh chính thức của điểm tham quan hoặc liên hệ nhân viên FlyHigh.";
        }
        if (preg_match('/khuyến mãi|ưu đãi|giảm giá/iu', $text) === 1) {
            return self::FALLBACK_NOTICE . "\n\nMình chưa tìm thấy ưu đãi nào đã được FlyHigh xác nhận. Bạn có thể kiểm tra các tour đang hiển thị trên website hoặc hỏi nhân viên về chương trình hiện hành.";
        }
        if (preg_match('/xin chào|chào bạn|hello|hi\b|giúp gì/iu', $text) === 1) {
            return self::FALLBACK_NOTICE . "\n\nXin chào! Mình có thể giúp bạn tìm tour, xem giá và lịch khởi hành, hoặc hướng dẫn sử dụng FlyHigh.";
        }

        $tours = is_array($facts['available_tours'] ?? null) ? $facts['available_tours'] : [];
        if (preg_match('/phổ biến|nhiều người chọn|được yêu thích|ưa chuộng|bán chạy|tour.{0,20}\bhot\b|\bhot\b.{0,20}tour/iu', $text) === 1) {
            $ranked = array_values(array_filter($tours, static fn (array $tour): bool =>
                is_array($tour['reviews'] ?? null) && (int) ($tour['reviews']['count'] ?? 0) > 0
            ));
            usort($ranked, static fn (array $a, array $b): int =>
                ((int) ($b['reviews']['count'] ?? 0) <=> (int) ($a['reviews']['count'] ?? 0))
                ?: ((float) ($b['reviews']['average_rating'] ?? 0) <=> (float) ($a['reviews']['average_rating'] ?? 0))
            );
            if ($ranked === []) {
                return self::FALLBACK_NOTICE . "\n\nFlyHigh chưa có đủ dữ liệu đánh giá hiển thị để xác nhận tour nào phổ biến nhất. Bạn có thể xem các tour đang mở bán và lịch khởi hành trên website.";
            }
            $lines = [];
            foreach (array_slice($ranked, 0, 4) as $tour) {
                $review = $tour['reviews'];
                $lines[] = (string) ($tour['name'] ?? 'Tour') . ': ' . (int) $review['count']
                    . ' đánh giá, điểm trung bình ' . (float) $review['average_rating'] . '/5.';
            }
            return self::FALLBACK_NOTICE . "\n\nDựa trên số đánh giá đang hiển thị trên FlyHigh, bạn có thể tham khảo:\n• " . implode("\n• ", $lines);
        }
        if (preg_match('/lịch trình|ngày thứ|tham quan/iu', $text) === 1) {
            $lines = [];
            foreach ($tours as $tour) {
                foreach (is_array($tour['itineraries'] ?? null) ? $tour['itineraries'] : [] as $day) {
                    $number = (int) ($day['day_number'] ?? 0);
                    $title = trim((string) ($day['title'] ?? ''));
                    $description = trim((string) ($day['description'] ?? ''));
                    $lines[] = (string) ($tour['name'] ?? 'Tour') . ' — ngày ' . $number
                        . ($title !== '' ? ': ' . $title : '') . ($description !== '' ? ' — ' . $description : '');
                }
            }
            $answer = $lines !== []
                ? "Lịch trình hiện có:\n• " . implode("\n• ", array_slice($lines, 0, 12))
                : 'Mình chưa tìm thấy lịch trình đã xác nhận cho tour này. Bạn vui lòng xem trang chi tiết tour hoặc liên hệ nhân viên FlyHigh.';
            return self::FALLBACK_NOTICE . "\n\n" . $answer;
        }

        if (preg_match('/đánh giá|review|nhận xét/iu', $text) === 1) {
            $lines = [];
            foreach ($tours as $tour) {
                $review = $tour['reviews'] ?? null;
                if (!is_array($review) || !is_numeric($review['count'] ?? null) || !is_numeric($review['average_rating'] ?? null)) continue;
                $lines[] = (string) ($tour['name'] ?? 'Tour') . ': ' . (int) $review['count']
                    . ' đánh giá, điểm trung bình ' . (float) $review['average_rating'] . '/5.';
            }
            $answer = $lines !== []
                ? "Đánh giá đang hiển thị trên FlyHigh:\n• " . implode("\n• ", array_slice($lines, 0, 4))
                : 'Mình chưa tìm thấy đánh giá đã xác minh cho tour này trên FlyHigh.';
            return self::FALLBACK_NOTICE . "\n\n" . $answer;
        }

        if (preg_match('/bao gồm|không bao gồm|dịch vụ/iu', $text) === 1) {
            $lines = [];
            foreach ($tours as $tour) {
                $included = trim((string) ($tour['included_services'] ?? ''));
                $excluded = trim((string) ($tour['excluded_services'] ?? ''));
                if ($included === '' && $excluded === '') continue;
                $line = (string) ($tour['name'] ?? 'Tour') . ':';
                if ($included !== '') $line .= ' bao gồm ' . $included . '.';
                if ($excluded !== '') $line .= ' Không bao gồm ' . $excluded . '.';
                $lines[] = $line;
            }
            $answer = $lines !== []
                ? "Thông tin dịch vụ:\n• " . implode("\n• ", array_slice($lines, 0, 4))
                : 'Mình chưa tìm thấy thông tin dịch vụ đã xác nhận cho tour này. Bạn vui lòng xem trang chi tiết tour hoặc liên hệ nhân viên FlyHigh.';
            return self::FALLBACK_NOTICE . "\n\n" . $answer;
        }

        if (preg_match('/giá|bao nhiêu|khởi hành|lịch|còn chỗ|tour|du lịch|ngân sách|triệu/iu', $text) === 1) {
            return self::FALLBACK_NOTICE . "\n\n" . $this->tourAnswer($tours);
        }

        return self::FALLBACK_NOTICE . "\n\nMình chưa tìm thấy thông tin đã xác nhận phù hợp với câu hỏi này. Bạn vui lòng liên hệ nhân viên FlyHigh để được hỗ trợ chính xác.";
    }

    /** Returns an authoritative workflow response for account actions, or null when normal advice is appropriate. */
    public function answerFlyHighWorkflow(string $question, array $facts, bool $authenticated): ?string
    {
        $text = mb_strtolower($question, 'UTF-8');
        $asksBookingStatus = preg_match('/(kiểm tra|xem|tra cứu|trạng thái|tình trạng|mã|liệt kê|danh sách|có những|lịch sử).{0,50}(đơn|booking|đặt tour)|(?:đơn|booking).{0,35}(của tôi|của mình|của bạn|tôi|mình)/iu', $text) === 1;
        if ($asksBookingStatus) {
            if (!$authenticated) {
                return 'Thông tin đơn đặt tour chỉ dành cho chủ tài khoản. Bạn hãy đăng nhập FlyHigh, rồi mở mục Đơn đặt tour (/bookings) để xem các đơn của chính mình. Mình không thể tra cứu hoặc tiết lộ đơn của người khác.';
            }
            $bookings = is_array($facts['customer_bookings'] ?? null) ? array_slice($facts['customer_bookings'], 0, 5) : [];
            if ($bookings === []) {
                return !empty($facts['requested_booking_code'])
                    ? 'Mình không tìm thấy đơn có mã đó trong tài khoản hiện tại. Bạn có thể mở mục Đơn đặt tour (/bookings) để kiểm tra lại.'
                    : 'Mình chưa tìm thấy đơn đặt tour nào thuộc tài khoản hiện tại. Bạn có thể mở mục Đơn đặt tour (/bookings) để kiểm tra.';
            }
            $statusLabels = [
                'pending' => 'đang chờ xác nhận',
                'confirmed' => 'đã xác nhận',
                'cancelled' => 'đã hủy',
                'canceled' => 'đã hủy',
                'completed' => 'hoàn tất',
                'expired' => 'hết hạn',
            ];
            $lines = [];
            foreach ($bookings as $booking) {
                if (!is_array($booking)) continue;
                $code = trim((string) ($booking['booking_code'] ?? ''));
                $tour = trim((string) ($booking['tour_name'] ?? ''));
                $departure = trim((string) ($booking['departure_date'] ?? ''));
                $status = strtolower(trim((string) ($booking['status'] ?? '')));
                if ($code === '' || $tour === '' || $departure === '' || $status === '') continue;
                $lines[] = 'Mã đơn ' . $code . ' — ' . $tour . ' — khởi hành ' . $departure
                    . ' — ' . ($statusLabels[$status] ?? 'trạng thái ' . $status) . '.';
            }
            return $lines !== []
                ? "Các đơn đặt tour gần đây của bạn:\n• " . implode("\n• ", $lines)
                : 'Mình chưa tìm thấy đơn đặt tour nào thuộc tài khoản hiện tại. Bạn có thể mở mục Đơn đặt tour (/bookings) để kiểm tra.';
        }

        $asksRefund = preg_match('/hoàn tiền|hoàn lại|lấy lại tiền|được hoàn|có được trả lại/iu', $text) === 1;
        $asksPayment = !$asksRefund && preg_match('/thanh toán|đặt cọc|tiền cọc|khoản cọc|số tiền còn lại|phương thức thanh toán|chuyển khoản/iu', $text) === 1;
        if ($asksPayment) {
            if (!$authenticated) {
                return 'Bạn hãy chọn tour và hoàn tất biểu mẫu đặt tour trước. Sau khi đăng nhập, mở mục Đơn đặt tour (/bookings), chọn đơn của chính bạn rồi vào phần Thanh toán để xem số tiền và hướng dẫn hiện hành. Mình không đoán mức cọc, thời hạn hay phương thức thanh toán khi chưa có thông tin xác nhận.';
            }
            return 'Mở mục Đơn đặt tour (/bookings), chọn đơn của bạn rồi vào phần Thanh toán. Trang của đơn sẽ hiển thị số tiền cần thanh toán và hướng dẫn hiện hành. Mình không đoán mức cọc, thời hạn hay phương thức thanh toán khi chưa có thông tin xác nhận.';
        }

        $asksRefund = $asksRefund || preg_match('/tiền cọc|phí hủy|phí huỷ/iu', $text) === 1;
        $asksCancel = preg_match('/hủy|huỷ|không đi nữa|không thể tham gia|bỏ chuyến|bận việc/iu', $text) === 1;
        if ($asksRefund) {
            $policyLines = $this->policyLines($facts);
            if ($policyLines !== []) {
                $policy = "Thông tin chính sách đang được FlyHigh công bố:\n• " . implode("\n• ", $policyLines);
                return $policy . "\n\nĐể kiểm tra điều kiện áp dụng cho đơn cụ thể, bạn đăng nhập và mở Đơn đặt tour (/bookings). Việc gửi yêu cầu chưa xác nhận số tiền hoàn; nhân viên FlyHigh cần xác nhận kết quả.";
            }
            return 'Bạn có thể kiểm tra đơn đặt tour trong mục Đơn đặt tour (/bookings). Để xác nhận điều kiện hủy và số tiền có thể được hoàn lại, bạn vui lòng liên hệ nhân viên hỗ trợ của FlyHigh. Mình không muốn cung cấp thông tin chưa được xác nhận khiến bạn bị nhầm lẫn.';
        }

        if ($asksCancel) {
            $steps = "Để gửi yêu cầu hủy trên FlyHigh:\n1. Đăng nhập và mở mục Đơn đặt tour (/bookings).\n2. Chọn đơn cần xử lý rồi mở Xem chi tiết.\n3. Nếu biểu mẫu Gửi yêu cầu hủy xuất hiện, nhập lý do và gửi yêu cầu.\n\nBạn có thể theo dõi trạng thái xử lý tại trang chi tiết đơn. Gửi yêu cầu không có nghĩa là tour đã được hủy; FlyHigh cần xem xét và xác nhận.";
            $policyLines = $this->policyLines($facts);
            if ($policyLines !== []) $steps .= "\n\nThông tin chính sách đang được FlyHigh công bố:\n• " . implode("\n• ", $policyLines);
            $steps .= "\n\nNếu không thấy biểu mẫu, vui lòng liên hệ nhân viên FlyHigh để được kiểm tra điều kiện của đơn.";
            return $steps;
        }

        $asksHowToBook = preg_match('/đặt tour|đặt chỗ|đăng ký tham gia/iu', $text) === 1
            && preg_match('/làm sao|làm thế nào|cách|như thế nào|muốn|giúp|hướng dẫn/iu', $text) === 1;
        if ($asksHowToBook) {
            return "Bạn có thể đặt tour theo các bước sau:\n1. Mở tour bạn muốn đi và chọn lịch khởi hành còn nhận khách.\n2. Chọn lịch đó để mở biểu mẫu đặt tour; đăng nhập nếu website yêu cầu.\n3. Điền thông tin cần thiết rồi gửi đơn.\n4. Theo dõi đơn trong mục Đơn đặt tour (/bookings).\n\nMình chỉ hướng dẫn thao tác; việc gửi tin nhắn này không tạo đơn hay thanh toán.";
        }

        return null;
    }

    private function tourAnswer(array $tours): string
    {
        if ($tours === []) {
            return 'Mình chưa tìm thấy tour đang mở bán có lịch khởi hành còn nhận khách phù hợp. Bạn có thể liên hệ nhân viên FlyHigh để được tư vấn thêm.';
        }

        $lines = [];
        foreach (array_slice($tours, 0, 4) as $tour) {
            if (!is_array($tour)) continue;
            $line = trim((string) ($tour['name'] ?? 'Tour'));
            $destination = trim((string) ($tour['destination'] ?? ''));
            if ($destination !== '') $line .= ' — ' . $destination;
            $departures = is_array($tour['departures'] ?? null) ? $tour['departures'] : [];
            if ($departures === []) {
                $lines[] = $line . ' — hiện chưa có lịch khởi hành còn chỗ.';
                continue;
            }
            $departure = $departures[0];
            $price = 'người lớn ' . $this->money($departure['adult_price'] ?? null)
                . ', trẻ em ' . $this->money($departure['child_price'] ?? null);
            $line .= ' — ' . $price . ', khởi hành ' . (string) ($departure['departure_date'] ?? 'chưa rõ')
                . ', còn ' . (int) ($departure['seats_left'] ?? 0) . ' chỗ';
            $lines[] = $line;
        }

        return "Một số tour phù hợp với dữ liệu hiện có:\n• " . implode("\n• ", $lines)
            . "\nGiá và chỗ có thể thay đổi; bạn hãy mở trang tour để xem lịch mới nhất.";
    }

    private function policyLines(array $facts): array
    {
        $tourPolicyLines = [];
        foreach (is_array($facts['available_tours'] ?? null) ? $facts['available_tours'] : [] as $tour) {
            $tourName = trim((string) ($tour['name'] ?? ''));
            foreach (is_array($tour['cancellation_policy'] ?? null) ? $tour['cancellation_policy'] : [] as $policy) {
                if (!is_array($policy) || !is_numeric($policy['refund_percent'] ?? null)) continue;
                $days = $policy['min_days_before'] ?? $policy['days_before'] ?? null;
                if (!is_numeric($days)) continue;
                $line = ($tourName !== '' ? $tourName . ': ' : '') . 'mức hoàn được cấu hình là '
                    . rtrim(rtrim(number_format((float) $policy['refund_percent'], 2, '.', ''), '0'), '.')
                    . '% nếu gửi yêu cầu trước ít nhất ' . (int) $days . ' ngày';
                $tourPolicyLines[] = $line . '.';
            }
        }

        if ($tourPolicyLines !== []) return array_values(array_unique($tourPolicyLines));

        $lines = [];
        foreach (is_array($facts['cancellation_policy_data'] ?? null) ? $facts['cancellation_policy_data'] : [] as $policy) {
            if (!is_array($policy) || !is_numeric($policy['refund_percent'] ?? null) || !is_numeric($policy['days_before'] ?? null)) continue;
            $scope = trim((string) ($policy['applies_to'] ?? ''));
            $line = 'Mức hoàn được cấu hình là '
                . rtrim(rtrim(number_format((float) $policy['refund_percent'], 2, '.', ''), '0'), '.')
                . '% nếu gửi yêu cầu trước ít nhất ' . (int) $policy['days_before'] . ' ngày';
            if ($scope !== '') $line .= ' (' . $scope . ')';
            $lines[] = $line . '.';
        }

        return array_values(array_unique($lines));
    }

    private function money(mixed $value): string
    {
        if (!is_numeric($value)) return 'chưa có thông tin giá';
        return number_format((float) $value, 0, ',', '.') . ' ₫';
    }
}
