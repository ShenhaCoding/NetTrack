<?php
// Settings -> Accounts: the signed-in user's profile and password.
//
//   POST account.php?action=profile   {username, email}                                -> {user, message}
//   POST account.php?action=password  {current_password, new_password, confirm_password} -> {message}
//
// Mistakes come back as 422 with a message for each field.

require __DIR__ . '/../src/bootstrap.php';
$user = require_user();

$action = $_GET['action'] ?? '';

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

json_error('Unknown request. Use POST ?action=profile or POST ?action=password.', 404);
