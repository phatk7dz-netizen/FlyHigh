<?php
declare(strict_types=1);
require_once __DIR__ . '/../Models/Tour.php';
require_once __DIR__ . '/../Models/ClientContent.php';

function tour_controller_index(): void
{
    $db = db_connection();
    $destinations = tour_destinations($db);
    $filters = [];
    foreach (['q', 'destination', 'min', 'max', 'days', 'departure', 'guests', 'sort'] as $key) {
        $filters[$key] = input_text($_GET, $key);
    }
    $filters['sort'] = in_array($filters['sort'], ['date', 'price-asc', 'price-desc'], true) ? $filters['sort'] : 'date';
    $filterError = tour_controller_validate_filters($filters);
    $tours = $filterError === null ? tour_all($db, $filters['q'], null, $filters) : [];
    $count = count($tours);
    $pageCount = max(1, (int) ceil($count / 12));
    $page = min($pageCount, max(1, (int) input_text($_GET, 'page')));
    $tours = array_slice($tours, ($page - 1) * 12, 12);
    view('tours/index', compact('tours', 'destinations', 'filters', 'filterError', 'count', 'page', 'pageCount'));
}

function tour_controller_show(string $id): void
{
    $tour = ctype_digit($id) ? tour_find(db_connection(), (int)$id) : null;
    if (!$tour) {
        error_controller_not_found();
        return;
    }
    $reviews = client_content_reviews(db_connection(), (int) $tour['id']);
    view('tours/show', compact('tour', 'reviews'));
}

function tour_controller_validate_filters(array $filters): ?string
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
