<?php
// Loaded first by every API file in backend/api/ and by backend/scripts/check-status.php.
// Sets up the config, the session and all the helper functions.

define('BACKEND', dirname(__DIR__));

$config = require BACKEND . '/config/config.php';
if (is_file(BACKEND . '/config/config.local.php')) {
    $config = array_replace_recursive($config, require BACKEND . '/config/config.local.php');
}

date_default_timezone_set($config['timezone']);

require __DIR__ . '/helpers.php';
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/users.php';
require __DIR__ . '/devices.php';
require __DIR__ . '/activity.php';
require __DIR__ . '/history.php';
require __DIR__ . '/monitor.php';

if (PHP_SAPI !== 'cli') {
    // Errors come back as JSON too, so the pages can show a message instead of breaking.
    ini_set('display_errors', '0');
    set_exception_handler(function (Throwable $ex) {
        error_log((string) $ex);
        json_error('Something went wrong on the server. Check the PHP error log for details.', 500);
    });

    // SameSite=Lax: the browser doesn't send the session cookie with requests from other websites.
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    // Keep sessions on disk longer than the idle sign-out, so that sign-out is what ends them
    ini_set('session.gc_maxlifetime', (string) ($config['login']['idle_minutes'] * 60 + 3600));
    session_start();

    // CSRF protection: changes (POST, PUT, DELETE) must be sent as JSON. A form on another
    // website can't send JSON to NetTrack without the browser asking NetTrack first (CORS).
    if (in_array(request_method(), ['POST', 'PUT', 'DELETE'], true) && !is_json_request()) {
        json_error('Send the data as JSON (Content-Type: application/json).', 415);
    }
}
