<?php
declare(strict_types=1);
require_once __DIR__ . '/../Models/Tour.php';

final class TourController
{
    public function index(): void
    {
        $search = input_text($_GET, 'q');
        $tours = (new Tour(Database::connection()))->all($search);
        view('tours/index', compact('tours', 'search'));
    }

    public function show(string $id): void
    {
        $tour = ctype_digit($id) ? (new Tour(Database::connection()))->find((int)$id) : null;
        if (!$tour) {
            (new ErrorController())->notFound();
            return;
        }
        view('tours/show', ['tour' => $tour]);
    }
}
