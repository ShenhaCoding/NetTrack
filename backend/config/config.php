<?php
// NetTrack settings.
//
// Need different values on your computer (for example a MySQL password)?
// Create backend/config/config.local.php with only the values you want to change:
//
//   <?php
//   return ['db' => ['password' => 'your-password']];
//
// config.local.php is ignored by git, so every teammate can keep their own.

return [
    'timezone' => 'Asia/Manila',

    // XAMPP defaults. DB_* environment variables win when they are set
    // (Docker sets them itself, see docker-compose.yml).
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
    ],

    'devices_per_page' => 10,
];
