<?php
// "Checks paused" (backend/src/monitor.php): NetTrack can't reach a network (its router doesn't
// answer), or the monitor stopped. And what running on a server needs: new passwords from the
// command line, an https-only sign-in cookie, and no emails without an email account.
//
// The networks below: 10.99.200.x has an unreachable router (nothing answers on 10.99.x.y),
// 127.0.0.x has one that always answers (the tests container itself), 10.99.201.x has none.

const UNREACHABLE_ROUTER = '10.99.200.254';

// Set the monitor's routers for $run only (the test server itself never has any)
function with_network_check(string $routers, callable $run): void
{
    $before = $GLOBALS['config']['monitor']['network_check'];
    $GLOBALS['config']['monitor']['network_check'] = $routers;
    try {
        $run();
    } finally {
        $GLOBALS['config']['monitor']['network_check'] = $before;
    }
}

// As if the monitor just ran a normal round: nothing paused
function checks_running(): void
{
    db()->exec('UPDATE monitor_state SET last_round_at = NOW() WHERE id = 1');
    db()->exec('DELETE FROM paused_networks');
}

// No device is due for a check, so a monitor round only checks what a test makes due
function nothing_due(): void
{
    db()->exec('UPDATE devices SET last_checked_at = NOW()');
}

// An automatic device with this status, due for a check
function due_device(string $ip, string $status): array
{
    $device = add_device(['name' => unique_name('Network test '), 'ip_address' => $ip]);
    db()->prepare('UPDATE devices SET auto_check = 1, status = ?, last_checked_at = NOW() - INTERVAL 5 MINUTE WHERE id = ?')
        ->execute([$status, $device['id']]);
    return $device;
}

test('network_check lists one router per network', function () {
    with_network_check('192.168.100.1, 192.168.1.1;10.0.0.1 not-an-address 192.168.1.254', function () {
        same(['192.168.100' => '192.168.100.1', '192.168.1' => '192.168.1.1', '10.0.0' => '10.0.0.1'], network_check_routers(),
            'the first router of each network, bad entries skipped');
    });
    same('192.168.1', network_of('192.168.1.90'));
    same(null, network_of('fe80::1'), 'IPv6 has no network check');
    same('192.168.1.x', network_label('192.168.1'));
});

test('Routers are asked more patiently than devices, so a few lost pings pause nothing', function () {
    check(ROUTER_PINGS > 2, 'more pings than a device check (2)');
    check(ROUTER_WAIT_MS > config('monitor')['timeout_ms'], 'a longer wait than a device check');
    same(['ping', '-c', '4', '-W', '2', '192.168.1.1'], ping_command('192.168.1.1', ROUTER_WAIT_MS, ROUTER_PINGS),
        'up to 4 pings, 2 seconds each: one answer is enough');

    // A router that answers is still found at once, and a quiet one still pauses in the same round
    checks_running();
    nothing_due();
    try {
        with_network_check('10.99.204.254, 127.0.0.1', function () { // its own network, for a clean Activity below
            $started = microtime(true);
            same(['10.99.204.x' => '10.99.204.254'], update_paused_networks());
            check(microtime(true) - $started < 15, 'the round still ends in seconds');
        });
    } finally {
        checks_running();
    }
});

test('No "Checks paused" while the monitor runs and reaches every network', function () {
    checks_running();
    same(['paused' => false], admin()->get('alerts.php')->data['checks']);
});

test("Only the network whose router doesn't answer pauses; the others are checked as usual", function () {
    checks_running();
    nothing_due();
    $paused = due_device('10.99.200.5', 'online');   // its router doesn't answer
    $reachable = due_device('127.0.0.2', 'offline'); // its router answers, and so does it
    $noRouter = due_device('10.99.201.5', 'online'); // no router set: checked as before (no answer = Offline)

    try {
        with_network_check(UNREACHABLE_ROUTER . ', 127.0.0.1', function () {
            $round = run_monitor_round();
            same(['10.99.200.x' => UNREACHABLE_ROUTER], $round['paused'], 'the paused networks');
            same(2, $round['checked'], 'the two devices outside the paused network');
            run_monitor_round(); // a second paused round
        });

        same('online', find_device($paused['id'])['status'], 'the paused network keeps its status');
        same('online', find_device($reachable['id'])['status'], 'the reachable network is checked');
        same('offline', find_device($noRouter['id'])['status'], 'a network without a router is checked');

        $checks = admin()->get('alerts.php')->data['checks'];
        same(true, $checks['paused']);
        same('network', $checks['reason']);
        same(['10.99.200.x'], $checks['networks']);
        same('Checks paused for 10.99.200.x', $checks['title']);
        contains('Today', $checks['since']);
        contains('All other devices are checked as usual', $checks['message']);

        $activity = array_column(admin()->get('activity.php?q=Checks+paused+for+10.99.200.x')->data['items'], 'message');
        same(1, count($activity), 'one "Checks paused" in Activity, not one per round');
        contains(UNREACHABLE_ROUTER, $activity[0]);
        same(0, count(admin()->get('activity.php?q=' . urlencode($paused['name']) . '+went+offline')->data['items']), 'no "went offline" alert');
    } finally {
        checks_running();
    }
});

test('Two paused networks are both named', function () {
    db()->exec("INSERT INTO paused_networks (network, address, paused_since) VALUES
                ('10.99.202', '10.99.202.1', NOW() - INTERVAL 5 MINUTE), ('10.99.203', '10.99.203.1', NOW())");
    try {
        $checks = admin()->get('alerts.php')->data['checks'];
        same(['10.99.202.x', '10.99.203.x'], $checks['networks']);
        same('Checks paused for 10.99.202.x and 10.99.203.x', $checks['title']);
        contains('these networks', $checks['message']);
    } finally {
        checks_running();
    }
});

test("A network's checks start again by themselves when its router answers", function () {
    db()->exec("INSERT INTO paused_networks (network, address, paused_since) VALUES ('127.0.0', '127.0.0.1', NOW() - INTERVAL 10 MINUTE)");
    nothing_due();
    with_network_check('127.0.0.1', function () {
        same([], run_monitor_round()['paused'], 'nothing paused any more');
    });
    same(['paused' => false], admin()->get('alerts.php')->data['checks']);
    check(count(admin()->get('activity.php?q=Checks+started+again+for+127.0.0.x')->data['items']) >= 1, '"Checks started again" in Activity');
});

test('A network taken out of the settings is not paused any more', function () {
    db()->exec("INSERT INTO paused_networks (network, address, paused_since) VALUES ('10.99.204', '10.99.204.1', NOW())");
    nothing_due();
    with_network_check('127.0.0.1', fn() => run_monitor_round());
    same([], paused_networks());
});

test('A device saved in a paused network is not marked Offline', function () {
    db()->exec("INSERT INTO paused_networks (network, address, paused_since) VALUES ('10.99.205', '10.99.205.1', NOW())");
    try {
        $response = admin()->post('devices.php', [
            'name' => unique_name('Paused Switch '), 'type' => 'Switch', 'ip_address' => '10.99.205.7',
            'location' => 'Test lab', 'status' => 'auto',
        ]);
        expect_status(201, $response);
        same(null, $response->data['pinged'], 'not pinged');
        contains('Checks are paused for 10.99.205.x', $response->data['message']);
    } finally {
        checks_running();
    }
});

test('The notice also shows when the automatic checks stopped', function () {
    db()->exec('UPDATE monitor_state SET last_round_at = NOW() - INTERVAL 10 MINUTE WHERE id = 1');
    try {
        $checks = admin()->get('alerts.php')->data['checks'];
        same(true, $checks['paused']);
        same('stopped', $checks['reason']);
        same('Checks paused', $checks['title']);
        contains("aren't running", $checks['message']);
    } finally {
        checks_running();
    }
});

test('set-password.php gives an account a new password', function () {
    $account = add_account();
    $before = signed_in($account['username']);
    $result = run_php_script('backend/scripts/set-password.php', [$account['username']], "brand-new-pass-1\n");
    same(0, $result['exit'], 'exit code (errors: ' . trim($result['errors']) . ')');
    contains('was changed', $result['output']);
    expect_status(401, $before->get('auth.php'), 'whoever was signed in as it is signed out');
    signed_in($account['username'], 'brand-new-pass-1');

    $short = run_php_script('backend/scripts/set-password.php', [$account['username']], "short\n");
    same(1, $short['exit'], 'a short password is refused');
    contains('at least 8 characters', $short['errors']);
    signed_in($account['username'], 'brand-new-pass-1'); // unchanged

    $nobody = run_php_script('backend/scripts/set-password.php', ['nobody-here'], "long-enough-1\n");
    same(1, $nobody['exit']);
    contains('no account called', $nobody['errors']);
});

test('The sign-in cookie is https-only when NetTrack runs on https', function () {
    $before = $GLOBALS['config']['app_url'];
    try {
        $GLOBALS['config']['app_url'] = 'https://nettrack.duckdns.org';
        same(true, uses_https(), 'https://');
        $GLOBALS['config']['app_url'] = 'http://localhost:8080';
        same(false, uses_https(), 'http://');
    } finally {
        $GLOBALS['config']['app_url'] = $before;
    }

    // The test server runs on http, so its cookie can't be https-only (the browser would drop it)
    $response = (new Browser())->post('auth.php?action=login', ['login' => 'admin', 'password' => 'admin123']);
    expect_status(200, $response);
    check(!str_contains(strtolower($response->headers['set-cookie'] ?? ''), 'secure'), 'no Secure on http');
    contains('httponly', strtolower($response->headers['set-cookie'] ?? ''));
});

test('No alert emails without an email account (MAIL_HOST empty)', function () {
    $account = add_account();
    db()->prepare('UPDATE users SET email_alerts = 1, alerts_emailed_id = 0, alerts_emailed_at = NULL WHERE id = ?')
        ->execute([$account['id']]);
    log_activity(null, 'offline', 'Mail Test Router went offline');

    $before = $GLOBALS['config']['email']['host'];
    try {
        $GLOBALS['config']['email']['host'] = '';
        same(0, send_alert_emails());
    } finally {
        $GLOBALS['config']['email']['host'] = $before;
        db()->prepare('UPDATE users SET email_alerts = 0 WHERE id = ?')->execute([$account['id']]);
    }
});
