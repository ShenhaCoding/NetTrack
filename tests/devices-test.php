<?php
// The Devices page: add, view, edit, delete, search, sort, and the CSV files.

test('Adding a device answers 201 and saves it', function () {
    $device = add_device(['name' => 'Office Router', 'mac_address' => '00-1a-2b-3c-4d-5e', 'status' => 'online']);
    same('Office Router', $device['name']);
    same('online', $device['status']);
    same('00:1A:2B:3C:4D:5E', $device['mac_address'], 'the MAC address in one format');

    $response = admin()->get("devices.php?id={$device['id']}");
    expect_status(200, $response, 'View');
    same('Office Router', $response->data['device']['name']);
    same('online', $response->data['history']['changes'][0]['status'] ?? null, 'the first status in the history');
});

test('A device with empty fields gets 422 with a message per field', function () {
    $response = admin()->post('devices.php', []);
    expect_status(422, $response);
    same(['name', 'type', 'ip_address', 'location', 'status'], array_keys($response->data['errors']));
});

test('Wrong IP and MAC addresses, types and statuses get 422', function () {
    $response = admin()->post('devices.php', [
        'name' => 'Bad', 'type' => 'Toaster', 'ip_address' => '300.1.1.1', 'mac_address' => 'hello',
        'location' => 'Lab', 'status' => 'broken',
    ]);
    expect_status(422, $response);
    same(['type', 'ip_address', 'mac_address', 'status'], array_keys($response->data['errors']));
});

test("Two devices can't have the same IP address", function () {
    $first = add_device();
    $response = admin()->post('devices.php', ['name' => 'Copy', 'type' => 'PC', 'ip_address' => $first['ip_address'], 'location' => 'Lab', 'status' => 'online']);
    expect_status(422, $response);
    contains('Another device already uses this IP address', $response->data['errors']['ip_address'] ?? '');

    // Saving the same device again with its own IP is fine
    $response = admin()->put("devices.php?id={$first['id']}", ['name' => $first['name'], 'type' => 'Router', 'ip_address' => $first['ip_address'], 'location' => 'Lab', 'status' => 'online']);
    expect_status(200, $response, 'editing it with its own IP');
});

test('Editing a device saves it and logs "marked offline"', function () {
    $device = add_device(['name' => 'Lab Switch', 'type' => 'Switch']);
    $response = admin()->put("devices.php?id={$device['id']}", ['name' => 'Lab Switch 2', 'type' => 'Switch', 'ip_address' => $device['ip_address'], 'location' => 'Lab', 'status' => 'offline']);
    expect_status(200, $response);
    same('Lab Switch 2', $response->data['device']['name']);
    same('offline', $response->data['device']['status']);

    $stmt = db()->prepare('SELECT message FROM activity_logs WHERE device_id = ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$device['id']]);
    same('Lab Switch 2 marked offline', $stmt->fetchColumn());
});

test('Saving over a change someone else made after you opened the form gets 409 and says who', function () {
    $device = add_device(['location' => 'Lab']);
    same(0, $device['version'], 'a new device');
    $form = fn(array $changes) => $changes + [
        'name' => $device['name'], 'type' => $device['type'], 'ip_address' => $device['ip_address'],
        'location' => 'Lab', 'status' => $device['mode'],
    ];
    $other = add_account(['role' => 'Administrator']);
    $otherBrowser = signed_in($other['username']);
    try {
        conflicting_saves($device, $form, $other, $otherBrowser);
    } finally {
        // Other tests need admin to be the only Administrator
        expect_status(200, admin()->delete("users.php?id={$other['id']}"), 'delete the second Administrator');
    }
});

function conflicting_saves(array $device, callable $form, array $other, Browser $otherBrowser): void
{
    // Both open the form (version 0). The other administrator saves first.
    $response = $otherBrowser->put("devices.php?id={$device['id']}", $form(['location' => 'Room 2', 'version' => 0]));
    expect_status(200, $response, 'the first save');
    same(1, $response->data['device']['version']);

    // Then admin saves the form it opened before that: refused, nothing overwritten
    $response = admin()->put("devices.php?id={$device['id']}", $form(['name' => 'Mine', 'version' => 0]));
    expect_status(409, $response, 'saving an old version');
    contains(ucfirst($other['username']) . ' changed this device after you opened it (Today, ', $response->data['error']);
    same('Room 2', $response->data['device']['location'], 'the device as it is now');
    same(1, $response->data['device']['version']);
    same($device['name'], find_device($device['id'])['name'], 'not saved');
    same('Room 2', find_device($device['id'])['location'], 'their change is kept');

    // "Save mine anyway" sends the version it was just shown
    $response = admin()->put("devices.php?id={$device['id']}", $form(['name' => 'Mine', 'version' => 1]));
    expect_status(200, $response, 'saving over it on purpose');
    same('Mine', $response->data['device']['name']);
    same(2, $response->data['device']['version']);

    // Your own save from another tab
    $response = admin()->put("devices.php?id={$device['id']}", $form(['name' => 'Mine again', 'version' => 1]));
    expect_status(409, $response, 'another tab');
    contains('You changed this device in another tab or window', $response->data['error']);

    // The automatic checks don't count as a change (they update the device every minute)
    db()->prepare("UPDATE devices SET status = 'offline', last_checked_at = NOW(), response_ms = NULL WHERE id = ?")->execute([$device['id']]);
    expect_status(200, admin()->put("devices.php?id={$device['id']}", $form(['name' => 'Mine', 'version' => 2])), 'after a check');

    // Without a version (a script, an older page) it just saves
    expect_status(200, admin()->put("devices.php?id={$device['id']}", $form(['name' => 'No version'])), 'no version');
    same(4, find_device($device['id'])['edit_version']);
}

test('A device that no longer exists gets 404', function () {
    expect_status(404, admin()->get('devices.php?id=999999'), 'View');
    expect_status(404, admin()->put('devices.php?id=999999', ['name' => 'Gone']), 'Edit');
    expect_status(404, admin()->delete('devices.php?id=999999'), 'Delete');
});

test('Deleting a device removes it', function () {
    $device = add_device(['name' => 'Old Printer', 'type' => 'Printer']);
    $response = admin()->delete("devices.php?id={$device['id']}");
    expect_status(200, $response);
    same('Old Printer was deleted.', $response->data['message']);
    expect_status(404, admin()->get("devices.php?id={$device['id']}"), 'View after deleting');
});

test('Delete selected removes several devices at once', function () {
    $ids = [add_device()['id'], add_device()['id'], add_device()['id']];
    $response = admin()->delete('devices.php?ids=' . implode(',', $ids));
    expect_status(200, $response);
    same(3, $response->data['deleted']);
    same('3 devices were deleted.', $response->data['message']);

    $response = admin()->delete('devices.php?ids=' . implode(',', $ids));
    same(0, $response->data['deleted'], 'deleting them again');
});

test('Search finds devices by name, IP address or location', function () {
    $device = add_device(['name' => 'Zebra Label Printer', 'type' => 'Printer', 'location' => 'Warehouse 7']);
    foreach (['zebra', $device['ip_address'], 'Warehouse 7'] as $text) {
        $response = admin()->get('devices.php?q=' . urlencode($text));
        expect_status(200, $response, "search \"$text\"");
        same(['Zebra Label Printer'], array_column($response->data['devices'], 'name'), "search \"$text\"");
    }
    same(0, admin()->get('devices.php?q=nothing-like-this')->data['total'], 'search with no match');
});

test('Filters by status and type', function () {
    add_device(['name' => 'Filter AP', 'type' => 'Access Point', 'location' => 'Filter room', 'status' => 'maintenance']);
    add_device(['name' => 'Filter PC', 'type' => 'PC', 'location' => 'Filter room', 'status' => 'online']);
    $names = fn($query) => array_column(admin()->get("devices.php?q=Filter+room&$query")->data['devices'], 'name');
    same(['Filter AP'], $names('status=maintenance'), 'status = Maintenance');
    same(['Filter PC'], $names('type=PC'), 'type = PC');
    same([], $names('status=offline&type=PC'), 'both filters');
});

test('Sorting by IP address puts .2 before .10', function () {
    foreach (['10.98.0.10', '10.98.0.2', '10.98.0.1'] as $ip) {
        add_device(['ip_address' => $ip, 'location' => 'Sort test']);
    }
    $ips = fn($dir) => array_column(admin()->get("devices.php?q=Sort+test&sort=ip&dir=$dir")->data['devices'], 'ip_address');
    same(['10.98.0.1', '10.98.0.2', '10.98.0.10'], $ips('asc'), 'A to Z');
    same(['10.98.0.10', '10.98.0.2', '10.98.0.1'], $ips('desc'), 'Z to A');
});

test('The list is split into pages', function () {
    foreach (range(1, 12) as $n) {
        add_device(['location' => 'Paging test']);
    }
    $response = admin()->get('devices.php?q=Paging+test&page=2');
    same(12, $response->data['total']);
    same(2, $response->data['pages'], 'pages of 10');
    same(2, count($response->data['devices']), 'devices on page 2');
    same(1, admin()->get('devices.php?q=Paging+test&per_page=25')->data['pages'], '25 per page');
    same(2, admin()->get('devices.php?q=Paging+test&per_page=7')->data['pages'], 'a size not offered = 10');
});

test('An automatic device is pinged right after saving', function () {
    $response = admin()->post('devices.php', ['name' => 'This computer', 'type' => 'Server', 'ip_address' => '127.0.0.1', 'location' => 'Docker', 'status' => 'auto']);
    expect_status(201, $response);
    same('online', $response->data['pinged'], 'the ping result');
    same('auto', $response->data['device']['mode']);
    contains('Ping check: Online', $response->data['message']);
    check($response->data['device']['response'] !== '', 'the response time is shown');
});

test('Export CSV gives a file with the devices', function () {
    add_device(['name' => '=Formula Router', 'location' => 'Export test']);
    $response = admin()->get('devices.php?export=csv&q=Export+test');
    expect_status(200, $response);
    contains('text/csv', $response->headers['content-type'] ?? '');
    $lines = explode("\n", trim($response->body));
    same("\xEF\xBB\xBFname,type,ip_address,mac_address,location,manufacturer,notes,status,uptime_7_days,last_checked,response_time", $lines[0], 'the header row');
    same(2, count($lines), 'the header and one device');
    contains("\"'=Formula Router\",Router", $lines[1], "a ' in front of a formula (CSV injection)");
});

test('Export Excel gives an .xlsx file with readable columns', function () {
    $longName = 'Excel test ' . str_repeat('quite a long device name ', 2);
    add_device(['name' => '=Formula Switch', 'location' => 'Excel test']);
    add_device(['name' => trim($longName), 'location' => 'Excel test', 'notes' => 'Ask A & B <first>']);
    $response = admin()->get('devices.php?export=xlsx&q=Excel+test');
    expect_status(200, $response);
    contains('spreadsheetml.sheet', $response->headers['content-type'] ?? '');
    contains('.xlsx', $response->headers['content-disposition'] ?? '');

    $files = unzip($response->body);
    same(['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/styles.xml', 'xl/worksheets/sheet1.xml'], array_keys($files));
    foreach ($files as $name => $xml) {
        check(simplexml_load_string($xml) !== false, "$name is valid XML");
    }
    $sheet = $files['xl/worksheets/sheet1.xml'];
    contains('<t xml:space="preserve">IP address</t>', $sheet, 'the header row');
    contains('<t xml:space="preserve">=Formula Switch</t>', $sheet, 'a formula stays plain text');
    contains('Ask A &amp; B &lt;first&gt;', $sheet, 'the notes');
    contains('state="frozen"', $sheet, 'the header row stays at the top');
    contains('<autoFilter ref="A1:M3"/>', $sheet, 'filter buttons, the header and 2 devices');
    preg_match('/<col min="1" max="1" width="(\d+)"/', $sheet, $width);
    check((int) $width[1] >= strlen(trim($longName)), 'the Name column is as wide as the longest name');
});

test('Import CSV adds every row', function () {
    $csv = "Name,Type,IP address,Location,Status\n"
        . "Import Switch,switch,10.97.0.1,Import room,online\n"
        . "\"Import AP, upstairs\",ACCESS POINT,10.97.0.2,Import room,maintenance\n";
    $response = admin()->post('devices.php?action=import', ['csv' => $csv]);
    expect_status(200, $response);
    same(2, $response->data['added']);

    $devices = admin()->get('devices.php?q=Import+room')->data['devices'];
    same(['Import AP, upstairs', 'Import Switch'], array_column($devices, 'name'));
    same(['Access Point', 'Switch'], array_column($devices, 'type'), 'types written like in the list');
});

test('Import CSV adds nothing when one row is wrong', function () {
    $csv = "name,type,ip_address,location\nGood Row,Router,10.96.0.1,Lab\nBad Row,Router,not-an-ip,Lab\n";
    $response = admin()->post('devices.php?action=import', ['csv' => $csv]);
    expect_status(422, $response);
    contains('Row 3:', $response->data['errors']['rows'][0] ?? '');
    same(0, admin()->get('devices.php?q=Good+Row')->data['total'], 'the good row was not added either');

    $response = admin()->post('devices.php?action=import', ['csv' => "name,type\nNo IP,Router\n"]);
    expect_status(422, $response, 'missing columns');
});
