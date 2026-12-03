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

test('One sign-in per account: signing in on another browser signs the first one out', function () {
    $account = add_account();
    $first = signed_in($account['username']);
    expect_status(200, $first->get('auth.php'), 'the first browser is signed in');

    $second = signed_in($account['username']);
    $response = $first->get('auth.php');
    expect_status(401, $response, 'the first browser after the second signed in');
    contains('signed in on another browser or device', $response->data['error'] ?? '');
    expect_status(401, $first->get('devices.php'), 'the first browser stays signed out');
    expect_status(200, $second->get('auth.php'), 'the newest sign-in works');

    // Signing out of the old browser doesn't touch the new sign-in
    $first->post('auth.php?action=logout');
    expect_status(200, $second->get('auth.php'), 'after the old browser signed out');

    // Signing out of the newest one leaves the account signed in nowhere
    expect_status(200, $second->post('auth.php?action=logout'));
    $stmt = db()->prepare('SELECT session_token FROM users WHERE id = ?');
    $stmt->execute([$account['id']]);
    same(null, $stmt->fetchColumn(), 'the saved sign-in after signing out');
});

test('A new password from an administrator signs that person out, but not yourself', function () {
    $account = add_account();
    $browser = signed_in($account['username']);
    $fields = ['username' => $account['username'], 'email' => $account['email'], 'role' => 'Viewer'];

    expect_status(200, admin()->put("users.php?id={$account['id']}", $fields + ['password' => '']));
    expect_status(200, $browser->get('auth.php'), 'saved without a new password: still signed in');

    expect_status(200, admin()->put("users.php?id={$account['id']}", $fields + ['password' => 'another-pass-1', 'confirm_password' => 'another-pass-1']));
    $response = $browser->get('auth.php');
    expect_status(401, $response, 'after the administrator set a new password');
    same('Please sign in again.', $response->data['error'] ?? null);

    // A new password for your own account (Users tab, or Settings -> Accounts) keeps you signed in
    $me = admin()->get('auth.php')->data['user'];
    $mine = ['username' => 'admin', 'email' => 'admin@nettrack.local', 'role' => 'Administrator'];
    try {
        expect_status(200, admin()->put("users.php?id={$me['id']}", $mine + ['password' => 'admin-temp-1', 'confirm_password' => 'admin-temp-1']));
        expect_status(200, admin()->get('auth.php'), 'after a new password for your own account');
    } finally {
        admin()->put("users.php?id={$me['id']}", $mine + ['password' => 'admin123', 'confirm_password' => 'admin123']);
    }
    $browser = signed_in($account['username'], 'another-pass-1');
    expect_status(200, $browser->post('account.php?action=password', ['current_password' => 'another-pass-1', 'new_password' => 'brand-new-pass', 'confirm_password' => 'brand-new-pass']));
    expect_status(200, $browser->get('auth.php'), 'after changing your own password in Settings');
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
