<?php
require_once __DIR__ . '/../Models/Article.php';
require_once __DIR__ . '/../Models/GuestContent.php';
require_once __DIR__ . '/../Models/Tour.php';

final class ContentController
{
    public function articles(?int $id = null): void
    {
        $articles = Article::published($id);
        $article = $id === null ? null : ($articles[$id] ?? null);
        if ($id !== null && !$article) {
            http_response_code(404);
        }
        require __DIR__ . '/../Views/articles.php';
    }

    public function policies(): void
    {
        $settings = GuestContent::settings();
        $minimumDays = Tour::minimumDays();
        $refundPolicies = GuestContent::refundPolicies();
        $cancellationConditions = GuestContent::cancellationConditions();
        require __DIR__ . '/../Views/policies.php';
    }

    public function reviews(): void
    {
        $reviews = GuestContent::reviews();
        require __DIR__ . '/../Views/reviews-page.php';
    }
}
