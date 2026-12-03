<?php
// Email alerts: each person turns them on in Settings -> Accounts (they're off by default).
// The monitor calls send_alert_emails() after every check. Against spam, a person gets at most one
// email every 'every_minutes' (config 'email'): the alerts in between come together in one email.

function email_alerts_on(int $userId): bool
{
    $stmt = db()->prepare('SELECT email_alerts FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    return (bool) $stmt->fetchColumn();
}

// Turn email alerts on or off. Turning them on skips the alerts that already happened.
function set_email_alerts(int $userId, bool $on): void
{
    db()->prepare('UPDATE users
                   SET email_alerts = ?,
                       alerts_emailed_id = IF(?, (SELECT COALESCE(MAX(id), 0) FROM activity_logs), alerts_emailed_id)
                   WHERE id = ?')
        ->execute([(int) $on, (int) $on, $userId]);
}

// Email everyone who turned alerts on and has new ones, unless they got an email less than
// every_minutes ago (then the alerts wait for the next one). Returns how many emails were sent.
function send_alert_emails(): int
{
    if (config('email')['host'] === '') {
        return 0; // no email account set up on this server
    }
    $every = (int) config('email')['every_minutes'];
    $people = db()->query("SELECT id, username, email, alerts_emailed_id FROM users
                           WHERE email_alerts = 1
                             AND (alerts_emailed_at IS NULL OR alerts_emailed_at <= NOW() - INTERVAL $every MINUTE)")
        ->fetchAll();

    $sent = 0;
    foreach ($people as $person) {
        $stmt = db()->prepare('SELECT a.id, a.message, a.created_at FROM activity_logs a
                               WHERE ' . ALERTS_WHERE . ' AND a.id > ? ORDER BY a.id');
        $stmt->execute([$person['alerts_emailed_id']]);
        $alerts = $stmt->fetchAll();
        if (!$alerts) {
            continue;
        }

        try {
            send_email($person['email'], alert_email_subject($alerts), alert_email_body($person, $alerts));
        } catch (RuntimeException $ex) {
            error_log("Couldn't email alerts to {$person['email']}: " . $ex->getMessage()); // tried again next minute
            continue;
        }
        db()->prepare('UPDATE users SET alerts_emailed_id = ?, alerts_emailed_at = NOW() WHERE id = ?')
            ->execute([end($alerts)['id'], $person['id']]);
        $sent++;
    }
    return $sent;
}

// "NetTrack: Office Router went offline", or "NetTrack: 3 alerts (Office Router went offline, ...)"
function alert_email_subject(array $alerts): string
{
    $first = $alerts[0]['message'];
    return count($alerts) === 1 ? "NetTrack: $first" : 'NetTrack: ' . count($alerts) . " alerts ($first, ...)";
}

function alert_email_body(array $person, array $alerts): string
{
    $lines = array_map(
        fn($alert) => '  ' . str_pad(when_label(strtotime($alert['created_at'])), 22) . $alert['message'],
        array_slice($alerts, 0, 30)
    );
    if (count($alerts) > 30) {
        $lines[] = '  ...and ' . (count($alerts) - 30) . ' more (see Activity in NetTrack)';
    }

    return 'Hi ' . ucfirst($person['username']) . ",\n\n"
        . (count($alerts) === 1 ? 'NetTrack noticed this:' : 'NetTrack noticed these ' . count($alerts) . ' changes:') . "\n\n"
        . implode("\n", $lines) . "\n\n"
        . 'See your devices: ' . config('app_url') . "/devices\n\n"
        . "--\nYou get this email because Email alerts is on in NetTrack (Settings -> Accounts).\n"
        . "Turn it off there to stop these emails.\n";
}

// The "Send a test email" button in Settings -> Accounts
function send_test_email(array $user): void
{
    send_email($user['email'], 'NetTrack test email',
        'Hi ' . display_name($user) . ",\n\nThis is a test from NetTrack: alert emails can reach you.\n\n"
        . 'NetTrack: ' . config('app_url') . "\n");
}

// The weekend backup email (deploy/backup.sh -> backend/scripts/email-backup.php): its subject and
// text, for the backup file at $path.
function backup_email(string $path): array
{
    $name = basename($path);
    $made = is_file($path) ? filemtime($path) : time();
    $restore = "gunzip -c backups/$name | docker compose exec -T db sh -c 'mariadb -u root -p\"\$MARIADB_ROOT_PASSWORD\" nettrack'";

    return [
        'NetTrack backup ' . date('D j M Y', $made),
        "NetTrack's database backup is attached: $name (" . file_size_label(is_file($path) ? filesize($path) : 0) . '), made '
        . date('l j F Y \a\t g:i A', $made) . ".\n\n"
        . "Keep this email: it's the copy that stays safe even if the server is lost. It holds every device,\n"
        . "its history and the accounts (passwords only scrambled), so don't forward it.\n\n"
        . "To put it back on a NetTrack server (this replaces the data that's there):\n"
        . "  1. Copy the file into the server's NetTrack/deploy/backups folder.\n"
        . "  2. In the deploy folder run:\n"
        . "     $restore\n"
        . "More in DEPLOY.md, \"Backups\".\n\n"
        . "--\nSent by " . config('app_url') . " every Saturday and Sunday (BACKUP_EMAIL in deploy/.env).\n",
    ];
}

// 845 bytes, 52 KB, 1.3 MB
function file_size_label(int $bytes): string
{
    if ($bytes < 1024) {
        return "$bytes bytes";
    }
    if ($bytes < 1024 * 1024) {
        return round($bytes / 1024) . ' KB';
    }
    return round($bytes / 1048576, 1) . ' MB';
}
