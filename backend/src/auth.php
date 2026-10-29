<?php
// Signing in and out, and the signed-in user's account.

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['user_id'])) {
            $stmt = db()->prepare('SELECT id, username, email, role FROM users WHERE id = ?');
            $stmt->execute([$_SESSION['user_id']]);
            $user = $stmt->fetch() ?: null;
        }
    }
    return $user;
}

// Put this at the top of every API file that needs a signed-in user.
// Answers 401 when nobody is signed in, and the page sends the browser to the login page.
function require_user(): array
{
    $user = current_user();
    if (!$user) {
        json_error('Please sign in again.', 401);
    }
    return $user;
}

function display_name(array $user): string
{
    return ucfirst($user['username']);
}

// The user details the pages show (sidebar chip, account popup, Settings).
function user_to_array(array $user): array
{
    return [
        'id'       => (int) $user['id'],
        'username' => $user['username'],
        'email'    => $user['email'],
        'role'     => $user['role'],
        'name'     => display_name($user),
        'initial'  => strtoupper($user['username'][0]),
    ];
}

function attempt_login(string $login, string $password): bool
{
    $stmt = db()->prepare('SELECT id, password_hash FROM users WHERE username = ? OR email = ?');
    $stmt->execute([$login, $login]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($password, $row['password_hash'])) {
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $row['id'];
    return true;
}

function logout(): void
{
    $_SESSION = [];
    $cookie = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 3600,
        'path'     => $cookie['path'],
        'domain'   => $cookie['domain'],
        'secure'   => $cookie['secure'],
        'httponly' => $cookie['httponly'],
        'samesite' => $cookie['samesite'],
    ]);
    session_destroy();
}

// ---- Account settings ----

function validate_profile(array $input, int $userId): array
{
    $data = [
        'username' => trim(text_input($input, 'username')),
        'email'    => trim(text_input($input, 'email')),
    ];
    $errors = [];

    if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $data['username'])) {
        $errors['username'] = 'Use 3–50 letters, numbers, dots, dashes or underscores.';
    } elseif (user_exists('username', $data['username'], $userId)) {
        $errors['username'] = 'That username is already taken.';
    }

    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address.';
    } elseif (user_exists('email', $data['email'], $userId)) {
        $errors['email'] = 'Another account already uses this email.';
    }

    return [$data, $errors];
}

function user_exists(string $column, string $value, int $exceptId): bool
{
    $column = $column === 'email' ? 'email' : 'username';
    $stmt = db()->prepare("SELECT 1 FROM users WHERE $column = ? AND id <> ?");
    $stmt->execute([$value, $exceptId]);
    return (bool) $stmt->fetchColumn();
}

function update_profile(int $userId, array $data): void
{
    db()->prepare('UPDATE users SET username = ?, email = ? WHERE id = ?')
        ->execute([$data['username'], $data['email'], $userId]);
}

// Returns a list of errors; an empty list means the password was changed.
function change_password(int $userId, array $input): array
{
    $stmt = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $hash = (string) $stmt->fetchColumn();

    $new = text_input($input, 'new_password');
    $errors = [];

    if (!password_verify(text_input($input, 'current_password'), $hash)) {
        $errors['current_password'] = 'Your current password is incorrect.';
    }
    if (strlen($new) < 8) {
        $errors['new_password'] = 'Use at least 8 characters.';
    } elseif ($new !== text_input($input, 'confirm_password')) {
        $errors['confirm_password'] = 'The new passwords do not match.';
    }

    if (!$errors) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);
    }
    return $errors;
}
