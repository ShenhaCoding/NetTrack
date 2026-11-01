<?php
// Alerts for the bell in the page header: devices NetTrack found offline or back online.
//
//   GET  alerts.php                          -> {alerts, unread}
//   POST alerts.php?action=seen  {seen_id}   -> {unread}   (the alerts popup was opened)
//
// Every page asks for these every 30 seconds (frontend/src/hooks/alerts.js).

require __DIR__ . '/../src/bootstrap.php';
$user = require_user();
session_write_close(); // nothing here changes the session, so other requests don't have to wait

$action = $_GET['action'] ?? '';

if (request_method() === 'GET') {
    json_response(['alerts' => latest_alerts(), 'unread' => unread_alert_count($user['id'])]);
}

if (request_method() === 'POST' && $action === 'seen') {
    mark_alerts_seen($user['id'], (int) text_input(request_data(), 'seen_id'));
    json_response(['unread' => unread_alert_count($user['id'])]);
}

json_error('Unknown request. Use GET, or POST ?action=seen.', 404);
