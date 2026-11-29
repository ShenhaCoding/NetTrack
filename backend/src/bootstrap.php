<?php
// Loaded first by every API file and script: settings, session and all helper functions.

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
require __DIR__ . '/scan.php';
require __DIR__ . '/csv.php';
require __DIR__ . '/xlsx.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/email-alerts.php';
require __DIR__ . '/migrations.php';

if (PHP_SAPI !== 'cli') {
    // Errors are sent as JSON too, so pages can show a message.
    ini_set('display_errors', '0');
    set_exception_handler(function (Throwable $ex) {
        error_log((string) $ex);
        json_error('Something went wrong on the server. Check the PHP error log for details.', 500);
    });

    // New database updates from a git pull apply themselves (backend/src/migrations.php)
    apply_new_migrations();

    // SameSite=Lax: other websites can't use our session cookie.
    // Secure on a server with https: the cookie is never sent unencrypted.
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => uses_https()]);
    // Keep session files longer than the idle sign-out, so the sign-out decides
    ini_set('session.gc_maxlifetime', (string) ($config['login']['idle_minutes'] * 60 + 3600));
    session_start();

    // CSRF protection: changes (POST, PUT, DELETE) must be sent as JSON.
    // Other websites can't send JSON here without the browser asking first (CORS).
    if (in_array(request_method(), ['POST', 'PUT', 'DELETE'], true) && !is_json_request()) {
        json_error('Send the data as JSON (Content-Type: application/json).', 415);
    }
}
