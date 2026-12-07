<?php
require_once __DIR__ . '/Database.php';

final class Article
{
    public static function published(?int $id = null): array
    {
        $db = Database::connection();
        $hasDate = (bool) $db->query("SHOW COLUMNS FROM posts LIKE 'published_at'")->fetch();
        $date = $hasDate ? 'published_at' : 'NULL';
        $sql = "SELECT id, title, thumbnail AS image, summary, content, $date AS published_at
                FROM posts WHERE status = :status";
        $params = ['status' => 'published'];
        if ($id !== null) {
            $sql .= ' AND id = :id';
            $params['id'] = $id;
        }
        $query = $db->prepare($sql . ($hasDate ? ' ORDER BY published_at DESC, id DESC' : ' ORDER BY id DESC'));
        $query->execute($params);
        return array_column($query->fetchAll(), null, 'id');
    }
}