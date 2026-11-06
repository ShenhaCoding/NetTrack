<?php
// Updates an existing database: runs every file in databased/migrations, in order.
// Each file is safe to run more than once.
//
// You rarely need this by hand: the first page load after a git pull runs new files by
// itself, and so does the monitor container when it starts. To run it by hand:
//   docker compose exec app php backend/scripts/migrate.php
//
// A new database already gets everything from databased/schema/schema.sql.
// New table or column? Add it to schema.sql AND to a new migration file.

if (PHP_SAPI !== 'cli') {
    exit('Run this file from the command line.');
}

require __DIR__ . '/../src/bootstrap.php';

$files = migration_files();
run_migrations($files); // one statement at a time, so an error stops here with a message
foreach ($files as $file) {
    echo 'Ran ' . basename($file) . PHP_EOL;
}
echo 'The database is up to date.' . PHP_EOL;
