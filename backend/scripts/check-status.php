<?php
// Pings the automatic devices from the command line.
// The monitor container runs it with --watch (every minute), so you don't have to.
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
