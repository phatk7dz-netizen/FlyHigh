<?php
$hostValue = getenv('FLYHIGH_DB_HOST');
$host = trim($hostValue === false || $hostValue === '' ? '127.0.0.1' : $hostValue);
$portValue = getenv('FLYHIGH_DB_PORT');
$port = $portValue === false || $portValue === '' ? 3306 : filter_var($portValue, FILTER_VALIDATE_INT);
$dbValue = getenv('FLYHIGH_DB_NAME');
$db = trim($dbValue === false || $dbValue === '' ? 'flyhigh' : $dbValue);
$userValue = getenv('FLYHIGH_DB_USER');
$user = $userValue === false ? 'root' : $userValue;
$passValue = getenv('FLYHIGH_DB_PASSWORD');
$pass = $passValue === false ? '' : $passValue;

if ($host === '' || $port === false || $port < 1 || $port > 65535
    || !preg_match('/^[A-Za-z0-9_]+$/D', $db)) {
    throw new RuntimeException('Invalid FlyHigh database configuration.');
}