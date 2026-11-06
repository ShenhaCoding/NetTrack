<?php
// NetTrack's automated tests. Run them all:
//
//   docker compose run --rm tests
//
// Or only the files whose name has a word in it (here tests/devices-test.php):
//
//   docker compose run --rm tests php tests/run.php devices
//
// The tests use their own database, nettrack_test, made fresh from databased/schema/schema.sql
// at every run, so your real devices and accounts are never touched.
//
// How it works: this script starts a small PHP web server with NetTrack in it, then the tests
// send requests to the API the way the pages do, and check the answers (tests/*-test.php).
// Ends with exit code 1 when a test fails.

if (PHP_SAPI !== 'cli') {
    exit('Run this file from the command line.');
}

// The tests delete everything in their database: never let them near the real one
$database = getenv('DB_NAME') ?: '';
if (!str_ends_with($database, '_test')) {
    fwrite(STDERR, "The tests empty their database, so DB_NAME must end with _test (it's \"$database\").\n"
        . "Run them with: docker compose run --rm tests\n");
    exit(1);
}

require dirname(__DIR__) . '/backend/src/bootstrap.php';
require __DIR__ . '/helpers.php';

$started = microtime(true);
$only = $argv[1] ?? '';
$files = array_values(array_filter(glob(__DIR__ . '/*-test.php'), fn($file) => str_contains(basename($file), $only)));
if (!$files) {
    fwrite(STDERR, "No test file has \"$only\" in its name.\n");
    exit(1);
}

echo 'NetTrack tests (database ' . config('db')['name'] . ')' . PHP_EOL;
fresh_database();
start_server();

$passed = 0;
$failed = [];
foreach ($files as $file) {
    $TESTS = [];
    require $file; // each test file adds its tests with test()
    echo PHP_EOL . basename($file) . PHP_EOL;

    foreach ($TESTS as $name => $run) {
        try {
            $run();
            $passed++;
            echo '  ' . colour('ok', 32) . "    $name" . PHP_EOL;
        } catch (Throwable $ex) {
            $failed[] = $name;
            echo '  ' . colour('FAIL', 31) . "  $name" . PHP_EOL;
            echo '        ' . str_replace("\n", "\n        ", failure_text($ex)) . PHP_EOL;
        }
    }
}

stop_server();

$seconds = round(microtime(true) - $started, 1);
echo PHP_EOL;
if ($failed) {
    echo colour(count($failed) . ' failed', 31) . ", $passed passed ($seconds s)" . PHP_EOL;
    $errors = server_errors();
    if ($errors) {
        echo PHP_EOL . 'PHP errors from the server:' . PHP_EOL . $errors . PHP_EOL;
    }
    exit(1);
}
echo colour("All $passed tests passed", 32) . " ($seconds s)" . PHP_EOL;
