<?php
// Automatic status checks: ping devices and save Online or Offline.
//
// Only devices whose Status is "Automatic (ping)" are checked.
// Devices in Maintenance are always skipped.
// A device that doesn't answer ping still counts as Online when one of its usual
// ports accepts a connection (config 'monitor' => 'ports').

// Ping the device that was just saved so its status is right away correct.
// Returns the new status, or null if the device isn't set to automatic.
function check_device_now(int $id): ?string
{
    $stmt = db()->prepare("SELECT id, name, ip_address, status, last_checked_at FROM devices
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
    $devices = db()->query("SELECT id, name, ip_address, status, last_checked_at FROM devices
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
    $ips = array_column($devices, 'ip_address', 'id');
    $replied = ping_many($ips);

    // Windows PCs and many printers block ping. Before calling them Offline,
    // see if one of their usual ports answers.
    foreach (open_port_many(array_diff_key($ips, array_filter($replied))) as $id => $open) {
        $replied[$id] = $open;
    }

    $update = db()->prepare("UPDATE devices SET status = ?, last_checked_at = NOW()
                             WHERE id = ? AND auto_check = 1 AND status <> 'maintenance'");

    foreach ($devices as $device) {
        $status = $replied[$device['id']] ? 'online' : 'offline';
        $update->execute([$status, $device['id']]);

        if ($update->rowCount() && $status !== $device['status']) {
            record_status_change((int) $device['id'], $status);

            // A device's first check only finds out its status (the save message shows it).
            // After that, a change is an alert: the bell in the page header shows it.
            if ($device['last_checked_at'] !== null) {
                $message = $device['name'] . ($status === 'online' ? ' is back online' : ' went offline');
                log_activity(null, $status, $message, (int) $device['id']);
            }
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

// Try the usual ports of many IP addresses at the same time.
// Returns [key => true if any port accepted the connection].
function open_port_many(array $ips): array
{
    $ports = config('monitor')['ports'];
    $timeoutMs = (int) config('monitor')['timeout_ms'];
    $open = array_fill_keys(array_keys($ips), false);

    foreach (array_chunk($ips, 32, true) as $batch) {
        // Start every connection now, then wait for all of them together
        $connecting = [];
        foreach ($batch as $key => $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                continue;
            }
            $host = str_contains($ip, ':') ? "[$ip]" : $ip; // IPv6 needs brackets
            foreach ($ports as $port) {
                $socket = @stream_socket_client("tcp://$host:$port", $errno, $error, 0,
                    STREAM_CLIENT_CONNECT | STREAM_CLIENT_ASYNC_CONNECT);
                if ($socket) {
                    $connecting[] = [$key, $socket];
                }
            }
        }

        $deadline = microtime(true) + $timeoutMs / 1000;
        while ($connecting && ($left = $deadline - microtime(true)) > 0) {
            $read = $except = null;
            $write = array_column($connecting, 1);
            if (!@stream_select($read, $write, $except, 0, (int) ($left * 1_000_000))) {
                break; // time is up
            }
            // A socket turns "writable" when its connection attempt is over.
            // It only worked if there is a device on the other end.
            foreach ($connecting as $i => [$key, $socket]) {
                if (in_array($socket, $write, true)) {
                    if (stream_socket_get_name($socket, true) !== false) {
                        $open[$key] = true;
                    }
                    fclose($socket);
                    unset($connecting[$i]);
                }
            }
        }
        foreach ($connecting as [, $socket]) {
            fclose($socket);
        }
    }
    return $open;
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
