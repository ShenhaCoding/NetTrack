<?php
// Recent Activity on the dashboard, and the alerts made from it.
//
// $action: added, updated, deleted, online, offline or maintenance.
// $userId = null when NetTrack did it by itself (ping checks).
// The username is saved too, so it stays after the account is deleted.

function log_activity(?int $userId, string $action, string $message, ?int $deviceId = null): void
{
    db()->prepare('INSERT INTO activity_logs (user_id, user_name, device_id, action, message)
                   VALUES (?, (SELECT username FROM users WHERE id = ?), ?, ?, ?)')
        ->execute([$userId, $userId, $deviceId, $action, $message]);
}

function recent_activity(int $limit = 6): array
{
    // Current account name, or the saved one if the account is gone
    $rows = db()->query(
        'SELECT a.action, a.message, a.created_at, COALESCE(u.username, a.user_name) AS username
         FROM activity_logs a
         LEFT JOIN users u ON u.id = a.user_id
         ORDER BY a.created_at DESC, a.id DESC
         LIMIT ' . (int) $limit
    )->fetchAll();

    return array_map(fn($row) => [
        'action'  => $row['action'],
        'message' => $row['message'],
        'time'    => time_ago($row['created_at']),
        'by'      => $row['username'] ? ucfirst($row['username']) : 'System',
    ], $rows);
}

// ---- Alerts: the bell in the page header ----
// An alert = a status change found by a ping check ("went offline" / "is back online").
// Changes made by hand aren't alerts; that person already knows.
// (user_name is checked too, because deleted accounts have no user_id.)

const ALERTS_WHERE = "a.user_id IS NULL AND a.user_name IS NULL AND a.action IN ('offline', 'online')";

function latest_alerts(int $limit = 10): array
{
    $rows = db()->query(
        'SELECT a.id, a.action, a.message, a.created_at, d.name AS device
         FROM activity_logs a
         LEFT JOIN devices d ON d.id = a.device_id
         WHERE ' . ALERTS_WHERE . '
         ORDER BY a.id DESC
         LIMIT ' . (int) $limit
    )->fetchAll();

    return array_map(fn($row) => [
        'id'      => (int) $row['id'],
        'status'  => $row['action'],
        'message' => $row['message'],
        'time'    => time_ago($row['created_at']),
        'device'  => $row['device'], // null if the device was deleted
    ], $rows);
}

// How many alerts this user hasn't seen yet.
function unread_alert_count(int $userId): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM activity_logs a
                           WHERE ' . ALERTS_WHERE . '
                             AND a.id > (SELECT alerts_seen_id FROM users WHERE id = ?)');
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

// Mark alerts up to $alertId as seen. Never goes back (GREATEST),
// and never past the newest activity (LEAST).
function mark_alerts_seen(int $userId, int $alertId): void
{
    db()->prepare('UPDATE users
                   SET alerts_seen_id = GREATEST(alerts_seen_id, LEAST(?, (SELECT COALESCE(MAX(id), 0) FROM activity_logs)))
                   WHERE id = ?')
        ->execute([$alertId, $userId]);
}
