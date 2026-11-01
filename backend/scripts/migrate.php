<?php
// Brings an existing database up to date by running every file in databased/migrations,
// in name order (001-..., 002-...). Each file is safe to run more than once.
//
// The monitor container runs this every time it starts (docker-compose.yml), so after
// pulling new code `docker compose up -d` is enough. To run it by hand:
//   docker compose exec app php backend/scripts/migrate.php
//
// A brand-new database already gets everything from databased/schema/schema.sql.
// Adding a table or column later? Put it in schema.sql AND in a new migration file.

if (PHP_SAPI !== 'cli') {
    exit('Run this file from the command line.');
}

require __DIR__ . '/../src/bootstrap.php';

$files = glob(dirname(BACKEND) . '/databased/migrations/*.sql');
sort($files);

foreach ($files as $file) {
    // One statement at a time, so an error in any of them stops here with a message
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents($file));
    foreach (preg_split('/;\s*$/m', $sql) as $statement) {
        if (trim($statement) !== '') {
            db()->exec($statement);
        }
    }
    echo 'Ran ' . basename($file) . PHP_EOL;
}
echo 'The database is up to date.' . PHP_EOL;
