<?php
declare(strict_types=1);

require_once __DIR__ . '/Database.php';

final class FlyHighModel
{
    public function __construct(private readonly PDO $db)
    {
    }

    /** @return list<string> */
    public function tables(): array
    {
        $statement = $this->db->query('SHOW TABLES');
        return array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    /** @return list<array<string, mixed>> */
    public function columns(string $table): array
    {
        $this->assertTable($table);
        return $this->db->query('DESCRIBE `' . $table . '`')->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function rows(string $table, int $limit = 100): array
    {
        $this->assertTable($table);
        $limit = max(1, min($limit, 500));
        return $this->db->query('SELECT * FROM `' . $table . '` LIMIT ' . $limit)->fetchAll();
    }

    /** @return array<string, mixed> */
    public function tableInfo(string $table, int $limit = 100): array
    {
        return [
            'table' => $table,
            'columns' => $this->columns($table),
            'rows' => $this->rows($table, $limit),
        ];
    }

    private function assertTable(string $table): void
    {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || !in_array($table, $this->tables(), true)) {
            throw new InvalidArgumentException('Tên bảng không hợp lệ hoặc không tồn tại.');
        }
    }
}
