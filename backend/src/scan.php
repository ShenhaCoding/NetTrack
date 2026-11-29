<?php
// Scan network (Devices page): find the devices on a network that answer ping or a usual port.
// Only private networks (like 192.168.1.0/24) can be scanned, from /24 (254 addresses) to /30.

// The addresses to check in a network like "192.168.1.0/24", without the network and
// broadcast addresses. null = not a private network from /24 to /30.
function network_hosts(string $network): ?array
{
    if (!preg_match('~^(\d{1,3}(?:\.\d{1,3}){3})/(\d{1,2})$~', trim($network), $m)) {
        return null;
    }
    $bits = (int) $m[2];
    $start = ip2long($m[1]);
    $private = filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
        && !filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE);
    if ($start === false || $bits < 24 || $bits > 30 || !$private) {
        return null;
    }

    $size = 1 << (32 - $bits);
    $first = $start & ~($size - 1); // the network address
    $hosts = [];
    for ($i = 1; $i < $size - 1; $i++) {
        $hosts[] = long2ip($first + $i);
    }
    return $hosts;
}

// A good network to suggest: the /24 most of your automatic devices are in (they're the real
// ones you ping), or most of all devices if none are automatic.
function suggested_network(): string
{
    foreach (['WHERE auto_check = 1', ''] as $where) {
        $counts = [];
        foreach (db()->query("SELECT ip_address FROM devices $where")->fetchAll(PDO::FETCH_COLUMN) as $ip) {
            if (network_hosts("$ip/24") !== null) {
                $prefix = implode('.', array_slice(explode('.', $ip), 0, 3));
                $counts[$prefix] = ($counts[$prefix] ?? 0) + 1;
            }
        }
        if ($counts) {
            arsort($counts);
            return array_key_first($counts) . '.0/24';
        }
    }
    return '192.168.1.0/24';
}

// How patient the scan is. Phones on Wi-Fi often sleep and miss the first ping, and a network
// shared through Tailscale answers slower than your own Wi-Fi. So each address gets 4 pings
// (one a second) and 2 seconds to answer, and the usual ports 2 seconds too, 64 addresses at a
// time. A /24 (254 addresses) takes about 30 seconds: about 20 for ping, then 8 for the ports.
const SCAN_PINGS = 4;
const SCAN_WAIT_MS = 2000;
const SCAN_BATCH = 64;

// Check every address: ping first, then the usual ports for the ones that stay quiet.
// Returns [['ip', 'by' => 'ping' or 'port', 'ms', 'device' => ['id', 'name'] or null], ...].
function scan_network(array $hosts): array
{
    $replied = answered(ping_many($hosts, SCAN_PINGS, SCAN_BATCH, SCAN_WAIT_MS));
    $open = answered(open_port_many(array_diff_key($hosts, $replied), SCAN_BATCH, SCAN_WAIT_MS));

    $found = [];
    foreach ($hosts as $key => $ip) {
        if (isset($replied[$key]) || isset($open[$key])) {
            $found[$ip] = [
                'ip'     => $ip,
                'by'     => isset($replied[$key]) ? 'ping' : 'port',
                'ms'     => $replied[$key] ?? $open[$key],
                'device' => null,
            ];
        }
    }

    // Which of them are in NetTrack already
    if ($found) {
        $marks = implode(',', array_fill(0, count($found), '?'));
        $stmt = db()->prepare("SELECT id, name, ip_address FROM devices WHERE ip_address IN ($marks)");
        $stmt->execute(array_keys($found));
        foreach ($stmt->fetchAll() as $device) {
            $found[$device['ip_address']]['device'] = ['id' => (int) $device['id'], 'name' => $device['name']];
        }
    }
    return array_values($found); // already in address order
}
