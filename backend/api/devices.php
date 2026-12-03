<?php
// Devices: list, view, add, edit and delete.
//
//   GET    devices.php?q=&status=&type=&page=&sort=&dir=&per_page=
//                                              -> {devices (with uptime), total, page, pages, from, to, counts}
//   GET    devices.php?export=xlsx&q=&status=&type=&sort=&dir= -> an Excel file of all matching devices
//   GET    devices.php?export=csv&q=&status=&type=&sort=&dir=  -> the same as a CSV file (for Import CSV)
//   GET    devices.php?id=5                    -> {device, history}
//   POST   devices.php            {name, ...}  -> {device, pinged, message}   (adds a device)
//   PUT    devices.php?id=5       {name, ..., version} -> {device, pinged, message}   (updates it)
//                                              409 {error, device}: saved by someone else after the
//                                              form opened (version is old); device = how it is now
//   POST   devices.php?action=import {csv}     -> {message, added}   (Import CSV; 422 lists the bad rows)
//   DELETE devices.php?id=5                    -> {message}
//   DELETE devices.php?ids=1,2,3               -> {message, deleted}   (Delete selected, up to 100)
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

// 409: the device was saved by someone else (or in another tab) after the Edit form was opened.
// Says who and when, and sends the device as it is now, so the form can show what they changed.
function edit_conflict(array $user, array $current): never
{
    $stmt = db()->prepare('SELECT user_id, user_name, created_at FROM activity_logs
                           WHERE device_id = ? AND user_name IS NOT NULL
                           ORDER BY id DESC LIMIT 1');
    $stmt->execute([$current['id']]);
    $last = $stmt->fetch();

    $when = $last ? ' (' . when_label(strtotime($last['created_at'])) . ')' : '';
    $message = match (true) {
        !$last                                       => 'Someone else changed this device after you opened it.',
        (int) $last['user_id'] === (int) $user['id'] => "You changed this device in another tab or window after this one was opened$when.",
        default                                      => ucfirst($last['user_name']) . " changed this device after you opened it$when.",
    };
    json_response(['error' => $message, 'device' => device_to_array($current)], 409);
}

// Add a device ($device = null) or update it with the sent JSON.
function save_from_request(array $user, ?array $device): never
{
    $input = request_data();
    // The Edit form sends the version it opened. Saved by someone else since then? Then say so
    // instead of overwriting their change. (Without a version, e.g. from a script, it just saves.)
    $version = $device && is_numeric($input['version'] ?? null) ? (int) $input['version'] : null;
    if ($version !== null && $version !== (int) $device['edit_version']) {
        edit_conflict($user, $device);
    }

    [$values, $errors] = validate_device($input, $device);
    if ($errors) {
        json_error('Please fix the highlighted fields.', 422, $errors);
    }

    // All or nothing: if any step fails, nothing is saved (no half-saved device)
    db()->beginTransaction();
    try {
        $savedId = save_device($values, $device['id'] ?? null, $version);
        if (!$savedId) {
            // Someone saved it in the split second since the check above
            db()->rollBack();
            $current = find_device($device['id']);
            $current ? edit_conflict($user, $current) : json_error('That device no longer exists.', 404);
        }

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
        } elseif ($saved['auto_check'] && $saved['status'] !== 'maintenance' && network_paused($saved['ip_address'])) {
            $network = network_label(network_of($saved['ip_address']));
            $message .= " Checks are paused for $network (NetTrack can't reach it), so it's checked when they start again.";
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

// Delete several devices at once ("Delete selected"). All or nothing.
function delete_selected(array $user, string $ids): never
{
    $ids = array_slice(array_unique(array_filter(array_map('intval', explode(',', $ids)))), 0, 100);
    $names = [];

    db()->beginTransaction();
    try {
        foreach ($ids as $id) {
            $device = find_device($id);
            if (!$device) {
                continue; // deleted meanwhile (maybe in another tab)
            }
            delete_device($id);
            log_activity($user['id'], 'deleted', "{$device['name']} deleted");
            $names[] = $device['name'];
        }
        record_snapshot();
        db()->commit();
    } catch (Throwable $ex) {
        db()->rollBack();
        throw $ex;
    }

    $count = count($names);
    json_response([
        'message' => match ($count) {
            0       => 'Nothing was deleted: those devices were already gone.',
            1       => "{$names[0]} was deleted.",
            default => "$count devices were deleted.",
        },
        'deleted' => $count,
    ]);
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
            'sort'   => $_GET['sort'] ?? 'name',
            'dir'    => $_GET['dir'] ?? 'asc',
        ];
        $export = $_GET['export'] ?? '';
        if ($export === 'xlsx') {
            send_devices_xlsx(all_devices($filters)); // Export Excel
        }
        if ($export === 'csv') {
            send_devices_csv(all_devices($filters)); // for Import CSV in another NetTrack
        }

        $perPage = (int) ($_GET['per_page'] ?? 0);
        if (!in_array($perPage, PER_PAGE_CHOICES, true)) {
            $perPage = (int) config('devices_per_page');
        }
        $result = search_devices($filters, (int) ($_GET['page'] ?? 1), $perPage);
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
        if (($_GET['action'] ?? '') === 'import') {
            $added = import_devices_csv(text_input(request_data(), 'csv'), $user);
            json_response(['message' => "$added device" . ($added === 1 ? '' : 's') . ' imported.', 'added' => $added]);
        }
        save_from_request($user, null);

    case 'PUT':
        save_from_request($user, device_from_query($id));

    case 'DELETE':
        if (isset($_GET['ids'])) {
            delete_selected($user, $_GET['ids']);
        }
        $device = device_from_query($id);
        delete_device($device['id']);
        log_activity($user['id'], 'deleted', "{$device['name']} deleted");
        record_snapshot();
        json_response(['message' => "{$device['name']} was deleted."]);
}

json_error('Use GET, POST, PUT or DELETE.', 405);
