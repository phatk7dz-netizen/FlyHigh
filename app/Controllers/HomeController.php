<?php
declare(strict_types=1);

require_once __DIR__ . '/../Models/Tour.php';
require_once __DIR__ . '/../Models/ClientContent.php';

function home_controller_index(): void
{
    $tours = $destinations = $reviews = $articles = [];
    try {
        $db = db_connection();
        $tours = tour_all($db, '', 6);
        $destinations = array_slice(tour_destinations($db), 0, 4);
        $reviews = client_content_reviews($db, null, 3);
        $articles = client_content_articles($db, 3);
    } catch (PDOException $exception) {
        error_log('FlyHigh could not load home content: ' . $exception->getCode());
    }
    view('home', compact('tours', 'destinations', 'reviews', 'articles'));
}
