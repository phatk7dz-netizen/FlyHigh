<?php
declare(strict_types=1);
require_once __DIR__ . '/../Models/Tour.php';
require_once __DIR__ . '/../Models/ClientContent.php';

final class TourController
{
    public function index(): void
    {
        $model = new Tour(Database::connection());
        $destinations = $model->destinations();
        $filters = [];
        foreach (['q', 'destination', 'min', 'max', 'days', 'departure', 'guests', 'sort'] as $key) {
            $filters[$key] = input_text($_GET, $key);
        }
        $filters['sort'] = in_array($filters['sort'], ['date', 'price-asc', 'price-desc'], true) ? $filters['sort'] : 'date';
        $filterError = $this->validateFilters($filters);
        $tours = $filterError === null ? $model->all($filters['q'], null, $filters) : [];
        $count = count($tours);
        $pageCount = max(1, (int) ceil($count / 12));
        $page = min($pageCount, max(1, (int) input_text($_GET, 'page')));
        $tours = array_slice($tours, ($page - 1) * 12, 12);
        view('tours/index', compact('tours', 'destinations', 'filters', 'filterError', 'count', 'page', 'pageCount'));
    }

    public function show(string $id): void
    {
        $tour = ctype_digit($id) ? (new Tour(Database::connection()))->find((int)$id) : null;
        if (!$tour) {
            (new ErrorController())->notFound();
            return;
        }
        $reviews = (new ClientContent(Database::connection()))->reviews((int) $tour['id']);
        view('tours/show', compact('tour', 'reviews'));
    }

    private function validateFilters(array $filters): ?string
    {
        if (!text_fits($filters['q'], 200)) return 'Từ khóa tìm kiếm cần tối đa 200 ký tự.';
        if ($filters['departure'] !== '' && !valid_iso_date($filters['departure'])) return 'Ngày khởi hành không hợp lệ.';
        foreach (['destination' => 1, 'min' => 0, 'max' => 0, 'days' => 1, 'guests' => 1] as $key => $minimum) {
            if ($filters[$key] !== '' && filter_var($filters[$key], FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum]]) === false) {
                return 'Vui lòng nhập giá, điểm đến, số ngày và số khách hợp lệ.';
            }
        }
        if ($filters['min'] !== '' && $filters['max'] !== '' && (int) $filters['min'] > (int) $filters['max']) {
            return 'Giá thấp nhất cần nhỏ hơn hoặc bằng giá cao nhất.';
        }
        if ((int) $filters['guests'] > 50) return 'Mỗi đơn đặt tối đa 50 khách.';
        return null;
    }
}
