<?php
// "Checks paused" (backend/src/monitor.php): NetTrack can't reach your network, or the monitor
// stopped. And what running on a server needs: new passwords from the command line, an
// https-only sign-in cookie, and no emails without an email account.

const UNREACHABLE = '10.99.255.254'; // like unique_ip(): nothing answers there

// Set the monitor's network check for $run only (the test server itself never has one)
function with_network_check(string $address, callable $run): void
{
    $before = $GLOBALS['config']['monitor']['network_check'];
    $GLOBALS['config']['monitor']['network_check'] = $address;
    try {
        $run();
    } finally {
        $GLOBALS['config']['monitor']['network_check'] = $before;
    }
}

// As if the monitor just ran a normal round
function checks_running(): void
{
    db()->exec('UPDATE monitor_state SET last_round_at = NOW(), paused_since = NULL WHERE id = 1');
}

// No device is due for a check, so a monitor round only checks what a test makes due
function nothing_due(): void
{
    db()->exec('UPDATE devices SET last_checked_at = NOW()');
}

test('No "Checks paused" while the monitor runs and reaches the network', function () {
    checks_running();
    same(['paused' => false], admin()->get('alerts.php')->data['checks']);
});

test("Checks pause when the network check address doesn't answer, and devices keep their status", function () {
    checks_running();
    nothing_due();
    $device = add_device(['name' => unique_name('Paused Router ')]);
    db()->prepare("UPDATE devices SET auto_check = 1, status = 'online', last_checked_at = NOW() - INTERVAL 5 MINUTE WHERE id = ?")
        ->execute([$device['id']]);

    try {
        with_network_check(UNREACHABLE, function () {
            same(null, run_monitor_round(), 'the first round pauses');
            same(null, run_monitor_round(), 'the next round is still paused');
        });

        same('online', find_device($device['id'])['status'], 'the device keeps its status');
        $checks = admin()->get('alerts.php')->data['checks'];
        same(true, $checks['paused']);
        same('network', $checks['reason']);
        contains('Today', $checks['since']);
        contains("can't reach your network", $checks['message']);

        $paused = admin()->get('activity.php?q=Checks+paused')->data['items'];
        same(1, count($paused), 'one "Checks paused" in Activity, not one per round');
        contains(UNREACHABLE, $paused[0]['message']);
        same(0, count(admin()->get('activity.php?q=' . urlencode($device['name']) . '+went+offline')->data['items']), 'no "went offline" alert');
    } finally {
        checks_running();
    }
});

test('Checks start again by themselves when the address answers', function () {
    db()->exec('UPDATE monitor_state SET paused_since = NOW() - INTERVAL 10 MINUTE WHERE id = 1');
    nothing_due();
    with_network_check('127.0.0.1', function () { // the tests container itself always answers
        same(0, run_monitor_round(), 'a normal round again');
    });
    same(['paused' => false], admin()->get('alerts.php')->data['checks']);
    check(count(admin()->get('activity.php?q=Checks+started+again')->data['items']) >= 1, '"Checks started again" in Activity');
});

test('A device saved while the checks are paused is not marked Offline', function () {
    db()->exec('UPDATE monitor_state SET paused_since = NOW() WHERE id = 1');
    try {
        $response = admin()->post('devices.php', [
            'name' => unique_name('Paused Switch '), 'type' => 'Switch', 'ip_address' => unique_ip(),
            'location' => 'Test lab', 'status' => 'auto',
        ]);
        expect_status(201, $response);
        same(null, $response->data['pinged'], 'not pinged');
        contains('Checks are paused', $response->data['message']);
    } finally {
        checks_running();
    }
});

test('The notice also shows when the automatic checks stopped', function () {
    db()->exec('UPDATE monitor_state SET paused_since = NULL, last_round_at = NOW() - INTERVAL 10 MINUTE WHERE id = 1');
    try {
        $checks = admin()->get('alerts.php')->data['checks'];
        same(true, $checks['paused']);
        same('stopped', $checks['reason']);
        contains("aren't running", $checks['message']);
    } finally {
        checks_running();
    }
});

test('set-password.php gives an account a new password', function () {
    $account = add_account();
    $result = run_php_script('backend/scripts/set-password.php', [$account['username']], "brand-new-pass-1\n");
    same(0, $result['exit'], 'exit code (errors: ' . trim($result['errors']) . ')');
    contains('was changed', $result['output']);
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
