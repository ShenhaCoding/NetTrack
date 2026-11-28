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

// A fingerprint of the backend code and migrations. When it changes (e.g. after a git pull),
// the monitor stops; Docker starts it again with the new code and runs the new migrations.
function code_version(): string
{
    clearstatcache();
    $files = glob(BACKEND . '/{src,config,scripts}/*.php', GLOB_BRACE) ?: [];
    $files = [...$files, ...migration_files()];
    return md5(implode(',', array_map(fn($file) => $file . filemtime($file), $files)));
}

$version = code_version();
do {
    $round = run_monitor_round(); // ['checked' => n, 'paused' => ['192.168.1.x' => '192.168.1.1', ...]]
    $emailed = send_alert_emails(); // only to people who turned Email alerts on
    $paused = array_map(fn($network, $router) => "$network (can't reach $router)", array_keys($round['paused']), $round['paused']);
    echo date('Y-m-d H:i:s') . "  Checked {$round['checked']} device(s)."
        . ($paused ? ' Checks paused for ' . implode(', ', $paused) . '.' : '')
        . ($emailed ? " Sent $emailed alert email(s)." : '') . PHP_EOL;

    if ($watch) {
        sleep(max(10, (int) config('monitor')['interval_seconds']));
        if (code_version() !== $version) {
            echo 'The code changed: restarting to use it.' . PHP_EOL;
            exit(0);
        }
    }
} while ($watch);
