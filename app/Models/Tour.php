<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/database.php';

final class Tour
{
    private PDO $db;
    public function __construct(PDO $db) { $this->db = $db; }
    public function all(string $search = ''): array
    {
        if ($search !== '') {
            $q = $this->db->prepare('SELECT t.*, d.name AS destination FROM tours t LEFT JOIN destinations d ON d.id = t.destination_id WHERE t.status = \'active\' AND (t.name LIKE :tour_search OR d.name LIKE :destination_search) ORDER BY t.id DESC');
            $term = "%{$search}%";
            $q->execute(['tour_search' => $term, 'destination_search' => $term]);
            return $q->fetchAll();
        }
        return $this->db->query('SELECT t.*, d.name AS destination FROM tours t LEFT JOIN destinations d ON d.id = t.destination_id WHERE t.status = \'active\' ORDER BY t.id DESC')->fetchAll();
    }
    public function find(int $id): ?array
    {
        $q = $this->db->prepare("SELECT * FROM tours WHERE id = :id AND status = 'active' LIMIT 1");
        $q->execute(['id' => $id]);
        return $q->fetch() ?: null;
    }
}
