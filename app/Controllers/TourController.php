<?php
declare(strict_types=1);
require_once __DIR__ . '/../Models/Tour.php';

final class TourController
{
    public function index(): void { $tours = (new Tour(Database::connection()))->all(trim((string)($_GET['q'] ?? ''))); require __DIR__ . '/../Views/tours/index.php'; }
    public function show(string $id): void
    {
        $tourId = filter_var($id, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 4294967295],
        ]);
        if ($tourId === false) {
            (new ErrorController())->notFound();
            return;
        }

        $tour = (new Tour(Database::connection()))->find($tourId);
        if (!$tour) {
            (new ErrorController())->notFound();
            return;
        }

        $currentUser = AuthMiddleware::currentUser();
        require __DIR__ . '/../Views/tours/show.php';
    }
}
