<?php
// Database updates (the files in databased/migrations) apply themselves.
// After a git pull, the first page load runs the new files, so nobody has to remember a command.
// databased/.migrated remembers the newest file that was run (it isn't in git).

function migration_files(): array
{
    $files = glob(dirname(BACKEND) . '/databased/migrations/*.sql') ?: [];
    sort($files);
    return $files;
}

function migrated_marker(): string
{
    return dirname(BACKEND) . '/databased/.migrated';
}

// Run every migration file, one statement at a time (each file is safe to run again).
function run_migrations(array $files): void
{
    foreach ($files as $file) {
        $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents($file));
        foreach (preg_split('/;\s*$/m', $sql) as $statement) {
            if (trim($statement) !== '') {
                db()->exec($statement);
            }
        }
    }
    if ($files) {
        file_put_contents(migrated_marker(), basename(end($files)));
    }
}

// Checked on every page load, and cheap: it only runs the migrations when there's a newer file.
function apply_new_migrations(): void
{
    $files = migration_files();
    if ($files && @file_get_contents(migrated_marker()) !== basename(end($files))) {
        run_migrations($files);
    }
}
