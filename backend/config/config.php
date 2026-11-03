<?php
// NetTrack settings.
//
// Need different values on your computer (for example a longer ping wait)?
// Create backend/config/config.local.php with only the values you want to change:
//
//   <?php
//   return ['monitor' => ['timeout_ms' => 2000]];
//
// config.local.php is ignored by git, so every teammate can keep their own.

return [
    'timezone' => 'Asia/Manila',

    // Docker sets the DB_* environment variables (see docker-compose.yml).
    // The values after ?: are only used when they are missing.
    'db' => [
        'host'     => getenv('DB_HOST') ?: '127.0.0.1',
        'port'     => (int) (getenv('DB_PORT') ?: 3306),
        'name'     => getenv('DB_NAME') ?: 'nettrack',
        'user'     => getenv('DB_USER') ?: 'root',
        'password' => getenv('DB_PASSWORD') ?: '',
    ],

    // Automatic status checks (see "Automatic status" in README.md)
    'monitor' => [
        'interval_seconds' => 60,   // ping each device about once a minute
        'timeout_ms'       => 1000, // wait up to 1 second for each reply
        // No answer to ping? (Windows PCs and many printers block it.) The device still counts
        // as Online if one of these ports accepts a connection: web page (80, 443), SSH (22),
        // Windows (135, 445, Remote Desktop 3389), printers (9100), iPhones and iPads (62078).
        'ports'            => [80, 443, 22, 135, 445, 3389, 9100, 62078],
    ],

    // Login protection (see backend/src/auth.php)
    'login' => [
        'max_tries'    => 5,  // this many wrong passwords...
        'lock_minutes' => 15, // ...within this many minutes lock the login for this long
        'idle_minutes' => 30, // sign out after this long without any clicks or typing
    ],

    'devices_per_page' => 10,
];
