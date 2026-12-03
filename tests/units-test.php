<?php
// Small helper functions, called directly (no web server needed).

test('duration_label() shows the two biggest units', function () {
    same('less than a minute', duration_label(59));
    same('25 mins', duration_label(25 * 60));
    same('3 hrs 12 mins', duration_label(3 * 3600 + 12 * 60));
    same('1 hr', duration_label(3600));
    same('2 days 4 hrs', duration_label(2 * 86400 + 4 * 3600 + 59));
});

test('time_ago() says how long ago', function () {
    same('Never', time_ago(null));
    same('Just now', time_ago(date('Y-m-d H:i:s')));
    same('5 mins ago', time_ago(date('Y-m-d H:i:s', time() - 5 * 60)));
    same('2 hrs ago', time_ago(date('Y-m-d H:i:s', time() - 2 * 3600 - 30)));
    same('1 day ago', time_ago(date('Y-m-d H:i:s', time() - 86400)));
});

test("uptime_percent() leaves maintenance out and rounds down", function () {
    same(50.0, uptime_percent(['online' => 50, 'offline' => 50, 'maintenance' => 1000]));
    same(99.9, uptime_percent(['online' => 9999, 'offline' => 1, 'maintenance' => 0]), 'a short outage is not 100%');
    same(100.0, uptime_percent(['online' => 60, 'offline' => 0, 'maintenance' => 0]));
    same(null, uptime_percent(['online' => 0, 'offline' => 0, 'maintenance' => 60]), 'nothing to count');
});

test('status_periods() turns the history into time online and offline', function () {
    $id = save_device(validate_device(['name' => 'History Test', 'type' => 'PC', 'ip_address' => unique_ip(), 'location' => 'Lab', 'status' => 'online'])[0]);
    $now = time();
    $insert = db()->prepare('INSERT INTO status_changes (device_id, status, changed_at) VALUES (?, ?, ?)');
    $insert->execute([$id, 'online', date('Y-m-d H:i:s', $now - 3 * 86400)]);      // before the 2 days asked for
    $insert->execute([$id, 'offline', date('Y-m-d H:i:s', $now - 86400)]);
    $insert->execute([$id, 'maintenance', date('Y-m-d H:i:s', $now - 3600)]);

    $seconds = time_per_status(status_periods($id, $now - 2 * 86400, $now));
    same(['online' => 86400, 'offline' => 86400 - 3600, 'maintenance' => 3600], $seconds);
});

test('network_hosts() only allows private networks from /24 to /30', function () {
    $hosts = network_hosts('192.168.1.0/24');
    same(254, count($hosts));
    same('192.168.1.1', $hosts[0]);
    same('192.168.1.254', end($hosts));
    same(['10.0.0.5', '10.0.0.6'], network_hosts('10.0.0.6/30'), 'any address in the network works');
    same(null, network_hosts('8.8.8.0/24'), 'a public network');
    same(null, network_hosts('192.168.0.0/16'), 'too big');
    same(null, network_hosts('hello'), 'not a network');
});

test('validate_device() cleans up what was typed', function () {
    [$data, $errors] = validate_device(['name' => '  Spaced Router  ', 'type' => 'Router', 'ip_address' => ' 192.168.50.1 ', 'mac_address' => 'aa-bb-cc-dd-ee-ff', 'location' => 'Lab', 'status' => 'auto']);
    same([], $errors);
    same('Spaced Router', $data['name']);
    same('192.168.50.1', $data['ip_address']);
    same('AA:BB:CC:DD:EE:FF', $data['mac_address']);
    same(1, $data['auto_check'], 'Automatic (ping)');
    same('offline', $data['status'], 'offline until the first ping');

    [, $errors] = validate_device(['name' => str_repeat('x', 101), 'type' => 'Router', 'ip_address' => '::1', 'location' => 'Lab', 'status' => 'online']);
    same(['name'], array_keys($errors), 'a long name (and IPv6 is fine)');
});

test('CSV import understands different headers, types and statuses', function () {
    same('ip_address', csv_header_name('IP address'));
    same('ip_address', csv_header_name(' ip-address '));
    same('mac_address', csv_header_name('MAC'));
    same('Access Point', csv_device_type('access point'));
    same('Toaster', csv_device_type('Toaster'), 'unknown types stay, so the row gets an error');
    same('auto', csv_status(''));
    same('auto', csv_status('Automatic (ping)'));
    same('offline', csv_status(' Offline '));
});

test('Excel files: column names, dates, sheet names and text', function () {
    same(['A', 'Z', 'AA', 'AZ', 'BA'], array_map('xlsx_column_name', [0, 25, 26, 51, 52]));
    same(25569.0, xlsx_date_number('1970-01-01 00:00:00'));
    same(46355.5, xlsx_date_number('2026-11-29 12:00:00'), 'noon on Nov 29, 2026');
    same('Last 30 days', xlsx_sheet_name('Last 30 days'));
    same('a b', xlsx_sheet_name('a/b'), 'no / in a sheet name');
    same('A &amp; B', xlsx_escape("A & B\x01"), '& escaped, control characters removed');
    same(21, xlsx_shown_length('datetime', '2026-11-29 10:15:00'));
    same(5, xlsx_shown_length('percent', 99.5), '99.5%');
    same(8, xlsx_shown_length('text', "short\nlonger!!"), 'the longest line');
});

test("CSV cells that Excel would run as a formula get a ' in front", function () {
    same("'=1+1", csv_safe('=1+1'));
    same("'-5", csv_safe('-5'));
    same("'@SUM(A1)", csv_safe('@SUM(A1)'));
    same('Router', csv_safe('Router'));
    same('=1+1', csv_unsafe(csv_safe('=1+1')), 'importing an exported file gives the same text');
    same("it's", csv_unsafe("it's"));
});

test('csv_rows() reads quoted cells and skips empty lines', function () {
    same([['a', 'b, c'], ['line 1' . "\n" . 'line 2', 'd']], csv_rows("\xEF\xBB\xBFa,\"b, c\"\n\n,\n\"line 1\nline 2\",d\n"));
});

test('Alert emails: the subject says how many alerts there are', function () {
    same('NetTrack: Office Router went offline', alert_email_subject([['message' => 'Office Router went offline']]));
    same('NetTrack: 3 alerts (Office Router went offline, ...)', alert_email_subject([
        ['message' => 'Office Router went offline'], ['message' => 'Printer went offline'], ['message' => 'Office Router is back online'],
    ]));
});

test('Alert emails: the text lists the alerts and how to stop them', function () {
    $body = alert_email_body(['username' => 'charmine'], [
        ['message' => 'Office Router went offline', 'created_at' => date('Y-m-d H:i:s')],
        ['message' => 'Office Router is back online', 'created_at' => date('Y-m-d H:i:s')],
    ]);
    contains('Hi Charmine,', $body);
    contains('these 2 changes', $body);
    contains('Office Router is back online', $body);
    contains('Turn it off there', $body);
    contains('See your devices: ' . config('app_url') . "/devices\n", $body, 'the short address of the Devices page');
});

test('An email with an attached file (the weekend backup)', function () {
    $file = tempnam(sys_get_temp_dir(), 'backup');
    $content = gzencode(str_repeat("INSERT INTO devices VALUES (1, 'Router');\n.hidden line\n", 200));
    file_put_contents($file, $content);
    try {
        $email = email_message('nettrack@example.com', "team@example.com\r\nBcc: someone@example.com", 'NetTrack backup', "Hi,\n.dot line\n", ['nettrack-2026-12-05-0230.sql.gz' => $file]);
        check(!preg_match('/^Bcc:/mi', $email), 'no extra header can sneak in through the address');
        contains('Content-Type: multipart/mixed; boundary="nettrack-', $email);
        contains('Content-Type: application/gzip; name="nettrack-2026-12-05-0230.sql.gz"', $email);
        contains('Content-Disposition: attachment; filename="nettrack-2026-12-05-0230.sql.gz"', $email);
        check(!preg_match("/(?<!\r)\n/", $email), 'every line ends with \r\n');
        check(max(array_map('strlen', explode("\r\n", $email))) <= 998, 'no line is longer than email allows');

        // The attached file comes back exactly as it was
        preg_match('/boundary="([^"]+)"/', $email, $m);
        $parts = explode("--{$m[1]}", $email);
        same(4, count($parts), 'headers, text, file, end');
        contains("Hi,\r\n.dot line", $parts[1]);
        same($content, base64_decode(explode("\r\n\r\n", $parts[2], 2)[1]), 'the attached file');

        $plain = email_message('nettrack@example.com', 'team@example.com', 'Test', 'Hello');
        contains('Content-Type: text/plain; charset=UTF-8', $plain);
        check(!str_contains($plain, 'multipart'), 'no attachment, no multipart');
    } finally {
        unlink($file);
    }

    [$subject, $body] = backup_email('deploy/backups/nettrack-2026-12-05-0230.sql.gz');
    contains('NetTrack backup', $subject);
    contains('nettrack-2026-12-05-0230.sql.gz', $body);
    contains('gunzip -c backups/nettrack-2026-12-05-0230.sql.gz | docker compose exec -T db', $body, 'how to put it back');
    same('52 KB', file_size_label(52 * 1024));
    same('1.3 MB', file_size_label((int) (1.3 * 1048576)));
});

test('Migrations are safe to run again', function () {
    run_migrations(migration_files()); // run_migrations() throws if one isn't
    check(is_file(migrated_marker()), 'the marker file is written');
    contains('_test', basename(migrated_marker()), 'the test database has its own marker');
});
