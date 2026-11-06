<?php
// Devices: list, view, add, edit and delete.
//
//   GET    devices.php?q=&status=&type=&page=  -> {devices (with uptime), total, page, pages, from, to, counts}
//   GET    devices.php?id=5                    -> {device, history}
//   POST   devices.php            {name, ...}  -> {device, pinged, message}   (adds a device)
//   PUT    devices.php?id=5       {name, ...}  -> {device, pinged, message}   (updates it)
//   DELETE devices.php?id=5                    -> {message}
//
// Form mistakes return 422 with a message per field.

require __DIR__ . '/../src/bootstrap.php';
// Anyone signed in can look; only Administrators can make changes (Viewers get 403)
$user = in_array(request_method(), ['POST', 'PUT', 'DELETE'], true) ? require_admin() : require_user();

$id = isset($_GET['id']) ? (int) $_GET['id'] : null;

// Get the device from ?id=, or answer 404 if it's gone.
function device_from_query(?int $id): array
{
    $device = $id ? find_device($id) : null;
    if (!$device) {
        json_error('That device no longer exists.', 404);
    }
    return $device;
}

// Add a device ($device = null) or update it with the sent JSON.
function save_from_request(array $user, ?array $device): never
{
    [$values, $errors] = validate_device(request_data(), $device);
    if ($errors) {
        json_error('Please fix the highlighted fields.', 422, $errors);
    }

    // All or nothing: if any step fails, nothing is saved (no half-saved device)
    db()->beginTransaction();
    try {
        $savedId = save_device($values, $device['id'] ?? null);

        if (!$device) {
            log_activity($user['id'], 'added', "{$values['name']} added", $savedId);
        } elseif ($values['status'] !== $device['status']) {
            $label = strtolower(DEVICE_STATUSES[$values['status']]);
            log_activity($user['id'], $values['status'], "{$values['name']} marked $label", $savedId);
        } else {
            log_activity($user['id'], 'updated', "{$values['name']} updated", $savedId);
        }

        // Ping automatic devices right away so the list shows the real status.
        $message = "{$values['name']} saved.";
        $pinged = check_device_now($savedId);
        $saved = find_device($savedId);
        if ($pinged) {
            $response = response_label($saved); // e.g. "Ping check: Online (12 ms)."
            $message .= ' Ping check: ' . DEVICE_STATUSES[$pinged] . ($response ? " ($response)" : '') . '.';
        }
        record_status_change($savedId, $saved['status']);
        record_snapshot();
        db()->commit();
    } catch (Throwable $ex) {
        db()->rollBack();
        throw $ex;
    }

    json_response([
        'device'  => device_to_array($saved),
        'pinged'  => $pinged,
        'message' => $message,
    ], $device ? 200 : 201);
}

switch (request_method()) {
    case 'GET':
        if ($id !== null) {
            $device = device_from_query($id);
            json_response(['device' => device_to_array($device), 'history' => device_history($device['id'])]);
        }

        $filters = [
            'q'      => trim($_GET['q'] ?? ''),
            'status' => $_GET['status'] ?? '',
            'type'   => $_GET['type'] ?? '',
        ];
        $result = search_devices($filters, (int) ($_GET['page'] ?? 1), (int) config('devices_per_page'));
        json_response([
            // + the 7-day uptime for the Uptime column
            'devices' => array_map(fn($row) => device_to_array($row) + ['uptime' => device_uptime((int) $row['id'])], $result['rows']),
            'total'   => $result['total'],
            'page'    => $result['page'],
            'pages'   => $result['pages'],
            'from'    => $result['from'],
            'to'      => $result['to'],
            'counts'  => status_counts(),
        ]);

    case 'POST':
        save_from_request($user, null);

    case 'PUT':
        save_from_request($user, device_from_query($id));

    case 'DELETE':
        $device = device_from_query($id);
        delete_device($device['id']);
        log_activity($user['id'], 'deleted', "{$device['name']} deleted");
        record_snapshot();
        json_response(['message' => "{$device['name']} was deleted."]);
}

json_error('Use GET, POST, PUT or DELETE.', 405);
