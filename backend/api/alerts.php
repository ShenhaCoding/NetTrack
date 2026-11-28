<?php
// Alerts for the bell: devices that went offline or came back online.
// Also whether the automatic checks are paused, for the notice on every page.
//
//   GET  alerts.php                          -> {alerts, unread, checks}
//   POST alerts.php?action=seen  {seen_id}   -> {unread}   (the bell popup was opened)
//
// Pages ask for these every 30 seconds (frontend/src/hooks/alerts.js).

require __DIR__ . '/../src/bootstrap.php';
$user = require_user();
session_write_close(); // the session isn't changed, so other requests don't wait

$action = $_GET['action'] ?? '';

if (request_method() === 'GET') {
    json_response([
        'alerts' => latest_alerts(),
        'unread' => unread_alert_count($user['id']),
        'checks' => checks_status(), // {paused: false} or {paused: true, reason, networks, title, since, message}
    ]);
}

if (request_method() === 'POST' && $action === 'seen') {
    mark_alerts_seen($user['id'], (int) text_input(request_data(), 'seen_id'));
    json_response(['unread' => unread_alert_count($user['id'])]);
}

json_error('Unknown request. Use GET, or POST ?action=seen.', 404);
