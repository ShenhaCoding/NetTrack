<?php
// Automatic status checks: ping devices and save Online or Offline.
//
// Only "Automatic (ping)" devices are checked; Maintenance is skipped.
// No answer to ping? The device is still Online if one of its usual ports
// accepts a connection (config 'monitor' => 'ports').

// Ping a device right after it's saved, so its status is correct at once.
// Returns the new status, or null if it isn't automatic or its network's checks are paused.
function check_device_now(int $id): ?string
{
    $stmt = db()->prepare("SELECT id, name, ip_address, status, last_checked_at FROM devices
                           WHERE id = ? AND auto_check = 1 AND status <> 'maintenance'");
    $stmt->execute([$id]);
    $device = $stmt->fetch();
    if (!$device || network_paused($device['ip_address'])) {
        return null; // paused: it would look Offline; the monitor checks it when its network is back
    }
    check_devices([$device]);
    return find_device($id)['status'];
}

// ---- Checks paused ----
// On a server outside your networks (DEPLOY.md), NetTrack reaches each network through a computer
// in it (Tailscale). When that computer is off, every device there would look Offline. So each round
// first tries the router of each network (config 'monitor' => 'network_check', for example
// "192.168.100.1, 192.168.1.1"). A router that doesn't answer pauses only its own network: the
// addresses with the same first three numbers (192.168.1.x). Those devices keep their status; all
// others are checked as usual. Every page shows a "Checks paused for 192.168.1.x" notice then,
// and a "Checks paused" notice when the monitor itself stopped.

// The routers are asked more patiently than the devices: through Tailscale a teammate's network can
// lose a third of the pings and answer after more than a second, and a few lost pings mustn't pause
// a whole network. One answer out of 4 pings (2 seconds each) is enough. A computer that's really
// off still pauses its network in the same round.
const ROUTER_PINGS = 4;
const ROUTER_WAIT_MS = 2000;

// One round of the monitor (backend/scripts/check-status.php runs one every minute):
// the routers first, then the devices that are due.
// Returns ['checked' => how many devices, 'paused' => ['192.168.1.x' => '192.168.1.1', ...]].
function run_monitor_round(): array
{
    $paused = update_paused_networks();
    db()->exec('UPDATE monitor_state SET last_round_at = NOW() WHERE id = 1');
    return ['checked' => run_status_checks(), 'paused' => $paused];
}

// Try each network's router and save which networks are paused (table paused_networks).
// Activity says when a network's checks pause and when they start again.
// Returns the paused networks: ['192.168.1.x' => the router that didn't answer, ...].
function update_paused_networks(): array
{
    $routers = network_check_routers();
    $before = paused_networks();

    // A network taken out of the settings isn't paused any more
    foreach (array_diff_key($before, $routers) as $network => $pause) {
        db()->prepare('DELETE FROM paused_networks WHERE network = ?')->execute([$network]);
    }

    // No answer to ping? A usual port is enough (some routers block ping)
    $quiet = array_diff_key($routers, answered(ping_many($routers, ROUTER_PINGS, timeoutMs: ROUTER_WAIT_MS)));
    $quiet = array_diff_key($quiet, answered(open_port_many($quiet, timeoutMs: ROUTER_WAIT_MS)));

    $paused = [];
    foreach ($routers as $network => $address) {
        $label = network_label($network);
        if (isset($quiet[$network])) {
            $paused[$label] = $address;
            if (!isset($before[$network])) {
                db()->prepare('INSERT INTO paused_networks (network, address, paused_since) VALUES (?, ?, NOW())')
                    ->execute([$network, $address]);
                log_activity(null, 'updated', "Checks paused for $label: NetTrack can't reach it ($address didn't answer)");
            }
        } elseif (isset($before[$network])) {
            db()->prepare('DELETE FROM paused_networks WHERE network = ?')->execute([$network]);
            log_activity(null, 'updated', "Checks started again for $label: NetTrack can reach it");
        }
    }
    return $paused;
}

// The routers to try, one per network: ['192.168.100' => '192.168.100.1', ...].
// config 'network_check' lists them separated by commas or spaces; what isn't an IPv4 address is skipped.
function network_check_routers(): array
{
    $routers = [];
    foreach (preg_split('/[\s,;]+/', (string) config('monitor')['network_check'], -1, PREG_SPLIT_NO_EMPTY) as $address) {
        $network = network_of($address);
        if ($network !== null && !isset($routers[$network])) {
            $routers[$network] = $address;
        }
    }
    return $routers;
}

// The network of an IPv4 address, its first three numbers ('192.168.1.90' -> '192.168.1'), or null.
function network_of(string $ip): ?string
{
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return null;
    }
    return substr($ip, 0, strrpos($ip, '.'));
}

// How the pages and Activity write a network: '192.168.1' -> '192.168.1.x'
function network_label(string $network): string
{
    return $network . '.x';
}

// The paused networks, oldest pause first: ['192.168.1' => ['address' => '192.168.1.1', 'since' => ...], ...]
function paused_networks(): array
{
    $paused = [];
    foreach (db()->query('SELECT network, address, paused_since FROM paused_networks ORDER BY paused_since, network') as $row) {
        $paused[$row['network']] = ['address' => $row['address'], 'since' => $row['paused_since']];
    }
    return $paused;
}

// True when the checks of $ip's network are paused (its router doesn't answer).
function network_paused(string $ip): bool
{
    $network = network_of($ip);
    return $network !== null && isset(paused_networks()[$network]);
}

// ['last_round_at' => when the monitor last ran, or null before its first round]
function monitor_state(): array
{
    return db()->query('SELECT last_round_at FROM monitor_state WHERE id = 1')->fetch() ?: ['last_round_at' => null];
}

// For the notice on every page (backend/api/alerts.php): ['paused' => false], or
// ['paused' => true, 'reason' => 'stopped' or 'network', 'networks' => ['192.168.1.x', ...], 'title', 'since', 'message'].
function checks_status(): array
{
    // The monitor runs a round every minute; none for a few minutes = it stopped, and nothing is checked
    $late = max(180, 3 * (int) config('monitor')['interval_seconds']);
    $lastRound = monitor_state()['last_round_at'];
    if ($lastRound !== null && strtotime($lastRound) < time() - $late) {
        return [
            'paused'   => true,
            'reason'   => 'stopped',
            'networks' => [],
            'title'    => 'Checks paused',
            'since'    => when_label(strtotime($lastRound)),
            'message'  => "The automatic checks aren't running, so device statuses aren't updated. "
                . 'They start again when the monitor runs.',
        ];
    }

    $paused = paused_networks();
    if (!$paused) {
        return ['paused' => false];
    }
    $labels = array_map('network_label', array_keys($paused));
    $one = count($labels) === 1;
    return [
        'paused'   => true,
        'reason'   => 'network',
        'networks' => $labels,
        'title'    => 'Checks paused for ' . ($one ? $labels[0] : implode(', ', array_slice($labels, 0, -1)) . ' and ' . end($labels)),
        'since'    => when_label(strtotime(reset($paused)['since'])), // the oldest pause
        'message'  => $one
            ? "NetTrack can't reach this network, so its devices keep their last status until it can. All other devices are checked as usual."
            : "NetTrack can't reach these networks, so their devices keep their last status until it can. All other devices are checked as usual.",
    ];
}

// Ping every automatic device not checked in the last minute, except in paused networks.
// Returns how many were checked.
function run_status_checks(): int
{
    $due = max(5, (int) config('monitor')['interval_seconds'] - 5);
    $devices = db()->query("SELECT id, name, ip_address, status, last_checked_at FROM devices
                            WHERE auto_check = 1 AND status <> 'maintenance'
                              AND (last_checked_at IS NULL OR last_checked_at <= NOW() - INTERVAL $due SECOND)")
        ->fetchAll();

    // Devices in a paused network keep their status
    $paused = paused_networks();
    if ($paused) {
        $devices = array_values(array_filter($devices, fn($device) => !isset($paused[network_of($device['ip_address']) ?? ''])));
    }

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
// The network scan asks more patiently: more tries and a longer wait (SCAN_* in scan.php).
function ping_many(array $ips, int $tries = 2, int $batchSize = 32, ?int $timeoutMs = null): array
{
    $timeoutMs ??= (int) config('monitor')['timeout_ms'];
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
function open_port_many(array $ips, int $batchSize = 32, ?int $timeoutMs = null): array
{
    $ports = config('monitor')['ports'];
    $timeoutMs ??= (int) config('monitor')['timeout_ms'];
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
