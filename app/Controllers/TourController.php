<?php
declare(strict_types=1);
require_once __DIR__ . '/../Models/Tour.php';

final class TourController
{
    public function index(): void { $tours = (new Tour(Database::connection()))->all(trim((string)($_GET['q'] ?? ''))); require __DIR__ . '/../Views/tours/index.php'; }
    public function show(int $id): void { $tour = (new Tour(Database::connection()))->find($id); if (!$tour) { http_response_code(404); exit('Tour không tồn tại'); } require __DIR__ . '/../Views/tours/show.php'; }
}
