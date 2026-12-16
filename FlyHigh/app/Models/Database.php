<?php
final class Database
{
    public static function connection(): PDO
    {
        static $connection;
        if ($connection === null) {
            require __DIR__ . '/../../config/database.php';
            $connection = new PDO("mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4", $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        }
        return $connection;
    }
}