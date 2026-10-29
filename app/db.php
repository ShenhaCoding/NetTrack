<?php
// Database connection. Call db() anywhere to run a query.

function db(): PDO
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }

    $c = config('db');
    $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4";

    try {
        $pdo = new PDO($dsn, $c['user'], $c['password'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $ex) {
        http_response_code(500);
        exit('Cannot connect to the database: ' . e($ex->getMessage())
            . '. Make sure MySQL is running in XAMPP and that you imported database/schema.sql.');
    }

    // Use the same clock as PHP so times like "2 mins ago" are right.
    $pdo->exec("SET time_zone = '" . date('P') . "'");

    return $pdo;
}
