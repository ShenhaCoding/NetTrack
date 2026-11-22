<?php
// Automatic status checks: ping devices and save Online or Offline.
//
// Only "Automatic (ping)" devices are checked; Maintenance is skipped.
// No answer to ping? The device is still Online if one of its usual ports
// accepts a connection (config 'monitor' => 'ports').

// Ping a device right after it's saved, so its status is correct at once.
// Returns the new status, or null if it isn't automatic or the checks are paused.
function check_device_now(int $id): ?string
{
    if (checks_paused_for_network()) {
        return null; // it would look Offline; the monitor checks it when the network is back
    }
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

// ---- Checks paused ----
// On a server outside your network (DEPLOY.md), NetTrack reaches your devices through a computer
// in your network. When that computer is off, every device would look Offline. So each round first
// tries one address that is always on, usually your router (config 'monitor' => 'network_check').
// No answer = NetTrack can't reach your network: the checks pause and devices keep their status.
// Every page shows a "Checks paused" notice then, and also when the monitor itself stopped.

// One round of the monitor (backend/scripts/check-status.php runs one every minute):
// the network check, then the devices that are due.
// Returns how many devices were checked, or null while the checks are paused.
function run_monitor_round(): ?int
{
    $reachable = network_reachable();
    $wasPaused = checks_paused_for_network();

    if (!$reachable && !$wasPaused) {
        db()->exec('UPDATE monitor_state SET paused_since = NOW() WHERE id = 1');
        $address = config('monitor')['network_check'];
        log_activity(null, 'updated', "Checks paused: NetTrack can't reach your network ($address didn't answer)");
    } elseif ($reachable && $wasPaused) {
        db()->exec('UPDATE monitor_state SET paused_since = NULL WHERE id = 1');
        log_activity(null, 'updated', 'Checks started again: NetTrack can reach your network');
    }
    db()->exec('UPDATE monitor_state SET last_round_at = NOW() WHERE id = 1');

    return $reachable ? run_status_checks() : null;
}

// True when the network check address answers a ping or one of its usual ports (or none is set).
function network_reachable(): bool
{
    $address = (string) config('monitor')['network_check'];
    if ($address === '') {
        return true;
    }
    return ping_many(['check' => $address])['check'] !== null
        || open_port_many(['check' => $address])['check'] !== null;
}

// ['last_round_at' => ..., 'paused_since' => ...]; null = no round yet / not paused.
function monitor_state(): array
{
    return db()->query('SELECT last_round_at, paused_since FROM monitor_state WHERE id = 1')->fetch()
        ?: ['last_round_at' => null, 'paused_since' => null];
}

function checks_paused_for_network(): bool
{
    return monitor_state()['paused_since'] !== null;
}

// For the notice on every page (backend/api/alerts.php):
// ['paused' => false], or ['paused' => true, 'reason' => 'network' or 'stopped', 'since', 'message'].
function checks_status(): array
{
    $state = monitor_state();
    if ($state['paused_since'] !== null) {
        return [
            'paused'  => true,
            'reason'  => 'network',
            'since'   => when_label(strtotime($state['paused_since'])),
            'message' => "NetTrack can't reach your network, so devices keep their last status. "
                . 'The checks start again by themselves when it can.',
        ];
    }
    // The monitor runs a round every minute; none for a few minutes = it stopped
    $late = max(180, 3 * (int) config('monitor')['interval_seconds']);
    if ($state['last_round_at'] !== null && strtotime($state['last_round_at']) < time() - $late) {
        return [
            'paused'  => true,
            'reason'  => 'stopped',
            'since'   => when_label(strtotime($state['last_round_at'])),
            'message' => "The automatic checks aren't running, so device statuses aren't updated. "
                . 'They start again when the monitor runs.',
        ];
    }
    return ['paused' => false];
}

// Ping every automatic device not checked in the last minute.
// Returns how many were checked.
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
    $ms = ping_many($ips); // response time, or null = no answer

    // Windows PCs and many printers block ping:
    // try their usual ports before calling them Offline.
    foreach (open_port_many(array_diff_key($ips, answered($ms))) as $id => $portMs) {
        $ms[$id] = $portMs;
    }

    $update = db()->prepare("UPDATE devices SET status = ?, response_ms = ?, last_checked_at = NOW()
                             WHERE id = ? AND auto_check = 1 AND status <> 'maintenance'");

    foreach ($devices as $device) {
        $status = $ms[$device['id']] !== null ? 'online' : 'offline';
        $update->execute([$status, $ms[$device['id']], $device['id']]);

        if (!$update->rowCount()) {
            continue;
        }
        if ($device['last_checked_at'] === null) {
            // A device's first check only finds its status (e.g. after an import): no alert
            record_status_change((int) $device['id'], $status);
        } elseif ($status !== $device['status']) {
            // After that, a change is an alert for the bell
            record_status_change((int) $device['id'], $status);
            $message = $device['name'] . ($status === 'online' ? ' is back online' : ' went offline');
            log_activity(null, $status, $message, (int) $device['id']);
        }
    }
}

// Only the ones that answered: [key => ms].
function answered(array $ms): array
{
    return array_filter($ms, fn($time) => $time !== null);
}

// Ping many IP addresses at once. Returns [key => response time in ms, or null = no answer].
// The network scan uses 1 try and bigger batches, to be quick.
function ping_many(array $ips, int $tries = 2, int $batchSize = 32): array
{
    $timeoutMs = (int) config('monitor')['timeout_ms'];
    $nowhere = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $replied = [];

    foreach (array_chunk($ips, $batchSize, true) as $batch) {
        $running = [];
        foreach ($batch as $key => $ip) {
            $replied[$key] = null;
            if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                continue;
            }
            $process = proc_open(ping_command($ip, $timeoutMs, $tries), [1 => ['pipe', 'w'], 2 => ['file', $nowhere, 'w']], $pipes);
            if (is_resource($process)) {
                $running[$key] = [$process, $pipes[1]];
            }
        }

        foreach ($running as $key => [$process, $output]) {
            // Every real reply has "TTL=" and "time=12.3 ms"; "host unreachable" doesn't.
            $text = stream_get_contents($output);
            if (stripos($text, 'ttl=') !== false) {
                preg_match_all('/time[=<]\s*([\d.]+)/i', $text, $times);
                $replied[$key] = $times[1] ? round(array_sum($times[1]) / count($times[1]), 1) : 0.0;
            }
            fclose($output);
            proc_close($process);
        }
    }
    return $replied;
}

// Two tries by default, so one lost packet doesn't mean Offline.
function ping_command(string $ip, int $timeoutMs, int $tries = 2): array
{
    if (PHP_OS_FAMILY === 'Windows') {
        $ping = (getenv('SystemRoot') ?: 'C:\\Windows') . '\\System32\\ping.exe';
        return [$ping, '-n', (string) $tries, '-w', (string) $timeoutMs, $ip];
    }
    return ['ping', '-c', (string) $tries, '-W', (string) max(1, (int) ceil($timeoutMs / 1000)), $ip];
}

// Try the usual ports of many IP addresses at once.
// Returns [key => ms until a port accepted the connection, or null = none did].
function open_port_many(array $ips, int $batchSize = 32): array
{
    $ports = config('monitor')['ports'];
    $timeoutMs = (int) config('monitor')['timeout_ms'];
    $open = array_fill_keys(array_keys($ips), null);

    foreach (array_chunk($ips, $batchSize, true) as $batch) {
        // Start every connection now, then wait for all of them
        $started = microtime(true);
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
            // A socket becomes "writable" when its connection attempt ends;
            // it only worked if a device is on the other end.
            foreach ($connecting as $i => [$key, $socket]) {
                if (in_array($socket, $write, true)) {
                    if (stream_socket_get_name($socket, true) !== false && $open[$key] === null) {
                        $open[$key] = round((microtime(true) - $started) * 1000, 1);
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

// Save today's counts (runs after every change).
function record_snapshot(): void
{
    $c = status_counts();
    $values = [$c['total'], $c['online'], $c['offline'], $c['maintenance']];
    db()->prepare('INSERT INTO status_snapshots (snapshot_date, total, online, offline, maintenance)
                   VALUES (CURDATE(), ?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE total = ?, online = ?, offline = ?, maintenance = ?')
        ->execute([...$values, ...$values]);
}

// The time ranges the Reports page offers, in days
const REPORT_RANGES = [7, 30, 90];

// Device counts for each of the last $days days, oldest first:
// [['date', 'label', 'total', 'online', 'offline', 'maintenance'], ...].
// A day with no saved numbers uses the day before; days before the first saved one are null.
function daily_counts(int $days): array
{
    record_snapshot();
    $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));

    $stmt = db()->prepare('SELECT snapshot_date, total, online, offline, maintenance FROM status_snapshots
                           WHERE snapshot_date >= ?');
    $stmt->execute([$from]);
    $saved = [];
    foreach ($stmt->fetchAll() as $row) {
        $saved[$row['snapshot_date']] = $row;
    }
    $before = db()->prepare('SELECT total, online, offline, maintenance FROM status_snapshots
                             WHERE snapshot_date < ? ORDER BY snapshot_date DESC LIMIT 1');
    $before->execute([$from]);
    $last = $before->fetch() ?: null;

    $result = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $last = $saved[$date] ?? $last;
        $result[] = [
            'date'  => $date,
            'label' => $i === 0 ? 'Today' : date($days <= 7 ? 'D' : 'M j', strtotime($date)), // "Mon" or "Oct 26"
        ] + array_map(fn($count) => $last ? (int) $count : null, [
            'total'       => $last['total'] ?? 0,
            'online'      => $last['online'] ?? 0,
            'offline'     => $last['offline'] ?? 0,
            'maintenance' => $last['maintenance'] ?? 0,
        ]);
    }
    return $result;
}
