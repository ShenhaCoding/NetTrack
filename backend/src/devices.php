<?php
// Everything about devices: counts, search, save and delete.

// The pages do the same checks in frontend/src/validation/device.js.

// Device types are in frontend/src/validation/device-types.json (the pages use it too).
// To add a type, add it there.
function device_types(): array
{
    static $types = null;
    $file = dirname(BACKEND) . '/frontend/src/validation/device-types.json';
    return $types ??= array_column(json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR), 'name');
}

const DEVICE_STATUSES = [
    'online'      => 'Online',
    'offline'     => 'Offline',
    'maintenance' => 'Maintenance',
];

function status_counts(): array
{
    $counts = ['total' => 0, 'online' => 0, 'offline' => 0, 'maintenance' => 0];
    foreach (db()->query('SELECT status, COUNT(*) AS n FROM devices GROUP BY status') as $row) {
        $counts[$row['status']] = (int) $row['n'];
        $counts['total'] += (int) $row['n'];
    }
    return $counts;
}

function counts_by_type(): array
{
    $counts = array_fill_keys(device_types(), 0);
    foreach (db()->query('SELECT type, COUNT(*) AS n FROM devices GROUP BY type') as $row) {
        $counts[$row['type']] = (int) $row['n'];
    }
    return $counts;
}

// The columns the Devices list can be sorted by. Each part is [SQL, follows the direction?]:
// false = always ascending, so empty values stay at the end. Ties are sorted by name.
const DEVICE_SORTS = [
    'name'     => [['name', true]],
    'type'     => [['type', true]],
    'ip'       => [['INET_ATON(ip_address) IS NULL', false], ['INET_ATON(ip_address)', true], ['ip_address', true]], // .2 before .10
    'location' => [['location', true]],
    'status'   => [["FIELD(status, 'online', 'offline', 'maintenance')", true]],
    'checked'  => [['last_checked_at IS NULL', false], ['last_checked_at', true]],
];

// Rows per page the Devices list offers
const PER_PAGE_CHOICES = [10, 25, 50, 100];

// The WHERE part for the search and filters: [$sql, $params]. $filters = q, status, type.
function device_where(array $filters): array
{
    $where = [];
    $params = [];

    if ($filters['q'] !== '') {
        $where[] = '(name LIKE ? OR ip_address LIKE ? OR mac_address LIKE ? OR location LIKE ? OR type LIKE ? OR manufacturer LIKE ?)';
        $params = array_fill(0, 6, '%' . $filters['q'] . '%');
    }
    if (isset(DEVICE_STATUSES[$filters['status']])) {
        $where[] = 'status = ?';
        $params[] = $filters['status'];
    }
    if (in_array($filters['type'], device_types(), true)) {
        $where[] = 'type = ?';
        $params[] = $filters['type'];
    }
    return [$where ? 'WHERE ' . implode(' AND ', $where) : '', $params];
}

// The ORDER BY part for $filters['sort'] and ['dir'].
// Only names from DEVICE_SORTS go into the SQL, never what was typed.
function device_order(array $filters): string
{
    $dir = ($filters['dir'] ?? '') === 'desc' ? 'DESC' : 'ASC';
    $order = array_map(fn($part) => $part[0] . ' ' . ($part[1] ? $dir : 'ASC'), DEVICE_SORTS[$filters['sort'] ?? ''] ?? DEVICE_SORTS['name']);
    return implode(', ', [...$order, 'name ASC']);
}

// Search, filter, sort and split into pages. $filters = q, status, type, sort, dir.
function search_devices(array $filters, int $page, int $perPage): array
{
    [$whereSql, $params] = device_where($filters);

    $count = db()->prepare("SELECT COUNT(*) FROM devices $whereSql");
    $count->execute($params);
    $total = (int) $count->fetchColumn();

    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, $page), $pages);
    $offset = ($page - 1) * $perPage;

    $stmt = db()->prepare("SELECT * FROM devices $whereSql ORDER BY " . device_order($filters) . " LIMIT $perPage OFFSET $offset");
    $stmt->execute($params);

    return [
        'rows'  => $stmt->fetchAll(),
        'total' => $total,
        'page'  => $page,
        'pages' => $pages,
        'from'  => $total ? $offset + 1 : 0,
        'to'    => min($offset + $perPage, $total),
    ];
}

// Every device that matches the filters, in the list's order (for Export CSV).
function all_devices(array $filters): array
{
    [$whereSql, $params] = device_where($filters);
    $stmt = db()->prepare("SELECT * FROM devices $whereSql ORDER BY " . device_order($filters));
    $stmt->execute($params);
    return $stmt->fetchAll();
}

function find_device(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM devices WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

// Check the Add/Edit form. Returns [$data, $errors].
function validate_device(array $input, ?array $existing = null): array
{
    $data = [
        'name'         => trim(text_input($input, 'name')),
        'type'         => text_input($input, 'type'),
        'ip_address'   => trim(text_input($input, 'ip_address')),
        'mac_address'  => strtoupper(str_replace('-', ':', trim(text_input($input, 'mac_address')))),
        'location'     => trim(text_input($input, 'location')),
        'manufacturer' => trim(text_input($input, 'manufacturer')),
        'notes'        => trim(text_input($input, 'notes')),
        'mode'         => text_input($input, 'status'),
        'status'       => $existing['status'] ?? 'offline',
        'auto_check'   => 0,
    ];
    $errors = [];

    if ($data['name'] === '') {
        $errors['name'] = 'Enter a device name.';
    } elseif (strlen($data['name']) > 100) {
        $errors['name'] = 'Keep the name under 100 characters.';
    }

    if (!in_array($data['type'], device_types(), true)) {
        $errors['type'] = 'Choose a device type.';
    }

    if ($data['ip_address'] === '') {
        $errors['ip_address'] = 'Enter an IP address.';
    } elseif (!filter_var($data['ip_address'], FILTER_VALIDATE_IP)) {
        $errors['ip_address'] = 'Enter a valid IP address, like 192.168.1.10.';
    } elseif (ip_taken($data['ip_address'], $existing['id'] ?? 0)) {
        $errors['ip_address'] = 'Another device already uses this IP address.';
    }

    if ($data['mac_address'] !== '' && !filter_var($data['mac_address'], FILTER_VALIDATE_MAC)) {
        $errors['mac_address'] = 'Enter a valid MAC address, like 00:1A:2B:3C:4D:5E.';
    }

    if ($data['location'] === '') {
        $errors['location'] = 'Enter where the device is.';
    } elseif (strlen($data['location']) > 100) {
        $errors['location'] = 'Keep the location under 100 characters.';
    }

    if (strlen($data['manufacturer']) > 80) {
        $errors['manufacturer'] = 'Keep the manufacturer under 80 characters.';
    }
    if (strlen($data['notes']) > 1000) {
        $errors['notes'] = 'Keep notes under 1000 characters.';
    }

    if ($data['mode'] === 'auto') {
        // The ping right after saving sets Online or Offline.
        $data['auto_check'] = 1;
        if ($data['status'] === 'maintenance') {
            $data['status'] = 'offline';
        }
    } elseif (isset(DEVICE_STATUSES[$data['mode']])) {
        $data['status'] = $data['mode'];
    } else {
        $errors['status'] = 'Choose a status.';
    }

    return [$data, $errors];
}

function ip_taken(string $ip, int $exceptId): bool
{
    $stmt = db()->prepare('SELECT 1 FROM devices WHERE ip_address = ? AND id <> ?');
    $stmt->execute([$ip, $exceptId]);
    return (bool) $stmt->fetchColumn();
}

// Add a device (no $id) or update one. Returns its id.
// Add a device ($id = null) or update it. An update with $version only saves if nobody saved the
// device since that version was read; otherwise it returns 0 (someone else changed it meanwhile).
function save_device(array $data, ?int $id = null, ?int $version = null): int
{
    $fields = ['name', 'type', 'ip_address', 'mac_address', 'location', 'manufacturer', 'notes', 'status', 'auto_check'];
    $values = array_map(fn($field) => $data[$field] === '' ? null : $data[$field], $fields);

    if ($id) {
        $set = implode(', ', array_map(fn($field) => "$field = ?", $fields));
        $sql = "UPDATE devices SET $set, edit_version = edit_version + 1 WHERE id = ?";
        $params = [...$values, $id];
        if ($version !== null) {
            $sql .= ' AND edit_version = ?';
            $params[] = $version;
        }
        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        return $version === null || $stmt->rowCount() ? $id : 0;
    }

    $columns = implode(', ', $fields);
    $marks = implode(', ', array_fill(0, count($fields), '?'));
    db()->prepare("INSERT INTO devices ($columns) VALUES ($marks)")->execute($values);
    return (int) db()->lastInsertId();
}

function delete_device(int $id): void
{
    db()->prepare('DELETE FROM devices WHERE id = ?')->execute([$id]);
}

// ---- What the pages get ----

function status_mode(array $device): string
{
    return $device['auto_check'] ? 'auto' : $device['status'];
}

function last_checked_label(array $device): string
{
    return $device['auto_check'] ? time_ago($device['last_checked_at']) : 'Manual';
}

// How fast it answered the last ping: "12 ms", "3.4 ms" or "<1 ms".
// Empty for manual devices and when it didn't answer.
function response_label(array $device): string
{
    $ms = $device['response_ms'] ?? null;
    if (!$device['auto_check'] || $ms === null) {
        return '';
    }
    $ms = (float) $ms;
    return $ms < 1 ? '<1 ms' : ($ms < 10 ? round($ms, 1) : round($ms)) . ' ms';
}

// One device as JSON, used by the table, the popups and the Edit form.
function device_to_array(array $device): array
{
    return [
        'id'           => (int) $device['id'],
        'name'         => $device['name'],
        'type'         => $device['type'],
        'ip_address'   => $device['ip_address'],
        'mac_address'  => $device['mac_address'] ?? '',
        'location'     => $device['location'],
        'manufacturer' => $device['manufacturer'] ?? '',
        'notes'        => $device['notes'] ?? '',
        'status'       => $device['status'],
        'mode'         => status_mode($device),
        'auto_check'   => (bool) $device['auto_check'],
        'monitoring'   => $device['auto_check'] ? 'Automatic (ping every minute)' : 'Manual',
        'last_checked' => last_checked_label($device),
        'response'     => response_label($device),
        'added'        => date('M j, Y', strtotime($device['created_at'])),
        'version'      => (int) ($device['edit_version'] ?? 0), // the Edit form sends it back
    ];
}
