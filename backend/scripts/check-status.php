<?php
// Runs the automatic status check from the command line, so devices are
// checked even when nobody has NetTrack open in a browser.
//
// The monitor container in docker-compose.yml keeps it running with --watch
// (checks every minute), so you don't need to start it yourself.
//
// See what it does:   docker compose logs -f monitor
// Check once by hand: docker compose exec app php backend/scripts/check-status.php

if (PHP_SAPI !== 'cli') {
    exit('Run this file from the command line.');
}

require __DIR__ . '/../src/bootstrap.php';

$watch = in_array('--watch', $argv, true);

do {
    $checked = run_status_checks();
    echo date('Y-m-d H:i:s') . "  Checked $checked device(s)." . PHP_EOL;

    if ($watch) {
        sleep(max(10, (int) config('monitor')['interval_seconds']));
    }
} while ($watch);
