<?php
// Loaded at the top of every page. Sets up the config, the session
// and all the helper functions the pages use.

define('ROOT', dirname(__DIR__));

$config = require ROOT . '/config/config.php';
if (is_file(ROOT . '/config/config.local.php')) {
    $config = array_replace_recursive($config, require ROOT . '/config/config.local.php');
}

date_default_timezone_set($config['timezone']);

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

require __DIR__ . '/helpers.php';
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/devices.php';
require __DIR__ . '/activity.php';
require __DIR__ . '/monitor.php';
require __DIR__ . '/views/icons.php';
