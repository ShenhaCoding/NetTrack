<?php
// Sends a test email, to check the email account in deploy/.env (deploy/email-setup.sh runs it).
//
//   docker compose exec app php backend/scripts/send-test-email.php you@example.com
//   (on the server, run it in the deploy folder)

if (PHP_SAPI !== 'cli') {
    exit('Run this file from the command line.');
}

require __DIR__ . '/../src/bootstrap.php';

$to = trim($argv[1] ?? '');
if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
    fail('Which email address? For example: php backend/scripts/send-test-email.php you@example.com');
}
if (config('email')['host'] === '') {
    fail('No email account is set up: MAIL_HOST is empty (deploy/.env). Run deploy/email-setup.sh.');
}

try {
    send_email($to, 'NetTrack test email', "Hi,\n\nThis is a test from NetTrack: its emails can reach you.\n"
        . "Alert emails and the weekend backups will come from this address.\n\n"
        . 'NetTrack: ' . config('app_url') . "\n");
} catch (RuntimeException $e) {
    fail("The email wasn't sent. " . $e->getMessage());
}
echo "Sent a test email to $to. Check its inbox (and the Spam folder)." . PHP_EOL;

function fail(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}
