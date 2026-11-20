<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/src/bootstrap.php';

$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
    getenv('DB_HOST'),
    getenv('DB_PORT'),
    getenv('DB_NAME')
);

try {
    $pdo = new PDO($dsn, getenv('DB_USER'), getenv('DB_PASSWORD'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $version = $pdo->query('SELECT VERSION()')->fetchColumn();
    echo "<h1>73! It works.</h1>";
    echo "<p>PHP " . PHP_VERSION . " connected to MariaDB " . htmlspecialchars($version) . "</p>";
    echo "<p>GD: " . (extension_loaded('gd') ? 'yes' : 'no') .
         ", EXIF: " . (extension_loaded('exif') ? 'yes' : 'no') . "</p>";
} catch (PDOException $e) {
    http_response_code(500);
    echo "DB connection failed: " . htmlspecialchars($e->getMessage());
}