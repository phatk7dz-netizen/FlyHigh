<?php
require_once __DIR__ . '/../Models/Tour.php';

class TourController
{
    public function index(): void
    {
        $destinations = Tour::destinations();
        $filters = [];
        foreach (['q', 'destination', 'min', 'max', 'days', 'sort', 'departure', 'guests'] as $key) {
            $filters[$key] = is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
        }
        $filters['q'] = mb_substr(preg_replace('/\s+/u', ' ', $filters['q']) ?? '', 0, 200);
        $filters['sort'] = in_array($filters['sort'], ['date', 'price-asc', 'price-desc'], true) ? $filters['sort'] : 'date';
        $filterError = '';
        foreach (['min' => 0, 'max' => 0, 'days' => 1, 'guests' => 1] as $key => $minimum) {
            if ($filters[$key] !== '' && filter_var($filters[$key], FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum]]) === false) {
                $filterError = 'Vui lòng nhập giá, số ngày và số khách hợp lệ.';
            }
        }
        if ($filters['min'] !== '' && $filters['max'] !== '' && (int) $filters['min'] > (int) $filters['max']) {
            $filterError = 'Giá tối thiểu phải nhỏ hơn hoặc bằng giá tối đa.';
        }
        $allTours = $filterError ? [] : Tour::all($filters['q']);
        $tours = [];
        foreach ($allTours as $tour) {
            if (($filters['destination'] !== '' && $tour['location'] !== $filters['destination'])
                || (is_numeric($filters['days']) && $tour['days'] !== (int) $filters['days'])) {
                continue;
            }
            $matches = array_values(array_filter($tour['departures'], static function (array $schedule) use ($filters): bool {
                return (!is_numeric($filters['min']) || $schedule['price'] >= (float) $filters['min'])
                    && (!is_numeric($filters['max']) || $schedule['price'] <= (float) $filters['max'])
                    && ($filters['departure'] === '' || $schedule['date'] >= $filters['departure'])
                    && (!is_numeric($filters['guests']) || $schedule['seats'] >= (int) $filters['guests']);
            }));
            if ($matches) {
                $tour['date'] = $matches[0]['date'];
                $tour['seats'] = $matches[0]['seats'];
                $tour['price'] = min(array_column($matches, 'price'));
                $tours[] = $tour;
            }
        }
        usort($tours, static function (array $first, array $second) use ($filters): int {
            if (!Tour::isOpen($first) || !Tour::isOpen($second)) {
                return Tour::isOpen($second) <=> Tour::isOpen($first);
            }
            return match ($filters['sort']) {
                'price-asc' => $first['price'] <=> $second['price'],
                'price-desc' => $second['price'] <=> $first['price'],
                default => $first['date'] <=> $second['date'],
            };
        });
        $totalTours = count($tours);
        $pageCount = max(1, (int) ceil($totalTours / 12));
        $page = max(1, min($pageCount, (int) ($_GET['page'] ?? 1)));
        $tours = array_slice($tours, ($page - 1) * 12, 12);
        require __DIR__ . '/../Views/tours/index.php';
    }

    public function show(int $id): void
    {
        foreach (Tour::all('', $id) as $tour) {
            if ($tour['id'] === $id) {
                $itinerary = Tour::itinerary($id);
                $images = Tour::images($id);
                $reviews = GuestContent::reviews($id);
                $minimumDays = Tour::minimumDays();
                require __DIR__ . '/../Views/tours/show.php';
                return;
            }
        }
        http_response_code(404);
        $pageTitle = 'Không tìm thấy tour';
        require __DIR__ . '/../Views/layouts/header.php';
        echo '<section class="section container"><h1>Không tìm thấy tour</h1></section>';
        require __DIR__ . '/../Views/layouts/footer.php';
    }
}
