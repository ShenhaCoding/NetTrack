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
        $detail = 'Cannot connect to the database: ' . $ex->getMessage() . '. Is the db container running?';
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, $detail . PHP_EOL);
            exit(1);
        }
        // The page shows a plain message; the details go to the log (docker compose logs app)
        error_log($detail);
        json_error("NetTrack can't reach its database right now, so nothing can be shown or saved. "
            . 'Try again in a minute. If it stays like this, whoever runs NetTrack can start the database: '
            . 'docker compose start db', 503);
    }

    // Use PHP's clock, so times like "2 mins ago" are right.
    $pdo->exec("SET time_zone = '" . date('P') . "'");

    return $pdo;
}
