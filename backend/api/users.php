<?php
// Settings -> Users: the accounts that can sign in to NetTrack. Administrators only.
//
//   GET    users.php                 -> {users}
//   POST   users.php        {username, email, role, password, confirm_password} -> {user, message}
//   PUT    users.php?id=5   the same; an empty password keeps the current one  -> {user, message}
//   DELETE users.php?id=5                                                       -> {message, signed_out}
//
// The last Administrator can't be deleted or made a Viewer (409 / 422).
// Deleting your own account (while another Administrator exists) signs you out.

require __DIR__ . '/../src/bootstrap.php';
$me = require_admin();

$id = isset($_GET['id']) ? (int) $_GET['id'] : null;

// The account from ?id=, or a 404 answer when it doesn't exist (any more).
function user_from_query(?int $id): array
{
    $user = $id ? find_user($id) : null;
    if (!$user) {
        json_error('That account no longer exists.', 404);
    }
    return $user;
}

// Add an account ($user = null) or update $user from the JSON the form sent.
function save_user_from_request(array $me, ?array $user): never
{
    [$data, $errors] = validate_user(request_data(), $user);
    if ($errors) {
        json_error('Please fix the highlighted fields.', 422, $errors);
    }

    $savedId = save_user($data, $user ? (int) $user['id'] : null);
    log_activity($me['id'], $user ? 'updated' : 'added', "Account {$data['username']} " . ($user ? 'updated' : 'added'));

    json_response([
        'user'    => account_to_array(find_user($savedId), $me),
        'message' => "{$data['username']} saved.",
    ], $user ? 200 : 201);
}

switch (request_method()) {
    case 'GET':
        json_response(['users' => array_map(fn($user) => account_to_array($user, $me), list_users())]);

    case 'POST':
        save_user_from_request($me, null);

    case 'PUT':
        save_user_from_request($me, user_from_query($id));

    case 'DELETE':
        $user = user_from_query($id);
        if (is_last_administrator($user)) {
            json_error("{$user['username']} is the only Administrator, so this account can't be deleted. Make another account an Administrator first.", 409);
        }
        $yourself = (int) $user['id'] === (int) $me['id'];

        log_activity($me['id'], 'deleted', "Account {$user['username']} deleted");
        delete_user((int) $user['id']);
        if ($yourself) {
            logout();
        }
        json_response(['message' => "{$user['username']} was deleted.", 'signed_out' => $yourself]);
}

json_error('Use GET, POST, PUT or DELETE.', 405);
