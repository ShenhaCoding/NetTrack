<?php
// Everything about devices: counts, search, saving and deleting.

const DEVICE_TYPES = ['Router', 'Switch', 'Access Point', 'Server', 'PC', 'Printer', 'Other'];

const DEVICE_STATUSES = [
    'online'      => 'Online',
    'offline'     => 'Offline',
    'maintenance' => 'Maintenance',
];

// Choices for the Status field on the Add/Edit form.
const STATUS_OPTIONS = [
    'auto'        => 'Automatic (ping)',
    'online'      => 'Online',
    'offline'     => 'Offline',
    'maintenance' => 'Maintenance',
];

// Bar colors on the Reports page.
const TYPE_COLORS = [
    'Router'       => '#2c4a6e',
    'Switch'       => '#98d89a',
    'Access Point' => '#dcd597',
    'Server'       => '#9cc3da',
    'PC'           => '#d99a9a',
    'Printer'      => '#a9c4d3',
    'Other'        => '#c3c8cd',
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
    $counts = array_fill_keys(DEVICE_TYPES, 0);
    foreach (db()->query('SELECT type, COUNT(*) AS n FROM devices GROUP BY type') as $row) {
        $counts[$row['type']] = (int) $row['n'];
    }
    return $counts;
}

// Search, filter and split into pages. $filters has q, status and type.
function search_devices(array $filters, int $page, int $perPage): array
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
    if (in_array($filters['type'], DEVICE_TYPES, true)) {
        $where[] = 'type = ?';
        $params[] = $filters['type'];
    }
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $count = db()->prepare("SELECT COUNT(*) FROM devices $whereSql");
    $count->execute($params);
    $total = (int) $count->fetchColumn();

    $pages = max(1, (int) ceil($total / $perPage));
    $page = min(max(1, $page), $pages);
    $offset = ($page - 1) * $perPage;

    $stmt = db()->prepare("SELECT * FROM devices $whereSql ORDER BY name LIMIT $perPage OFFSET $offset");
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
        'name'         => trim($input['name'] ?? ''),
        'type'         => $input['type'] ?? '',
        'ip_address'   => trim($input['ip_address'] ?? ''),
        'mac_address'  => strtoupper(str_replace('-', ':', trim($input['mac_address'] ?? ''))),
        'location'     => trim($input['location'] ?? ''),
        'manufacturer' => trim($input['manufacturer'] ?? ''),
        'notes'        => trim($input['notes'] ?? ''),
        'mode'         => $input['status'] ?? '',
        'status'       => $existing['status'] ?? 'offline',
        'auto_check'   => 0,
    ];
    $errors = [];

    if ($data['name'] === '') {
        $errors['name'] = 'Enter a device name.';
    } elseif (strlen($data['name']) > 100) {
        $errors['name'] = 'Keep the name under 100 characters.';
    }

    if (!in_array($data['type'], DEVICE_TYPES, true)) {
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
        // The ping right after saving decides Online or Offline.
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

// Insert a new device (no $id) or update an existing one. Returns the device id.
function save_device(array $data, ?int $id = null): int
{
    $fields = ['name', 'type', 'ip_address', 'mac_address', 'location', 'manufacturer', 'notes', 'status', 'auto_check'];
    $values = array_map(fn($field) => $data[$field] === '' ? null : $data[$field], $fields);

    if ($id) {
        $set = implode(', ', array_map(fn($field) => "$field = ?", $fields));
        db()->prepare("UPDATE devices SET $set WHERE id = ?")->execute([...$values, $id]);
        return $id;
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

// ---- Display helpers ----

function status_badge(string $status): string
{
    return '<span class="badge badge-' . e($status) . '" data-status-badge>' . e(DEVICE_STATUSES[$status] ?? $status) . '</span>';
}

// CSS for the dashboard donut chart (same math as updateDonut() in live.js).
function donut_gradient(array $counts): string
{
    if (!$counts['total']) {
        return 'var(--border)';
    }
    $online = $counts['online'] / $counts['total'] * 100;
    $offline = $online + $counts['offline'] / $counts['total'] * 100;
    return sprintf('conic-gradient(var(--online) 0 %.2f%%, var(--offline) 0 %.2f%%, var(--maintenance) 0 100%%)', $online, $offline);
}

function status_mode(array $device): string
{
    return $device['mode'] ?? ($device['auto_check'] ? 'auto' : $device['status']);
}

function last_checked_label(array $device): string
{
    return $device['auto_check'] ? time_ago($device['last_checked_at']) : 'Manual';
}

// The device details the View and Delete popups show.
function device_for_js(array $device): array
{
    return [
        'id'           => (int) $device['id'],
        'name'         => $device['name'],
        'type'         => $device['type'],
        'ip_address'   => $device['ip_address'],
        'mac_address'  => $device['mac_address'] ?? '',
        'location'     => $device['location'],
        'status'       => $device['status'],
        'manufacturer' => $device['manufacturer'] ?? '',
        'notes'        => $device['notes'] ?? '',
        'monitoring'   => $device['auto_check'] ? 'Automatic (ping every minute)' : 'Manual',
        'last_checked' => $device['auto_check'] ? time_ago($device['last_checked_at']) : '',
        'added'        => date('M j, Y', strtotime($device['created_at'])),
        'edit_url'     => 'device-form.php?id=' . $device['id'],
    ];
}
