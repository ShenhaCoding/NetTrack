<?php
// Updates an existing database: runs every file in databased/migrations, in order.
// Each file is safe to run more than once.
//
// The monitor container runs this when it starts, so after pulling new code
// `docker compose up -d` is enough. To run it by hand:
//   docker compose exec app php backend/scripts/migrate.php
//
// A new database already gets everything from databased/schema/schema.sql.
// New table or column? Add it to schema.sql AND to a new migration file.

if (PHP_SAPI !== 'cli') {
    exit('Run this file from the command line.');
}

require __DIR__ . '/../src/bootstrap.php';

$files = glob(dirname(BACKEND) . '/databased/migrations/*.sql');
sort($files);

foreach ($files as $file) {
    // One statement at a time, so an error stops here with a message
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents($file));
    foreach (preg_split('/;\s*$/m', $sql) as $statement) {
        if (trim($statement) !== '') {
            db()->exec($statement);
        }
    }
    echo 'Ran ' . basename($file) . PHP_EOL;
}
echo 'The database is up to date.' . PHP_EOL;
