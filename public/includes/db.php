<?php
require_once __DIR__ . '/../config.php';

$host = DATABASE_HOST;
$db = DATABASE;
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

// PHP und Datenbank rechnen in derselben Zeitzone (sonst bleiben Termine stundenlang zu lange sichtbar).
// TIMEZONE fehlt in älteren config.php: dann Europe/Berlin.
date_default_timezone_set(defined('TIMEZONE') ? TIMEZONE : 'Europe/Berlin');

try {
     global $pdo;
     $pdo = new PDO($dsn, DATABASE_USER, DATABASE_PASSWORD, $options);
     $pdo->exec("SET time_zone = '" . date('P') . "'");
} catch (PDOException $e) {
     throw new PDOException($e->getMessage(), (int)$e->getCode());
}
?>
