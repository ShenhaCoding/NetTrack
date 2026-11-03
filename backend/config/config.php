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
    ],

    // Login protection (backend/src/auth.php)
    'login' => [
        'max_tries'    => 5,  // wrong passwords...
        'lock_minutes' => 15, // ...within this many minutes lock the login this long
        'idle_minutes' => 30, // sign out after this long without clicks or typing
    ],

    'devices_per_page' => 10,
];
