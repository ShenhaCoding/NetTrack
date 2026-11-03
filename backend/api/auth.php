<?php
// Signing in and out (see frontend/src/auth/session.js).
//
//   GET  auth.php                -> {user}, or 401 when nobody is signed in
//   POST auth.php?action=login   {login, password} -> {user}, 401 for a wrong password,
//                                429 while the login is locked after too many wrong passwords
//   POST auth.php?action=logout  -> {message}

require __DIR__ . '/../src/bootstrap.php';

$action = $_GET['action'] ?? '';

if (request_method() === 'GET') {
    json_response(['user' => user_to_array(require_user())]);
}

if (request_method() === 'POST' && $action === 'login') {
    $input = request_data();
    $login = trim(text_input($input, 'login'));
    $password = text_input($input, 'password');

    $errors = [];
    if ($login === '') {
        $errors['login'] = 'Enter your username or email.';
    }
    if ($password === '') {
        $errors['password'] = 'Enter your password.';
    }
    if ($errors) {
        json_error('Enter your username or email and your password.', 422, $errors);
    }

    $key = login_key($login);
    $lockedFor = login_locked_minutes($key);
    if ($lockedFor) {
        json_error("Too many wrong passwords. Try again in $lockedFor minute" . ($lockedFor > 1 ? 's' : '') . '.', 429);
    }

    if (!attempt_login($login, $password)) {
        $left = record_wrong_password($key);
        $message = 'Incorrect username or password.';
        if ($left === 0) {
            $message .= ' The login is now locked for ' . config('login')['lock_minutes'] . ' minutes.';
        } elseif ($left <= 2) {
            $message .= " $left " . ($left === 1 ? 'try' : 'tries') . ' left before the login is locked.';
        }
        json_error($message, 401);
    }
    clear_wrong_passwords($key);
    json_response(['user' => user_to_array(current_user())]);
}

if (request_method() === 'POST' && $action === 'logout') {
    logout();
    json_response(['message' => 'You have been logged out.']);
}

json_error('Unknown request. Use GET, POST ?action=login or POST ?action=logout.', 404);
