<?php
require_once __DIR__ . '/../config/db.php';

try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    $sql = file_get_contents(__DIR__ . '/schema.sql');
    if ($sql === false) {
        throw new RuntimeException('Unable to read schema.sql');
    }

    $pdo->exec($sql);
    echo "Database initialized successfully.\n";
} catch (Throwable $e) {
    echo 'Database setup failed: ' . $e->getMessage() . "\n";
    exit(1);
}
