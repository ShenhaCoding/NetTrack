<?php
// Runs the automatic status check from the command line, so devices are
// checked even when nobody has NetTrack open in a browser.
//
// Check once (use this with Windows Task Scheduler, repeating every 1 minute):
//   C:\xampp\php\php.exe C:\xampp\htdocs\NetTrack\backend\scripts\check-status.php
//
// Keep checking every minute until you close the window:
//   C:\xampp\php\php.exe C:\xampp\htdocs\NetTrack\backend\scripts\check-status.php --watch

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
