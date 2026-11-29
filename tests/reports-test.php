<?php
// Dashboard numbers, alerts (the bell), Activity and Reports.

test('The Dashboard counts match the devices', function () {
    add_device(['status' => 'maintenance']);
    $counts = admin()->get('status.php')->data['counts'];
    $total = (int) db()->query('SELECT COUNT(*) FROM devices')->fetchColumn();
    same($total, $counts['total'], 'total');
    same($total, $counts['online'] + $counts['offline'] + $counts['maintenance'], 'online + offline + maintenance');
    check($counts['maintenance'] >= 1, 'at least the one in maintenance');
});

test('A device that goes offline by itself shows on the bell until it is seen', function () {
    $device = add_device(['name' => 'Bell Router']);
    log_activity(null, 'offline', 'Bell Router went offline', $device['id']); // what the monitor does

    $response = admin()->get('alerts.php');
    expect_status(200, $response);
    same('Bell Router went offline', $response->data['alerts'][0]['message']);
    check($response->data['unread'] >= 1, 'an unread alert');

    $response = admin()->post('alerts.php?action=seen', ['seen_id' => $response->data['alerts'][0]['id']]);
    same(0, $response->data['unread'], 'after opening the bell');
});

test('Changes made by hand are not alerts', function () {
    $device = add_device(['name' => 'Hand Switch', 'type' => 'Switch']);
    admin()->put("devices.php?id={$device['id']}", ['name' => 'Hand Switch', 'type' => 'Switch', 'ip_address' => $device['ip_address'], 'location' => 'Lab', 'status' => 'offline']);
    $messages = array_column(admin()->get('alerts.php')->data['alerts'], 'message');
    check(!in_array('Hand Switch marked offline', $messages, true), 'no alert for "Hand Switch marked offline"');
});

test('Activity lists every change, newest first, with who did it', function () {
    add_device(['name' => 'Activity Probe']);
    $response = admin()->get('activity.php?q=Activity+Probe');
    expect_status(200, $response);
    same('Activity Probe added', $response->data['items'][0]['message']);
    same('Admin', $response->data['items'][0]['by']);
    same('added', $response->data['items'][0]['action']);

    admin()->delete('devices.php?id=' . add_device()['id']);
    $actions = array_unique(array_column(admin()->get('activity.php?action=deleted')->data['items'], 'action'));
    same(['deleted'], array_values($actions), 'the "deleted" filter');
});

test('Activity shows the last 24 hours unless another time is chosen', function () {
    $insert = db()->prepare('INSERT INTO activity_logs (user_id, action, message, created_at) VALUES (NULL, ?, ?, ?)');
    $insert->execute(['updated', 'Time test: 2 hours ago', date('Y-m-d H:i:s', time() - 2 * 3600)]);
    $insert->execute(['updated', 'Time test: 5 days ago', date('Y-m-d H:i:s', time() - 5 * 86400)]);
    $insert->execute(['updated', 'Time test: 40 days ago', date('Y-m-d H:i:s', time() - 40 * 86400)]);

    $found = fn($days) => array_column(admin()->get("activity.php?q=Time+test&days=$days")->data['items'], 'message');
    same(['Time test: 2 hours ago'], $found('1'), 'the last 24 hours');
    same(['Time test: 2 hours ago'], $found('3'), 'the last 3 days');
    same(['Time test: 2 hours ago', 'Time test: 5 days ago'], $found('7'), 'the last 7 days');
    same(['Time test: 2 hours ago'], $found(''), 'no choice = the last 24 hours');
    same(['Time test: 2 hours ago', 'Time test: 5 days ago'], $found('30'), 'the last 30 days');
    same(['Time test: 2 hours ago', 'Time test: 5 days ago', 'Time test: 40 days ago'], $found('all'), 'all time');
    same(1, admin()->get('activity.php?days=2')->data['days'], 'a time not offered = 24 hours');
    same(0, admin()->get('activity.php?days=all')->data['days'], 'all time = 0');
});

test('Reports gives one row per day for 7, 30 or 90 days', function () {
    foreach ([7, 30, 90] as $days) {
        $response = admin()->get("reports.php?days=$days");
        expect_status(200, $response, "$days days");
        $history = $response->data['history'];
        same($days, count($history), "rows for $days days");
        same('Today', $history[array_key_last($history)]['label'], 'the last row');
    }
    same(7, admin()->get('reports.php?days=5')->data['days'], 'a range not offered = 7 days');

    $types = array_column(admin()->get('reports.php')->data['types'], 'count', 'type');
    $routers = (int) db()->query("SELECT COUNT(*) FROM devices WHERE type = 'Router'")->fetchColumn();
    same($routers, $types['Router'], 'routers in "Devices by type"');
});

test('Reports Download Excel gives the counts per day', function () {
    $response = admin()->get('reports.php?days=30&export=xlsx');
    expect_status(200, $response);
    contains('spreadsheetml.sheet', $response->headers['content-type'] ?? '');
    $files = unzip($response->body);
    contains('name="Last 30 days"', $files['xl/workbook.xml'], 'the sheet name');
    $sheet = $files['xl/worksheets/sheet1.xml'];
    contains('<t xml:space="preserve">Total devices</t>', $sheet, 'the header row');
    same(31, substr_count($sheet, '<row '), 'the header and 30 days');
    same(30, substr_count($sheet, ' s="2"><v>'), 'each day is a real date');
});

test('Least reliable devices: a device that went offline is listed with its outages', function () {
    $device = add_device(['name' => 'Flaky Access Point', 'type' => 'Access Point']);
    // Online 2 hours ago, offline 1 hour ago, back online now
    db()->prepare('UPDATE status_changes SET changed_at = NOW() - INTERVAL 2 HOUR WHERE device_id = ?')->execute([$device['id']]);
    db()->prepare("INSERT INTO status_changes (device_id, status, changed_at) VALUES (?, 'offline', NOW() - INTERVAL 1 HOUR), (?, 'online', NOW())")
        ->execute([$device['id'], $device['id']]);

    $least = array_column(admin()->get('reports.php')->data['least_reliable'], null, 'name');
    check(isset($least['Flaky Access Point']), 'Flaky Access Point is listed');
    same(1, $least['Flaky Access Point']['outages']);
    same(50.0, (float) $least['Flaky Access Point']['uptime'], 'uptime (1 hour of 2)');
});
