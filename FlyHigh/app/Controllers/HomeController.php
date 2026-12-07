<?php
require_once __DIR__ . '/../Models/Tour.php';
require_once __DIR__ . '/../Models/Article.php';
require_once __DIR__ . '/../Models/GuestContent.php';

class HomeController
{
    public function index(): void
    {
        $destinations = Tour::destinations();
        $tours = array_slice(array_values(array_filter(Tour::all(), [Tour::class, 'isOpen'])), 0, 3);
        $reviews = GuestContent::reviews();
        $articles = array_slice(Article::published(), 0, 3, true);
        require __DIR__ . '/../Views/home.php';
    }

    public function destinations(): void
    {
        $destinations = Tour::destinations();
        require __DIR__ . '/../Views/destinations.php';
    }
}
