<?php
// Status history: every time a device's status changes, a row is saved in status_changes.
// The View popup on the Devices page shows it: "Online for 3 hrs", the uptime % of the
// last 7 days with a timeline, and the latest changes.

const UPTIME_DAYS = 7;

// Save $status as the device's newest status, unless it already is.
// Called after every save and every ping check, so a new automatic device that turns out
// to be online gets one "Online" row, not "Offline" followed by "Online" a second later.
function record_status_change(int $deviceId, string $status): void
{
    $stmt = db()->prepare('SELECT status FROM status_changes WHERE device_id = ?
                           ORDER BY changed_at DESC, id DESC LIMIT 1');
    $stmt->execute([$deviceId]);
    if ($stmt->fetchColumn() !== $status) {
        db()->prepare('INSERT INTO status_changes (device_id, status) VALUES (?, ?)')
            ->execute([$deviceId, $status]);
    }
}

// Everything the View popup shows about one device's history.
function device_history(int $deviceId): array
{
    $now = time();
    $start = $now - UPTIME_DAYS * 86400;
    $periods = status_periods($deviceId, $start, $now);

    // Uptime = time online / (time online + time offline). Maintenance is planned, so it doesn't count.
    $seconds = ['online' => 0, 'offline' => 0, 'maintenance' => 0];
    foreach ($periods as $period) {
        $seconds[$period['status']] += $period['to'] - $period['from'];
    }
    $counted = $seconds['online'] + $seconds['offline'];
    // Rounded down, so a short outage shows as 99.9%, never as 100%
    $uptime = $counted ? floor($seconds['online'] / $counted * 1000) / 10 : null;

    // The timeline: one colored part per period, grey where there's no history yet
    $tracked = $periods ? $periods[0]['from'] : $now;
    $timeline = [];
    if ($tracked > $start) {
        $timeline[] = timeline_part('none', $start, $tracked, $now - $start);
    }
    foreach ($periods as $period) {
        $timeline[] = timeline_part($period['status'], $period['from'], $period['to'], $now - $start);
    }

    $changes = latest_changes($deviceId, 6, $now);

    return [
        'since'       => $changes ? $changes[0]['when'] : null,
        'for'         => $changes ? $changes[0]['lasted'] : null,
        'uptime'      => $uptime,
        'days'        => UPTIME_DAYS,
        'uptime_from' => $periods && $tracked > $start ? when_label($tracked) : null,
        'maintenance' => $seconds['maintenance'] > 0,
        'timeline'    => $timeline,
        'changes'     => $changes,
    ];
}

// The device's statuses between $start and $end: [['status', 'from', 'to'], ...] (timestamps).
function status_periods(int $deviceId, int $start, int $end): array
{
    $from = date('Y-m-d H:i:s', $start);

    // The status it had when $start came, then every change after that
    $before = db()->prepare('SELECT status, changed_at FROM status_changes
                             WHERE device_id = ? AND changed_at < ?
                             ORDER BY changed_at DESC, id DESC LIMIT 1');
    $before->execute([$deviceId, $from]);
    $after = db()->prepare('SELECT status, changed_at FROM status_changes
                            WHERE device_id = ? AND changed_at >= ?
                            ORDER BY changed_at, id');
    $after->execute([$deviceId, $from]);
    $changes = [...$before->fetchAll(), ...$after->fetchAll()];

    $periods = [];
    foreach ($changes as $i => $change) {
        $periodStart = max($start, strtotime($change['changed_at']));
        $periodEnd = isset($changes[$i + 1]) ? strtotime($changes[$i + 1]['changed_at']) : $end;
        if ($periodEnd > $periodStart) {
            $periods[] = ['status' => $change['status'], 'from' => $periodStart, 'to' => $periodEnd];
        }
    }
    return $periods;
}

function timeline_part(string $status, int $from, int $to, int $total): array
{
    $label = $status === 'none'
        ? 'No history yet'
        : DEVICE_STATUSES[$status] . ': ' . when_label($from) . ' – ' . when_label($to) . ' (' . duration_label($to - $from) . ')';
    return [
        'status'  => $status,
        'percent' => round(($to - $from) / $total * 100, 2),
        'label'   => $label,
    ];
}

// The newest changes first, each with how long that status lasted.
function latest_changes(int $deviceId, int $limit, int $now): array
{
    $stmt = db()->prepare('SELECT status, changed_at FROM status_changes WHERE device_id = ?
                           ORDER BY changed_at DESC, id DESC LIMIT ' . (int) $limit);
    $stmt->execute([$deviceId]);

    $changes = [];
    $until = $now; // a status lasts until the next (newer) change
    foreach ($stmt->fetchAll() as $row) {
        $at = strtotime($row['changed_at']);
        $changes[] = [
            'status'  => $row['status'],
            'when'    => when_label($at),
            'lasted'  => duration_label($until - $at),
            'current' => !$changes, // the newest one is still going on
        ];
        $until = $at;
    }
    return $changes;
}
