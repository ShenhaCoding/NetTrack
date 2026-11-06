<?php
// Signing in and out, login protection, and the checks every API does first.

test('Signing in with the right password works, by username or by email', function () {
    $browser = new Browser();
    $response = $browser->post('auth.php?action=login', ['login' => 'admin', 'password' => 'admin123']);
    expect_status(200, $response);
    same('admin', $response->data['user']['username']);
    same(true, $response->data['user']['is_admin']);

    expect_status(200, $browser->get('auth.php'), 'still signed in on the next request');
    expect_status(200, (new Browser())->post('auth.php?action=login', ['login' => 'admin@nettrack.local', 'password' => 'admin123']), 'sign in by email');
});

test('A wrong password gets 401 and says how many tries are left', function () {
    $browser = new Browser();
    foreach ([1, 2, 3] as $try) {
        $response = $browser->post('auth.php?action=login', ['login' => 'admin', 'password' => 'wrong']);
        expect_status(401, $response, "wrong password $try");
    }
    contains('2 tries left', $response->data['error']);

    // A good login starts the count again
    expect_status(200, $browser->post('auth.php?action=login', ['login' => 'admin', 'password' => 'admin123']));
    $stmt = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE login = ?');
    $stmt->execute(['admin']);
    same(0, (int) $stmt->fetchColumn(), 'wrong passwords left after a good login');
});

test('5 wrong passwords lock the login (429)', function () {
    $browser = new Browser();
    foreach ([1, 2, 3, 4, 5] as $try) {
        $response = $browser->post('auth.php?action=login', ['login' => 'nobody', 'password' => 'wrong']);
        expect_status(401, $response, "wrong password $try");
    }
    contains('locked for 15 minutes', $response->data['error']);

    $response = $browser->post('auth.php?action=login', ['login' => 'nobody', 'password' => 'wrong']);
    expect_status(429, $response, 'the 6th try');
    contains('Try again in 15 minutes', $response->data['error']);
});

test('An empty login form gets 422 with a message per field', function () {
    $response = (new Browser())->post('auth.php?action=login', []);
    expect_status(422, $response);
    same(['login', 'password'], array_keys($response->data['errors']));
});

test('Signing out ends the session', function () {
    $browser = signed_in('admin', 'admin123');
    expect_status(200, $browser->post('auth.php?action=logout'));
    expect_status(401, $browser->get('auth.php'), 'after signing out');
    expect_status(401, $browser->get('devices.php'), 'devices after signing out');
});

test('Every API answers 401 when nobody is signed in', function () {
    $browser = new Browser();
    foreach (['auth.php', 'devices.php', 'status.php', 'alerts.php', 'activity.php', 'reports.php', 'users.php', 'account.php', 'scan.php'] as $api) {
        expect_status(401, $browser->get($api), $api);
    }
    expect_status(401, $browser->post('devices.php', ['name' => 'Sneaky']), 'adding a device');
});

test('Changes that are not sent as JSON are refused (415, against CSRF)', function () {
    $response = admin()->send('POST', 'devices.php', 'name=Sneaky&type=Router', 'application/x-www-form-urlencoded');
    expect_status(415, $response);
    $response = admin()->send('DELETE', 'devices.php?id=1', '', 'text/plain');
    expect_status(415, $response, 'delete');
});

test('Broken JSON gets 400', function () {
    expect_status(400, admin()->send('POST', 'devices.php', '{"name": '));
});
