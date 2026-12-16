<?php
declare(strict_types=1);

final class ChatContextService
{
    private const OPEN_DEPARTURE = "d.status IN ('open', 'available') AND d.departure_date > CURDATE()
        AND (d.booking_deadline IS NULL OR d.booking_deadline > NOW()) AND d.capacity > d.booked_seats";

    public function __construct(private PDO $db) {}

    public function build(string $question, array $history, ?int $userId): array
    {
        $queryText = $question;
        foreach (array_slice(array_reverse($history), 0, 4) as $message) {
            if (($message['role'] ?? '') === 'user' && is_string($message['content'] ?? null)) {
                $queryText .= "\n" . $message['content'];
            }
        }
        $queryText = mb_substr($queryText, 0, 1800, 'UTF-8');
        if (preg_match('/quán ăn|nhà hàng|ăn gì|ăn uống|giá vé|vé tham quan|giờ mở cửa|mấy giờ mở cửa/iu', $queryText) === 1) {
            return ['facts' => [], 'cards' => []];
        }
        $asksBookingStatus = preg_match('/(kiểm tra|xem|tra cứu|trạng thái|tình trạng|mã|liệt kê|danh sách|có những|lịch sử).{0,50}(đơn|booking|đặt tour)|(?:đơn|booking).{0,35}(của tôi|của mình|của bạn|tôi|mình)/iu', $queryText) === 1;
        if ($asksBookingStatus) {
            if ($userId === null || $userId < 1) {
                return ['facts' => [], 'cards' => []];
            }
            $bookings = $this->ownBookings($queryText, $userId);
            return [
                'facts' => [
                    'customer_bookings' => $bookings,
                    'requested_booking_code' => $this->requestedBookingCode($queryText) !== null,
                ],
                'cards' => [],
            ];
        }
        $needsCatalog = preg_match('/tour|du lịch|điểm đến|địa điểm|khởi hành|lịch trình|ngân sách|giá|triệu|còn chỗ|bao gồm|không bao gồm|đánh giá|review|phổ biến|nhiều người chọn|được yêu thích|ưa chuộng|bán chạy|hot|hủy|huỷ|hoàn tiền|thanh toán|đặt cọc|tiền cọc|lấy lại tiền|phí huỷ|phí hủy|không đi nữa|không thể tham gia|bỏ chuyến|bận việc|chính sách|khuyến mãi|ưu đãi|danh sách|nổi tiếng/iu', $queryText) === 1;
        if (!$needsCatalog) return ['facts' => [], 'cards' => []];

        $destinationId = $this->matchDestination($queryText);
        $categoryId = $this->matchCategory($queryText);
        $budget = $this->extractBudget($queryText);
        $departureRange = $this->extractDepartureRange($queryText);
        $openDeparture = self::OPEN_DEPARTURE;
        if ($departureRange !== null) {
            $openDeparture .= " AND d.departure_date >= '" . $departureRange[0] . "' AND d.departure_date < '" . $departureRange[1] . "'";
        }
        $specificTourIds = $this->matchTourNames($queryText);
        $wantsPopular = preg_match('/phổ biến|nhiều người chọn|được yêu thích|ưa chuộng|bán chạy|tour.{0,20}\bhot\b|\bhot\b.{0,20}tour/iu', $queryText) === 1;
        $popularityColumns = $wantsPopular
            ? "(SELECT COUNT(*) FROM reviews r JOIN bookings b ON b.id = r.booking_id JOIN tour_departures rd ON rd.id = b.departure_id
                    WHERE rd.tour_id = t.id AND r.status = 'visible') AS visible_review_count,
                (SELECT ROUND(AVG(r.rating), 1) FROM reviews r JOIN bookings b ON b.id = r.booking_id JOIN tour_departures rd ON rd.id = b.departure_id
                    WHERE rd.tour_id = t.id AND r.status = 'visible') AS visible_review_average,"
            : '0 AS visible_review_count, NULL AS visible_review_average,';

        $sql = "SELECT t.id, t.name, t.duration_days, t.description, t.included_services, t.excluded_services,
                c.name AS category, destination.name AS destination,
                (SELECT MIN(d.adult_price) FROM tour_departures d WHERE d.tour_id = t.id AND " . $openDeparture . ") AS adult_from,
                (SELECT MIN(d.child_price) FROM tour_departures d WHERE d.tour_id = t.id AND " . $openDeparture . ") AS child_from,
                " . $popularityColumns . "
                (SELECT i.image_url FROM tour_images i WHERE i.tour_id = t.id ORDER BY i.is_primary DESC, i.id LIMIT 1) AS image_url
            FROM tours t
            JOIN categories c ON c.id = t.category_id
            JOIN destinations destination ON destination.id = t.destination_id
            WHERE t.status = 'active'
              AND EXISTS (SELECT 1 FROM tour_departures d WHERE d.tour_id = t.id AND " . $openDeparture . ")";
        if ($wantsPopular) {
            $sql .= " AND EXISTS (SELECT 1 FROM reviews r JOIN bookings b ON b.id = r.booking_id JOIN tour_departures rd ON rd.id = b.departure_id
                WHERE rd.tour_id = t.id AND r.status = 'visible')";
        }
        $params = [];
        if ($specificTourIds !== []) {
            $sql .= ' AND t.id IN (' . implode(',', array_fill(0, count($specificTourIds), '?')) . ')';
            array_push($params, ...$specificTourIds);
        }
        if ($destinationId !== null) {
            $sql .= ' AND t.destination_id = ?';
            $params[] = $destinationId;
        }
        if ($categoryId !== null) {
            $sql .= ' AND t.category_id = ?';
            $params[] = $categoryId;
        }
        if ($budget !== null) {
            $sql .= ' AND EXISTS (SELECT 1 FROM tour_departures d WHERE d.tour_id = t.id AND ' . $openDeparture . ' AND d.adult_price <= ?)';
            $params[] = $budget;
        }
        $sql .= $wantsPopular
            ? ' ORDER BY visible_review_count DESC, visible_review_average DESC, adult_from ASC, t.id DESC LIMIT 4'
            : ' ORDER BY adult_from ASC, t.id DESC LIMIT 4';
        $query = $this->db->prepare($sql);
        $query->execute($params);
        $tours = $query->fetchAll();

        $cards = [];
        $factsTours = [];
        $wantsItinerary = preg_match('/lịch trình|ngày thứ|ngày 1|tham quan/iu', $queryText) === 1;
        $wantsReviews = preg_match('/đánh giá|review|nhận xét/iu', $queryText) === 1;
        $wantsPolicy = preg_match('/hủy|huỷ|hoàn tiền|tiền cọc|lấy lại tiền|phí huỷ|phí hủy|không đi nữa|không thể tham gia|bỏ chuyến|bận việc|chính sách/iu', $queryText) === 1;

        foreach ($tours as $tour) {
            $tourId = (int) $tour['id'];
            $departuresQuery = $this->db->prepare('SELECT d.id, d.departure_date, d.return_date,
                    d.adult_price, d.child_price, d.capacity, d.booked_seats,
                    GREATEST(CAST(d.capacity AS SIGNED) - CAST(d.booked_seats AS SIGNED), 0) AS seats_left
                FROM tour_departures d WHERE d.tour_id = ? AND ' . $openDeparture . '
                ORDER BY d.departure_date, d.id LIMIT 3');
            $departuresQuery->execute([$tourId]);
            $departures = $departuresQuery->fetchAll();
            $imageUrl = $this->safeImageUrl((string) ($tour['image_url'] ?? ''));

            $cards[] = [
                'id' => $tourId,
                'name' => (string) $tour['name'],
                'destination' => (string) $tour['destination'],
                'duration_days' => (int) $tour['duration_days'],
                'adult_from' => (string) $tour['adult_from'],
                'child_from' => (string) $tour['child_from'],
                'image_url' => $imageUrl,
                'departures' => array_map($this->publicDeparture(...), $departures),
            ];

            $factsTour = [
                'id' => $tourId,
                'name' => (string) $tour['name'],
                'category' => (string) $tour['category'],
                'destination' => (string) $tour['destination'],
                'duration_days' => (int) $tour['duration_days'],
                'description' => (string) ($tour['description'] ?? ''),
                'included_services' => (string) ($tour['included_services'] ?? ''),
                'excluded_services' => (string) ($tour['excluded_services'] ?? ''),
                'departures' => array_map($this->publicDeparture(...), $departures),
            ];

            if ($wantsItinerary) {
                $itineraryQuery = $this->db->prepare('SELECT day_number, title, description FROM tour_itineraries WHERE tour_id = ? ORDER BY day_number, id LIMIT 10');
                $itineraryQuery->execute([$tourId]);
                $factsTour['itineraries'] = $itineraryQuery->fetchAll();
            }

            if ($wantsReviews || $wantsPopular) {
                $reviewQuery = $this->db->prepare("SELECT COUNT(*) AS review_count, ROUND(AVG(r.rating), 1) AS average_rating
                    FROM reviews r JOIN bookings b ON b.id = r.booking_id
                    JOIN tour_departures d ON d.id = b.departure_id
                    WHERE d.tour_id = ? AND r.status = 'visible'");
                $reviewQuery->execute([$tourId]);
                $review = $reviewQuery->fetch() ?: ['review_count' => 0, 'average_rating' => null];
                $factsTour['reviews'] = (int) $review['review_count'] > 0
                    ? ['count' => (int) $review['review_count'], 'average_rating' => $review['average_rating']]
                    : null;
            }

            if ($wantsPolicy) $factsTour['cancellation_policy'] = $this->policyFacts($tourId);
            $factsTours[] = $factsTour;
        }

        $facts = [
            'source' => 'Thông tin tour và dịch vụ công khai trên FlyHigh; cập nhật tại thời điểm tra cứu',
            'as_of_utc' => gmdate(DATE_ATOM),
            'budget_adult_vnd' => $budget,
            'requested_departure_range' => $departureRange,
            'popular_tours_ranked_by_visible_reviews' => $wantsPopular,
            'available_tours' => $factsTours,
            'promotion_data_available' => false,
        ];

        if ($wantsPolicy) $facts['cancellation_policy_data'] = $this->policyFacts(null);
        if ($userId !== null) $facts['customer_preferences'] = $this->preferencesForUser($userId);
        return ['facts' => $facts, 'cards' => $cards];
    }

    private function ownBookings(string $question, int $userId): array
    {
        $sql = 'SELECT b.booking_code, t.name AS tour_name, d.departure_date, b.status
            FROM bookings b
            JOIN tour_departures d ON d.id = b.departure_id
            JOIN tours t ON t.id = d.tour_id
            WHERE b.user_id = ?';
        $params = [$userId];
        $bookingCode = $this->requestedBookingCode($question);
        if ($bookingCode !== null) {
            $sql .= ' AND b.booking_code = ?';
            $params[] = $bookingCode;
        }
        $sql .= ' ORDER BY b.created_at DESC, b.id DESC LIMIT 5';
        $query = $this->db->prepare($sql);
        $query->execute($params);
        return array_map(static fn (array $booking): array => [
            'booking_code' => (string) ($booking['booking_code'] ?? ''),
            'tour_name' => (string) ($booking['tour_name'] ?? ''),
            'departure_date' => (string) ($booking['departure_date'] ?? ''),
            'status' => (string) ($booking['status'] ?? ''),
        ], $query->fetchAll());
    }

    private function requestedBookingCode(string $text): ?string
    {
        if (preg_match('/\bFH-[A-Z0-9]{24}\b/iu', $text, $match) !== 1) return null;
        return strtoupper($match[0]);
    }

    private function matchDestination(string $text): ?int
    {
        $rows = $this->db->query('SELECT id, name FROM destinations ORDER BY id')->fetchAll();
        $needle = mb_strtolower($text, 'UTF-8');
        foreach ($rows as $row) {
            $name = trim((string) $row['name']);
            if ($name !== '' && mb_stripos($needle, mb_strtolower($name, 'UTF-8'), 0, 'UTF-8') !== false) return (int) $row['id'];
        }
        return null;
    }

    private function matchCategory(string $text): ?int
    {
        $rows = $this->db->query('SELECT id, name FROM categories ORDER BY id')->fetchAll();
        $needle = mb_strtolower($text, 'UTF-8');
        foreach ($rows as $row) {
            $name = trim((string) $row['name']);
            if ($name !== '' && mb_stripos($needle, mb_strtolower($name, 'UTF-8'), 0, 'UTF-8') !== false) return (int) $row['id'];
        }
        return null;
    }

    private function matchTourNames(string $text): array
    {
        $query = $this->db->query("SELECT t.id, t.name FROM tours t WHERE t.status = 'active'
            AND EXISTS (SELECT 1 FROM tour_departures d WHERE d.tour_id = t.id AND " . self::OPEN_DEPARTURE . ')
            ORDER BY t.id DESC LIMIT 100');
        $needle = mb_strtolower($text, 'UTF-8');
        $ids = [];
        foreach ($query->fetchAll() as $row) {
            $name = trim((string) $row['name']);
            if ($name !== '' && mb_stripos($needle, mb_strtolower($name, 'UTF-8'), 0, 'UTF-8') !== false) $ids[] = (int) $row['id'];
        }
        return array_slice($ids, 0, 4);
    }

    private function extractBudget(string $text): ?int
    {
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*(?:triệu|tr|m)\b/iu', $text, $match) === 1) {
            $amount = (float) str_replace(',', '.', $match[1]);
            return $amount > 0 && $amount <= 10000 ? (int) round($amount * 1000000) : null;
        }
        if (preg_match('/(\d{1,3}(?:[.,]\d{3})+|\d+)\s*(?:vnđ|vnd|đồng|đ)\b/iu', $text, $match) === 1) {
            $digits = (int) preg_replace('/[.,]/', '', $match[1]);
            return $digits > 0 && $digits <= 10000000000 ? $digits : null;
        }
        return null;
    }

    /** @return array{0:string,1:string}|null Inclusive start and exclusive end dates. */
    private function extractDepartureRange(string $text): ?array
    {
        if (preg_match('/\b(\d{1,2})[\/.\-](\d{1,2})[\/.\-](20\d{2})\b/u', $text, $match) === 1) {
            $date = DateTimeImmutable::createFromFormat('!d-m-Y', $match[1] . '-' . $match[2] . '-' . $match[3]);
            $errors = DateTimeImmutable::getLastErrors();
            if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return [$date->format('Y-m-d'), $date->modify('+1 day')->format('Y-m-d')];
            }
        }

        if (preg_match('/\b(?:tháng|thang)\s*(\d{1,2})(?:\s*(?:năm)?\s*(20\d{2}))?\b/iu', $text, $match) !== 1) {
            return null;
        }
        $month = (int) $match[1];
        if ($month < 1 || $month > 12) return null;
        $year = isset($match[2]) && $match[2] !== '' ? (int) $match[2] : (int) gmdate('Y');
        if (!isset($match[2]) || $match[2] === '') {
            $currentMonth = (int) gmdate('n');
            if ($month < $currentMonth) $year++;
        }
        $start = DateTimeImmutable::createFromFormat('!Y-n-j', $year . '-' . $month . '-1');
        if ($start === false) return null;
        return [$start->format('Y-m-d'), $start->modify('+1 month')->format('Y-m-d')];
    }

    private function publicDeparture(array $departure): array
    {
        return [
            'id' => (int) $departure['id'],
            'departure_date' => (string) $departure['departure_date'],
            'return_date' => $departure['return_date'] === null ? null : (string) $departure['return_date'],
            'adult_price' => (string) $departure['adult_price'],
            'child_price' => (string) $departure['child_price'],
            'capacity' => (int) $departure['capacity'],
            'booked_seats' => (int) $departure['booked_seats'],
            'seats_left' => (int) $departure['seats_left'],
        ];
    }

    private function policyFacts(?int $tourId): array
    {
        if ($tourId !== null) {
            $query = $this->db->prepare('SELECT p.days_before, p.refund_percent, p.applies_to,
                    c.allowed_booking_status, c.allowed_payment_status, c.min_days_before,
                    c.allow_after_departure, c.require_reason
                FROM cancellation_conditions c JOIN cancellation_policies p ON p.id = c.policy_id
                WHERE c.tour_id = ? AND c.status = \'active\' ORDER BY c.min_days_before, c.id LIMIT 20');
            $query->execute([$tourId]);
            return $query->fetchAll();
        }
        return $this->db->query('SELECT days_before, refund_percent, applies_to FROM cancellation_policies ORDER BY days_before LIMIT 20')->fetchAll();
    }

    private function preferencesForUser(int $userId): array
    {
        $query = $this->db->prepare('SELECT category_id, destination_id, min_price, max_price
            FROM user_preferences WHERE user_id = ? ORDER BY id DESC LIMIT 5');
        $query->execute([$userId]);
        return $query->fetchAll();
    }

    private function safeImageUrl(string $url): ?string
    {
        $url = trim($url);
        if (filter_var($url, FILTER_VALIDATE_URL) && strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https') return $url;
        if (str_starts_with($url, '/assets/') && !str_contains($url, '..')) return $url;
        return null;
    }
}
