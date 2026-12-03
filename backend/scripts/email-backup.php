<?php
// Emails a database backup as an attached file. deploy/backup.sh runs it on Saturdays and Sundays
// for BACKUP_EMAIL in deploy/.env, so a copy is safe even if the server is lost.
//
//   docker compose exec app php backend/scripts/email-backup.php you@example.com deploy/backups/nettrack-2026-12-05-0230.sql.gz
//   (on the server, run it in the deploy folder; or simply:  bash backup.sh --email)

if (PHP_SAPI !== 'cli') {
    exit('Run this file from the command line.');
}

require __DIR__ . '/../src/bootstrap.php';

[, $to, $file] = $argv + [null, '', ''];
$to = trim($to);
if (!filter_var($to, FILTER_VALIDATE_EMAIL) || $file === '') {
    fail('Usage: php backend/scripts/email-backup.php you@example.com deploy/backups/nettrack-....sql.gz');
}
if (!is_file($file)) {
    fail("There is no backup file $file.");
}
if (config('email')['host'] === '') {
    fail('No email account is set up: MAIL_HOST is empty (deploy/.env). Run deploy/email-setup.sh.');
}

[$subject, $body] = backup_email($file);
try {
    send_email($to, $subject, $body, [basename($file) => $file]);
} catch (RuntimeException $e) {
    fail("The backup wasn't emailed. " . $e->getMessage());
}
echo 'Emailed ' . basename($file) . " to $to." . PHP_EOL;

function fail(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}
