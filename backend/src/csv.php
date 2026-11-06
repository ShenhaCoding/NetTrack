<?php
// Devices as a CSV file (Excel and Google Sheets open it): Export CSV and Import CSV.
// The first 8 columns are the same both ways, so an exported file can be imported again.

const CSV_COLUMNS = ['name', 'type', 'ip_address', 'mac_address', 'location', 'manufacturer', 'notes', 'status'];
const CSV_MAX_ROWS = 1000;

// Start a CSV file download. Returns where to write the rows.
function csv_download(string $filename)
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // tells Excel the file is UTF-8 (accents, ñ)
    return $out;
}

// Send the devices as a file download. The last 3 columns are only for reading.
function send_devices_csv(array $devices): never
{
    $out = csv_download('nettrack-devices-' . date('Y-m-d') . '.csv');
    fputcsv($out, [...CSV_COLUMNS, 'uptime_7_days', 'last_checked', 'response_time'], ',', '"', '');
    foreach ($devices as $device) {
        $uptime = device_uptime((int) $device['id']);
        $row = [
            $device['name'], $device['type'], $device['ip_address'], $device['mac_address'] ?? '',
            $device['location'], $device['manufacturer'] ?? '', $device['notes'] ?? '', status_mode($device),
            $uptime === null ? '' : "$uptime%", last_checked_label($device), response_label($device),
        ];
        fputcsv($out, array_map('csv_safe', $row), ',', '"', '');
    }
    fclose($out);
    exit;
}

// The Reports page's numbers per day (Download CSV). Empty = no history yet that day.
function send_report_csv(array $days): never
{
    $out = csv_download('nettrack-report-' . count($days) . '-days-' . date('Y-m-d') . '.csv');
    fputcsv($out, ['date', 'total', 'online', 'offline', 'maintenance'], ',', '"', '');
    foreach ($days as $day) {
        fputcsv($out, [$day['date'], $day['total'], $day['online'], $day['offline'], $day['maintenance']], ',', '"', '');
    }
    fclose($out);
    exit;
}

// A cell Excel could run as a formula (=, +, -, @) gets a ' in front (CSV injection).
function csv_safe(string $value): string
{
    return preg_match('/^[=+\-@\t\r]/', $value) ? "'$value" : $value;
}

// Add every device in a CSV file. All or nothing: if any row has a mistake, nothing is added
// and the answer (422) lists the mistakes by row. Returns how many devices were added.
function import_devices_csv(string $csv, array $user): int
{
    $rows = csv_rows($csv);
    $header = array_map('csv_header_name', array_shift($rows) ?? []);
    $missing = array_diff(['name', 'type', 'ip_address', 'location'], $header);
    if ($missing) {
        json_error('The file needs these columns: name, type, ip_address, location.', 422,
            ['rows' => ['Missing: ' . implode(', ', $missing) . '. Download the template to see the columns.']]);
    }
    if (count($rows) > CSV_MAX_ROWS) {
        json_error('The file has too many rows: at most ' . CSV_MAX_ROWS . ' devices at once.', 422);
    }

    $devices = [];
    $problems = [];
    $seenIps = [];
    foreach ($rows as $i => $cells) {
        $line = $i + 2; // row 1 is the header
        $input = [];
        foreach ($header as $column => $name) {
            $input[$name] = csv_unsafe(trim($cells[$column] ?? ''));
        }
        $input['type'] = csv_device_type($input['type']);
        $input['status'] = csv_status($input['status'] ?? '');

        [$data, $errors] = validate_device($input);
        $ip = $data['ip_address'];
        if (!isset($errors['ip_address']) && isset($seenIps[$ip])) {
            $errors['ip_address'] = "This IP address is also on row {$seenIps[$ip]}.";
        }
        $seenIps[$ip] ??= $line;

        if ($errors) {
            $problems[] = "Row $line: " . implode(' ', $errors);
        } else {
            $devices[] = $data;
        }
    }

    if (!$devices && !$problems) {
        json_error('The file has no devices in it.', 422);
    }
    if ($problems) {
        json_error('Nothing was imported. Fix these rows in the file and try again.', 422,
            ['rows' => array_slice($problems, 0, 20)]);
    }

    db()->beginTransaction();
    try {
        foreach ($devices as $data) {
            $id = save_device($data);
            if (!$data['auto_check']) {
                record_status_change($id, $data['status']); // automatic ones get theirs at the first ping
            }
        }
        $count = count($devices);
        log_activity($user['id'], 'added', "$count device" . ($count === 1 ? '' : 's') . ' imported from a CSV file');
        record_snapshot();
        db()->commit();
    } catch (Throwable $ex) {
        db()->rollBack();
        throw $ex;
    }
    return $count;
}

// The rows of a CSV text, without empty lines. Quoted cells may contain commas and line breaks.
function csv_rows(string $csv): array
{
    $stream = fopen('php://temp', 'r+');
    fwrite($stream, preg_replace('/^\xEF\xBB\xBF/', '', $csv)); // drop Excel's UTF-8 mark
    rewind($stream);

    $rows = [];
    while (($cells = fgetcsv($stream, null, ',', '"', '')) !== false) {
        if (array_filter($cells, fn($cell) => trim((string) $cell) !== '')) {
            $rows[] = $cells;
        }
    }
    fclose($stream);
    return $rows;
}

// "IP address", "ip-address" and "IP_ADDRESS" all mean ip_address.
function csv_header_name(?string $name): string
{
    $name = preg_replace('/[\s-]+/', '_', strtolower(trim((string) $name)));
    return ['ip' => 'ip_address', 'mac' => 'mac_address'][$name] ?? $name;
}

// Undo csv_safe(), so an exported file imports back the same.
function csv_unsafe(string $value): string
{
    return preg_match("/^'[=+\\-@]/", $value) ? substr($value, 1) : $value;
}

// "router" or "ROUTER" -> "Router" (the name in device-types.json)
function csv_device_type(string $type): string
{
    foreach (device_types() as $name) {
        if (strcasecmp($name, $type) === 0) {
            return $name;
        }
    }
    return $type; // unknown: validate_device() says "Choose a device type."
}

// The Status column: auto (also empty or "Automatic (ping)"), online, offline or maintenance
function csv_status(string $status): string
{
    $status = strtolower(trim($status));
    return $status === '' || str_starts_with($status, 'auto') ? 'auto' : $status;
}
