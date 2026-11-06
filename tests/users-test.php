<?php
// Roles (Administrator, Viewer), Settings -> Users and Settings -> Accounts.

test('A Viewer can look but not change anything (403)', function () {
    expect_status(200, viewer()->get('devices.php'), 'the Devices list');
    expect_status(200, viewer()->get('reports.php'), 'Reports');
    expect_status(403, viewer()->post('devices.php', ['name' => 'Sneaky']), 'adding a device');
    expect_status(403, viewer()->delete('devices.php?id=1'), 'deleting a device');
    expect_status(403, viewer()->get('users.php'), 'Settings -> Users');
    expect_status(403, viewer()->get('scan.php'), 'Scan network');
});

test('Adding an account checks every field (422)', function () {
    $response = admin()->post('users.php', []);
    expect_status(422, $response);
    same(['username', 'email', 'role', 'password'], array_keys($response->data['errors']));

    $response = admin()->post('users.php', ['username' => 'admin', 'email' => 'admin@nettrack.local', 'role' => 'Viewer', 'password' => 'long-enough', 'confirm_password' => 'different']);
    expect_status(422, $response, 'taken name and email, passwords not the same');
    same(['username', 'email', 'confirm_password'], array_keys($response->data['errors']));
    contains('already taken', $response->data['errors']['username']);
});

test('Editing an account with an empty password keeps the old one', function () {
    $account = add_account();
    $response = admin()->put("users.php?id={$account['id']}", ['username' => $account['username'], 'email' => 'new-address@test.local', 'role' => 'Viewer', 'password' => '']);
    expect_status(200, $response);
    same('new-address@test.local', $response->data['user']['email']);
    signed_in($account['username']); // the old password still works
});

test("The only Administrator can't be deleted or made a Viewer", function () {
    $me = admin()->get('auth.php')->data['user'];
    $response = admin()->delete("users.php?id={$me['id']}");
    expect_status(409, $response, 'delete');
    contains('only Administrator', $response->data['error']);

    $response = admin()->put("users.php?id={$me['id']}", ['username' => 'admin', 'email' => 'admin@nettrack.local', 'role' => 'Viewer', 'password' => '']);
    expect_status(422, $response, 'make it a Viewer');
    contains('at least one Administrator', $response->data['errors']['role'] ?? '');
});

test('With two Administrators, deleting your own account signs you out', function () {
    $account = add_account(['role' => 'Administrator']);
    $second = signed_in($account['username']);
    $response = $second->delete("users.php?id={$account['id']}");
    expect_status(200, $response);
    same(true, $response->data['signed_out']);
    expect_status(401, $second->get('auth.php'), 'after deleting yourself');
    expect_status(200, admin()->get('auth.php'), 'the other Administrator is still signed in');
});

test("A deleted account's changes still show its name in Activity", function () {
    $account = add_account(['role' => 'Administrator']);
    $browser = signed_in($account['username']);
    add_device_as($browser, 'Left Behind Router');
    expect_status(200, admin()->delete("users.php?id={$account['id']}"));

    $items = admin()->get('activity.php?q=Left+Behind+Router')->data['items'];
    same(ucfirst($account['username']), $items[0]['by'] ?? null);
});

test('Changing your own password checks the current one first', function () {
    $account = add_account();
    $browser = signed_in($account['username']);

    $response = $browser->post('account.php?action=password', ['current_password' => 'wrong', 'new_password' => 'brand-new-pass', 'confirm_password' => 'brand-new-pass']);
    expect_status(422, $response, 'wrong current password');
    same(['current_password'], array_keys($response->data['errors']));

    $response = $browser->post('account.php?action=password', ['current_password' => TEST_PASSWORD, 'new_password' => 'brand-new-pass', 'confirm_password' => 'brand-new-pass']);
    expect_status(200, $response);
    signed_in($account['username'], 'brand-new-pass');
    expect_status(401, (new Browser())->post('auth.php?action=login', ['login' => $account['username'], 'password' => TEST_PASSWORD]), 'the old password');
});

test('The Email alerts switch is off at first and remembers the choice', function () {
    $browser = signed_in(add_account()['username']);
    same(false, $browser->get('account.php')->data['email_alerts'], 'at first');

    expect_status(200, $browser->post('account.php?action=email_alerts', ['enabled' => true]));
    same(true, $browser->get('account.php')->data['email_alerts'], 'after turning it on');

    expect_status(200, $browser->post('account.php?action=email_alerts', ['enabled' => false]));
    same(false, $browser->get('account.php')->data['email_alerts'], 'after turning it off');
});

// Add a device as someone other than admin.
function add_device_as(Browser $browser, string $name): void
{
    $response = $browser->post('devices.php', ['name' => $name, 'type' => 'Router', 'ip_address' => unique_ip(), 'location' => 'Lab', 'status' => 'online']);
    expect_status(201, $response, "add $name");
}
