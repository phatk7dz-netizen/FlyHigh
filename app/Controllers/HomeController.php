<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/Tour.php';
require_once __DIR__ . '/../Models/ClientContent.php';

final class HomeController
{
    public function index(): void
    {
        $tours = $destinations = $reviews = $articles = [];
        try {
            $db = Database::connection();
            $tourModel = new Tour($db);
            $content = new ClientContent($db);
            $tours = $tourModel->all('', 6);
            $destinations = array_slice($tourModel->destinations(), 0, 4);
            $reviews = $content->reviews(null, 3);
            $articles = $content->articles(3);
        } catch (PDOException $exception) {
            error_log('FlyHigh could not load home content: ' . $exception->getCode());
        }
        view('home', compact('tours', 'destinations', 'reviews', 'articles'));
    }
}
