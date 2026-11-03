<?php
// Signing in and out, and the signed-in user's account.
//
// Login protection (the numbers are 'login' in backend/config/config.php):
//   - 5 wrong passwords within 15 minutes lock that account's login for 15 minutes
//   - after 30 minutes without clicks or typing, the user is signed out
//
// Roles: an Administrator can do everything; a Viewer can only look (require_admin()).

const ROLES = ['Administrator', 'Viewer']; // keep in step with frontend/src/validation/account.js

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['user_id']) && !signed_out_for_inactivity()) {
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
        $minutes = (int) config('login')['idle_minutes'];
        json_error(signed_out_for_inactivity()
            ? "You were signed out after $minutes minute" . ($minutes === 1 ? '' : 's') . ' without activity. Please sign in again.'
            : 'Please sign in again.', 401);
    }
    return $user;
}

// For changes only Administrators may make (devices and accounts). Viewers get 403.
function require_admin(): array
{
    $user = require_user();
    if (!is_admin($user)) {
        json_error('Only administrators can do that. Your account can only view NetTrack.', 403);
    }
    return $user;
}

function is_admin(array $user): bool
{
    return $user['role'] === 'Administrator';
}

// True when this request found the session unused for too long, and signed the user out.
// The 30-second refreshes are sent as background requests (is_background_request()), which
// don't count as activity, so a page left open doesn't keep someone signed in forever.
function signed_out_for_inactivity(): bool
{
    static $signedOut = null;
    if ($signedOut === null) {
        $signedOut = false;
        if (!empty($_SESSION['user_id'])) {
            $idle = time() - ($_SESSION['last_active'] ?? time());
            if ($idle > (int) config('login')['idle_minutes'] * 60) {
                logout();
                $signedOut = true;
            } elseif (!is_background_request()) {
                $_SESSION['last_active'] = time();
            }
        }
    }
    return $signedOut;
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
        'is_admin' => is_admin($user),
    ];
}

// Checks the password and signs in. Locking is done by the caller (login_locked_minutes()).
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
    $_SESSION['last_active'] = time();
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

// ---- Too many wrong passwords ----
// They're counted per account (whichever of its username or email was typed), or per typed
// text when no account matches, so the answer never tells whether an account exists.

// The name wrong passwords are counted under.
function login_key(string $login): string
{
    $stmt = db()->prepare('SELECT username FROM users WHERE username = ? OR email = ?');
    $stmt->execute([$login, $login]);
    return substr(strtolower((string) ($stmt->fetchColumn() ?: $login)), 0, 120);
}

// Wrong passwords for $key in the last lock_minutes: ['tries' => 3, 'newest' => '2026-11-04 10:12:00'].
function recent_wrong_passwords(string $key): array
{
    $minutes = (int) config('login')['lock_minutes'];
    $stmt = db()->prepare("SELECT COUNT(*) AS tries, MAX(attempted_at) AS newest FROM login_attempts
                           WHERE login = ? AND attempted_at > NOW() - INTERVAL $minutes MINUTE");
    $stmt->execute([$key]);
    return $stmt->fetch();
}

// Minutes until $key may try again, or 0 when its login isn't locked.
function login_locked_minutes(string $key): int
{
    ['max_tries' => $max, 'lock_minutes' => $lock] = config('login');
    ['tries' => $tries, 'newest' => $newest] = recent_wrong_passwords($key);
    if ((int) $tries < $max) {
        return 0;
    }
    // Locked until the newest wrong password is lock_minutes old
    return max(1, (int) ceil((strtotime($newest) + $lock * 60 - time()) / 60));
}

// Saves a wrong password. Returns how many tries are left before the login locks.
function record_wrong_password(string $key): int
{
    db()->prepare('INSERT INTO login_attempts (login) VALUES (?)')->execute([$key]);
    db()->exec('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY'); // not needed any more
    return max(0, (int) config('login')['max_tries'] - (int) recent_wrong_passwords($key)['tries']);
}

// After a successful login the count starts again.
function clear_wrong_passwords(string $key): void
{
    db()->prepare('DELETE FROM login_attempts WHERE login = ?')->execute([$key]);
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
    } elseif (password_verify($new, $hash)) {
        $errors['new_password'] = 'Choose a password different from your current one.';
    } elseif ($new !== text_input($input, 'confirm_password')) {
        $errors['confirm_password'] = 'The new passwords do not match.';
    }

    if (!$errors) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);
    }
    return $errors;
}
