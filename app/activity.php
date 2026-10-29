<?php
// The "Recent Activity" log on the dashboard.
//
// $action is one of: added, updated, deleted, online, offline, maintenance.
// $userId is null when NetTrack did it by itself (automatic status checks).

function log_activity(?int $userId, string $action, string $message, ?int $deviceId = null): void
{
    db()->prepare('INSERT INTO activity_logs (user_id, device_id, action, message) VALUES (?, ?, ?, ?)')
        ->execute([$userId, $deviceId, $action, $message]);
}

function recent_activity(int $limit = 6): array
{
    $rows = db()->query(
        'SELECT a.action, a.message, a.created_at, u.username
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
