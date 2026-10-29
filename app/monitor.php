<?php
// Automatic status checks: ping devices and save Online or Offline.
//
// Only devices whose Status is "Automatic (ping)" are checked.
// Devices in Maintenance are always skipped.

// Ping the device that was just saved so its status is right away correct.
// Returns the new status, or null if the device isn't set to automatic.
function check_device_now(int $id): ?string
{
    $stmt = db()->prepare("SELECT id, name, ip_address, status FROM devices
                           WHERE id = ? AND auto_check = 1 AND status <> 'maintenance'");
    $stmt->execute([$id]);
    $device = $stmt->fetch();
    if (!$device) {
        return null;
    }
    check_devices([$device]);
    return find_device($id)['status'];
}

// Ping every automatic device that hasn't been checked in the last minute.
// Returns how many devices were checked.
function run_status_checks(): int
{
    $due = max(5, (int) config('monitor')['interval_seconds'] - 5);
    $devices = db()->query("SELECT id, name, ip_address, status FROM devices
                            WHERE auto_check = 1 AND status <> 'maintenance'
                              AND (last_checked_at IS NULL OR last_checked_at <= NOW() - INTERVAL $due SECOND)")
        ->fetchAll();

    if ($devices) {
        check_devices($devices);
        record_snapshot();
    }
    return count($devices);
}

function check_devices(array $devices): void
{
    $replied = ping_many(array_column($devices, 'ip_address', 'id'));

    $update = db()->prepare("UPDATE devices SET status = ?, last_checked_at = NOW()
                             WHERE id = ? AND auto_check = 1 AND status <> 'maintenance'");

    foreach ($devices as $device) {
        $status = $replied[$device['id']] ? 'online' : 'offline';
        $update->execute([$status, $device['id']]);

        if ($update->rowCount() && $status !== $device['status']) {
            $message = $device['name'] . ($status === 'online' ? ' is online' : ' went offline');
            log_activity(null, $status, $message, (int) $device['id']);
        }
    }
}

// Ping many IP addresses at the same time. Returns [key => true if it replied].
function ping_many(array $ips): array
{
    $timeoutMs = (int) config('monitor')['timeout_ms'];
    $nowhere = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $replied = [];

    foreach (array_chunk($ips, 32, true) as $batch) {
        $running = [];
        foreach ($batch as $key => $ip) {
            $replied[$key] = false;
            if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                continue;
            }
            $process = proc_open(ping_command($ip, $timeoutMs), [1 => ['pipe', 'w'], 2 => ['file', $nowhere, 'w']], $pipes);
            if (is_resource($process)) {
                $running[$key] = [$process, $pipes[1]];
            }
        }

        foreach ($running as $key => [$process, $output]) {
            // Every real reply contains "TTL=". "Destination host unreachable" doesn't.
            $replied[$key] = stripos(stream_get_contents($output), 'ttl=') !== false;
            fclose($output);
            proc_close($process);
        }
    }
    return $replied;
}

// Two tries, so one lost packet doesn't mark a device Offline.
function ping_command(string $ip, int $timeoutMs): array
{
    if (PHP_OS_FAMILY === 'Windows') {
        $ping = (getenv('SystemRoot') ?: 'C:\\Windows') . '\\System32\\ping.exe';
        return [$ping, '-n', '2', '-w', (string) $timeoutMs, $ip];
    }
    return ['ping', '-c', '2', '-W', (string) max(1, (int) ceil($timeoutMs / 1000)), $ip];
}

// ---- Status history for the Reports page ----

// Save today's counts. Runs after every change, so each day keeps its latest numbers.
function record_snapshot(): void
{
    $c = status_counts();
    $values = [$c['total'], $c['online'], $c['offline'], $c['maintenance']];
    db()->prepare('INSERT INTO status_snapshots (snapshot_date, total, online, offline, maintenance)
                   VALUES (CURDATE(), ?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE total = ?, online = ?, offline = ?, maintenance = ?')
        ->execute([...$values, ...$values]);
}

// Online devices for each of the last 7 days, oldest first.
// Days with no saved numbers reuse the day before.
function weekly_online(): array
{
    record_snapshot();

    $saved = db()->query('SELECT snapshot_date, online FROM status_snapshots
                          WHERE snapshot_date > CURDATE() - INTERVAL 7 DAY')
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    $before = db()->query('SELECT online FROM status_snapshots
                           WHERE snapshot_date <= CURDATE() - INTERVAL 7 DAY
                           ORDER BY snapshot_date DESC LIMIT 1')
        ->fetchColumn();

    $last = $before === false ? null : (int) $before;
    $days = [];
    for ($i = 6; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        if (isset($saved[$date])) {
            $last = (int) $saved[$date];
        }
        $days[] = ['date' => $date, 'label' => $i === 0 ? 'Today' : date('D', strtotime($date)), 'online' => $last];
    }
    return $days;
}
