<?php
// NetTrack settings.
//
// Different values on your computer? Create backend/config/config.local.php
// with only the values to change, for example:
//
//   <?php
//   return ['monitor' => ['timeout_ms' => 2000]];
//
// config.local.php isn't in git, so each teammate can have their own.

return [
    'timezone' => 'Asia/Manila',

    // Docker sets the DB_* values (see docker-compose.yml);
    // the values after ?: are only a fallback.
    'db' => [
        'host'     => getenv('DB_HOST') ?: '127.0.0.1',
        'port'     => (int) (getenv('DB_PORT') ?: 3306),
        'name'     => getenv('DB_NAME') ?: 'nettrack',
        'user'     => getenv('DB_USER') ?: 'root',
        'password' => getenv('DB_PASSWORD') ?: '',
    ],

    // Automatic status checks
    'monitor' => [
        'interval_seconds' => 60,   // ping each device about once a minute
        'timeout_ms'       => 1000, // wait up to 1 second for a reply
        // If ping gets no answer (Windows PCs, printers), these ports are tried: web (80, 443),
        // SSH (22), Windows (135, 445, Remote Desktop 3389), printers (9100), iPhones (62078).
        'ports'            => [80, 443, 22, 135, 445, 3389, 9100, 62078],
        // The router of each network NetTrack checks (always on), separated by commas,
        // e.g. '192.168.100.1, 192.168.1.1'. If a router doesn't answer, NetTrack can't reach its
        // network (the addresses with the same first three numbers): the checks pause there and
        // its devices keep their status instead of turning Offline. Other networks are checked
        // as usual. Empty = don't check. Set it on a server outside your networks
        // (NETWORK_CHECK in deploy/.env, see DEPLOY.md).
        'network_check'    => getenv('NETWORK_CHECK') ?: '',
    ],

    // Login protection (backend/src/auth.php)
    'login' => [
        'max_tries'    => 5,  // wrong passwords...
        'lock_minutes' => 15, // ...within this many minutes lock the login this long
        'idle_minutes' => 30, // sign out after this long without clicks or typing
    ],

    // Email alerts (backend/src/email-alerts.php). Each person turns them on in Settings -> Accounts.
    // Out of the box they go to Mailpit, a pretend inbox at http://localhost:8025 (nothing is really
    // sent). To send real emails, put your email account in config.local.php: see README.md.
    // On a server the MAIL_* values in deploy/.env are used; an empty MAIL_HOST sends no emails.
    'email' => [
        'host'     => getenv('MAIL_HOST') === false ? 'mailpit' : getenv('MAIL_HOST'), // e.g. smtp.gmail.com
        'port'     => (int) (getenv('MAIL_PORT') ?: 1025), // e.g. 587
        'secure'   => getenv('MAIL_SECURE') ?: '',         // '' = none (Mailpit), 'tls' = STARTTLS (port 587), 'ssl' = port 465
        'username' => getenv('MAIL_USERNAME') ?: '',
        'password' => getenv('MAIL_PASSWORD') ?: '',       // for Gmail: an app password, not your normal password
        'from'     => getenv('MAIL_FROM') ?: 'nettrack@localhost',
        'every_minutes' => 10,   // at most one alert email per person this often; alerts in between come together
    ],

    // The address people open NetTrack at, for the link in emails.
    // When it starts with https:// (on a server), the sign-in cookie is only sent over https.
    'app_url' => getenv('APP_URL') ?: 'http://localhost:8080',

    'devices_per_page' => 10,
];
