<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
header('Content-Type: application/json; charset=utf-8');
try {
    $db = Database::connection();
    $tables = $db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $table = trim((string)($_GET['table'] ?? ''));
    $result = ['database' => getenv('DB_NAME') ?: 'flyhigh', 'tables' => $tables];
    if ($table !== '') {
        if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || !in_array($table, $tables, true)) throw new InvalidArgumentException('Tên bảng không hợp lệ');
        $result['columns'] = $db->query("DESCRIBE `{$table}`")->fetchAll();
        $result['rows'] = $db->query("SELECT * FROM `{$table}` LIMIT 100")->fetchAll();
    }
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
} catch (Throwable $e) { http_response_code(500); echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE); }
