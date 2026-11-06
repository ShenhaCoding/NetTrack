<?php
// Status history: each status change is saved in status_changes.
// The View popup shows it: time in the current status, 7-day uptime with a timeline,
// and the latest changes.

const UPTIME_DAYS = 7;

// Save $status as the device's newest status, unless it already is.
// So a new device that's online gets one "Online" row, not "Offline" then "Online".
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
    $seconds = time_per_status($periods);
    $uptime = uptime_percent($seconds);

    // Timeline: one colored part per period, grey where there's no history yet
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

// Seconds online, offline and in maintenance in $periods.
function time_per_status(array $periods): array
{
    $seconds = ['online' => 0, 'offline' => 0, 'maintenance' => 0];
    foreach ($periods as $period) {
        $seconds[$period['status']] += $period['to'] - $period['from'];
    }
    return $seconds;
}

// Uptime = online time / (online + offline time); maintenance doesn't count.
// Rounded down, so a short outage shows 99.9%, not 100%. null = nothing to count.
function uptime_percent(array $seconds): ?float
{
    $counted = $seconds['online'] + $seconds['offline'];
    return $counted ? floor($seconds['online'] / $counted * 1000) / 10 : null;
}

// One device's uptime for the last 7 days (the Uptime column on the Devices list).
function device_uptime(int $deviceId): ?float
{
    $now = time();
    return uptime_percent(time_per_status(status_periods($deviceId, $now - UPTIME_DAYS * 86400, $now)));
}

// Devices that went offline in the last $days days, least reliable first (for Reports).
function least_reliable_devices(int $limit = 5, int $days = UPTIME_DAYS): array
{
    $now = time();
    $start = $now - $days * 86400;

    // A change to offline counts as an outage, except a device's very first status
    $stmt = db()->prepare("SELECT d.id, d.name, d.type, d.status, COUNT(*) AS outages
                           FROM status_changes s
                           JOIN devices d ON d.id = s.device_id
                           WHERE s.status = 'offline' AND s.changed_at >= ?
                             AND EXISTS (SELECT 1 FROM status_changes p
                                         WHERE p.device_id = s.device_id AND p.changed_at < s.changed_at)
                           GROUP BY d.id, d.name, d.type, d.status");
    $stmt->execute([date('Y-m-d H:i:s', $start)]);

    $devices = [];
    foreach ($stmt->fetchAll() as $row) {
        $seconds = time_per_status(status_periods((int) $row['id'], $start, $now));
        $devices[] = [
            'id'       => (int) $row['id'],
            'name'     => $row['name'],
            'type'     => $row['type'],
            'status'   => $row['status'],
            'outages'  => (int) $row['outages'],
            'downtime' => duration_label($seconds['offline']),
            'uptime'   => uptime_percent($seconds),
        ];
    }

    // Lowest uptime first, then the most outages
    usort($devices, fn($a, $b) => [$a['uptime'] ?? 101, -$a['outages']] <=> [$b['uptime'] ?? 101, -$b['outages']]);
    return array_slice($devices, 0, $limit);
}

// The device's statuses between $start and $end: [['status', 'from', 'to'], ...].
function status_periods(int $deviceId, int $start, int $end): array
{
    $from = date('Y-m-d H:i:s', $start);

    // The status at $start, then every change after that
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

// Newest changes first, each with how long it lasted.
function latest_changes(int $deviceId, int $limit, int $now): array
{
    $stmt = db()->prepare('SELECT status, changed_at FROM status_changes WHERE device_id = ?
                           ORDER BY changed_at DESC, id DESC LIMIT ' . (int) $limit);
    $stmt->execute([$deviceId]);

    $changes = [];
    $until = $now; // a status lasts until the next change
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
