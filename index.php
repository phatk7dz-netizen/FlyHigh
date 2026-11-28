<?php
declare(strict_types=1);

require_once __DIR__ . '/Model/FlyHighModel.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $model = new FlyHighModel(Database::connection());
    $table = isset($_GET['table']) ? trim((string) $_GET['table']) : '';

    if ($table === '') {
        echo json_encode(['database' => getenv('DB_NAME') ?: 'flyhigh', 'tables' => $model->tables()], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    } else {
        $limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 100;
        echo json_encode($model->tableInfo($table, $limit), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    }
} catch (Throwable $exception) {
    http_response_code(500);
    echo json_encode(['error' => $exception->getMessage()], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
}
