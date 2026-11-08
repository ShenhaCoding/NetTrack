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

const ACTIVITY_ACTIONS = ['added', 'updated', 'deleted', 'online', 'offline', 'maintenance'];

// Current account name, or the saved one if the account is gone
const ACTIVITY_SELECT = 'SELECT a.id, a.action, a.message, a.created_at, COALESCE(u.username, a.user_name) AS username
                         FROM activity_logs a
                         LEFT JOIN users u ON u.id = a.user_id';

function recent_activity(int $limit = 6): array
{
    $rows = db()->query(ACTIVITY_SELECT . ' ORDER BY a.created_at DESC, a.id DESC LIMIT ' . (int) $limit)->fetchAll();
    return array_map('activity_to_array', $rows);
}

// The Activity page's "When" choices, in days. Without a choice it shows the last 24 hours,
// so the page isn't one long list; "All time" (0) shows everything.
const ACTIVITY_RANGES = [1, 3, 7, 30];
const ACTIVITY_DEFAULT_DAYS = 1; // same as DEFAULT_DAYS in frontend/src/pages/activity.js

// ?days= as a number of days: 1, 3, 7 or 30, 0 for "all", and 1 for anything else.
function activity_days(string $days): int
{
    if ($days === 'all') {
        return 0;
    }
    return in_array((int) $days, ACTIVITY_RANGES, true) ? (int) $days : ACTIVITY_DEFAULT_DAYS;
}

// The Activity page: search, filter and split into pages.
// $filters = q (text in the message), action, by ('people' or 'system'), days (0 = all time).
function search_activity(array $filters, int $page, int $perPage): array
{
    $where = [];
    $params = [];

    if ($filters['days'] > 0) {
        $where[] = 'a.created_at >= ?';
        $params[] = date('Y-m-d H:i:s', time() - $filters['days'] * 86400); // "1 day" = the last 24 hours
    }

    if ($filters['q'] !== '') {
        $where[] = 'a.message LIKE ?';
        $params[] = '%' . $filters['q'] . '%';
    }
    if (in_array($filters['action'], ACTIVITY_ACTIONS, true)) {
        $where[] = 'a.action = ?';
        $params[] = $filters['action'];
    }
    if ($filters['by'] === 'system') {
        $where[] = 'a.user_id IS NULL AND a.user_name IS NULL';
    } elseif ($filters['by'] === 'people') {
        $where[] = '(a.user_id IS NOT NULL OR a.user_name IS NOT NULL)';
    }
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $count = db()->prepare("SELECT COUNT(*) FROM activity_logs a $whereSql");
    $count->execute($params);
    $total = (int) $count->fetchColumn();

    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, $page), $pages);
    $offset = ($page - 1) * $perPage;

    $stmt = db()->prepare(ACTIVITY_SELECT . " $whereSql ORDER BY a.created_at DESC, a.id DESC LIMIT $perPage OFFSET $offset");
    $stmt->execute($params);

    return [
        'items' => array_map('activity_to_array', $stmt->fetchAll()),
        'days'  => $filters['days'],
        'total' => $total,
        'page'  => $page,
        'pages' => $pages,
        'from'  => $total ? $offset + 1 : 0,
        'to'    => min($offset + $perPage, $total),
    ];
}

// One activity entry for the pages.
function activity_to_array(array $row): array
{
    return [
        'id'      => (int) $row['id'],
        'action'  => $row['action'],
        'message' => $row['message'],
        'time'    => time_ago($row['created_at']),
        'when'    => when_label(strtotime($row['created_at'])),
        'by'      => $row['username'] ? ucfirst($row['username']) : 'System',
    ];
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
