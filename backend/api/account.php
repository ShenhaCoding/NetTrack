<?php
// Settings -> Accounts: change your own profile and password, and your Email alerts switch.
//
//   GET  account.php                       -> {email_alerts, every_minutes}
//   POST account.php?action=profile        {username, email}                                -> {user, message}
//   POST account.php?action=password       {current_password, new_password, confirm_password} -> {message}
//   POST account.php?action=email_alerts   {enabled: true or false}                         -> {email_alerts, message}
//   POST account.php?action=test_email     -> {message}   (502 with the reason when it can't be sent)
//
// Form mistakes return 422 with a message per field.

require __DIR__ . '/../src/bootstrap.php';
$user = require_user();

$action = $_GET['action'] ?? '';

if (request_method() === 'GET') {
    json_response(['email_alerts' => email_alerts_on($user['id']), 'every_minutes' => (int) config('email')['every_minutes']]);
}

if (request_method() === 'POST' && $action === 'profile') {
    [$profile, $errors] = validate_profile(request_data(), $user['id']);
    if ($errors) {
        json_error('Please fix the highlighted fields.', 422, $errors);
    }
    update_profile($user['id'], $profile);
    json_response(['user' => user_to_array(array_merge($user, $profile)), 'message' => 'Profile saved.']);
}

if (request_method() === 'POST' && $action === 'password') {
    $errors = change_password($user['id'], request_data());
    if ($errors) {
        json_error('Please fix the highlighted fields.', 422, $errors);
    }
    json_response(['message' => 'Password updated.']);
}

if (request_method() === 'POST' && $action === 'email_alerts') {
    $on = (request_data()['enabled'] ?? false) === true;
    set_email_alerts($user['id'], $on);
    json_response([
        'email_alerts' => $on,
        'message'      => $on ? "Email alerts are on. They go to {$user['email']}." : 'Email alerts are off.',
    ]);
}

if (request_method() === 'POST' && $action === 'test_email') {
    if (time() - ($_SESSION['test_email_at'] ?? 0) < 30) {
        json_error('Wait a few seconds before sending another test email.', 429);
    }
    $_SESSION['test_email_at'] = time();
    try {
        send_test_email($user);
    } catch (RuntimeException $ex) {
        json_error("Couldn't send the test email: " . $ex->getMessage(), 502);
    }
    json_response(['message' => "Test email sent to {$user['email']}."]);
}

json_error('Unknown request. Use GET, or POST ?action=profile, password, email_alerts or test_email.', 404);
