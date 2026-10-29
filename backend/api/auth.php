<?php
// Signing in and out (see frontend/src/auth/session.js).
//
//   GET  auth.php                -> {user}, or 401 when nobody is signed in
//   POST auth.php?action=login   {login, password} -> {user}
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

    if (!attempt_login($login, $password)) {
        json_error('Incorrect username or password.', 401);
    }
    json_response(['user' => user_to_array(current_user())]);
}

if (request_method() === 'POST' && $action === 'logout') {
    logout();
    json_response(['message' => 'You have been logged out.']);
}

json_error('Unknown request. Use GET, POST ?action=login or POST ?action=logout.', 404);
