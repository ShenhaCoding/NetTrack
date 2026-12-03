<?php
// Signing in and out, roles, and changing your own account.
//
// Login protection (the numbers are 'login' in backend/config/config.php):
//   - 5 wrong passwords in 15 minutes lock that account for 15 minutes
//   - 30 minutes without clicks or typing signs you out
//   - one sign-in per account: signing in on another browser or device signs the older one out
//
// Roles: an Administrator can do everything; a Viewer can only look.

const ROLES = ['Administrator', 'Viewer']; // same list as frontend/src/validation/account.js

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['user_id']) && !signed_out_for_inactivity() && !sign_in_replaced()) {
            $stmt = db()->prepare('SELECT id, username, email, role FROM users WHERE id = ?');
            $stmt->execute([$_SESSION['user_id']]);
            $user = $stmt->fetch() ?: null;
        }
    }
    return $user;
}

// Use at the top of every API file that needs a signed-in user.
// Nobody signed in = 401, and the page goes to the login page.
function require_user(): array
{
    $user = current_user();
    if (!$user) {
        $minutes = (int) config('login')['idle_minutes'];
        json_error(match (true) {
            signed_out_for_inactivity() => "You were signed out after $minutes minute" . ($minutes === 1 ? '' : 's') . ' without activity. Please sign in again.',
            sign_in_replaced() === 'elsewhere' => 'You were signed out because your account signed in on another browser or device. Only one sign-in per account works at a time.',
            default => 'Please sign in again.',
        }, 401);
    }
    return $user;
}

// For changes only Administrators can make. Viewers get 403.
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

// True when the session was unused for too long (the user is then signed out).
// Background refreshes don't count as activity, so an open page alone
// doesn't keep someone signed in.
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

// One sign-in per account: users.session_token is the account's newest sign-in, and this
// browser stays signed in only while it has that token. Returns why it was signed out:
//   'elsewhere' = the account signed in on another browser or device since
//   'ended'     = no sign-in is in use (an administrator set a new password, or this sign-in
//                 is from before this rule)
//   null        = still signed in
function sign_in_replaced(): ?string
{
    static $reason = false;
    if ($reason === false) {
        $reason = null;
        if (!empty($_SESSION['user_id'])) {
            $stmt = db()->prepare('SELECT session_token FROM users WHERE id = ?');
            $stmt->execute([$_SESSION['user_id']]);
            $newest = $stmt->fetchColumn(); // false = the account was deleted (current_user handles that)
            $mine = (string) ($_SESSION['session_token'] ?? '');
            if ($newest !== false && ($mine === '' || !hash_equals((string) $newest, $mine))) {
                $reason = $newest !== null && $mine !== '' ? 'elsewhere' : 'ended';
                logout();
            }
        }
    }
    return $reason;
}

function display_name(array $user): string
{
    return ucfirst($user['username']);
}

// The user details the pages show (header, account popup, Settings).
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

// Check the password and sign in. The caller handles the lock.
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

    // This is now the account's only sign-in: any other browser signed in as it is signed out
    $_SESSION['session_token'] = bin2hex(random_bytes(32));
    db()->prepare('UPDATE users SET session_token = ? WHERE id = ?')->execute([$_SESSION['session_token'], $row['id']]);
    return true;
}

function logout(): void
{
    // Signing out of the newest sign-in leaves the account signed in nowhere.
    // (An older, already replaced sign-in doesn't touch the newer one.)
    if (!empty($_SESSION['user_id']) && !empty($_SESSION['session_token'])) {
        db()->prepare('UPDATE users SET session_token = NULL WHERE id = ? AND session_token = ?')
            ->execute([$_SESSION['user_id'], $_SESSION['session_token']]);
    }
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
// Counted per account (username or email), or per typed text if no account matches,
// so the message never shows whether an account exists.

// The name wrong passwords are counted under.
function login_key(string $login): string
{
    $stmt = db()->prepare('SELECT username FROM users WHERE username = ? OR email = ?');
    $stmt->execute([$login, $login]);
    return substr(strtolower((string) ($stmt->fetchColumn() ?: $login)), 0, 120);
}

// Wrong passwords for $key in the last lock_minutes: how many, and the newest time.
function recent_wrong_passwords(string $key): array
{
    $minutes = (int) config('login')['lock_minutes'];
    $stmt = db()->prepare("SELECT COUNT(*) AS tries, MAX(attempted_at) AS newest FROM login_attempts
                           WHERE login = ? AND attempted_at > NOW() - INTERVAL $minutes MINUTE");
    $stmt->execute([$key]);
    return $stmt->fetch();
}

// Minutes until $key can try again (0 = not locked).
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

// Save a wrong password. Returns the tries left before the lock.
function record_wrong_password(string $key): int
{
    db()->prepare('INSERT INTO login_attempts (login) VALUES (?)')->execute([$key]);
    db()->exec('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY'); // old ones aren't needed
    return max(0, (int) config('login')['max_tries'] - (int) recent_wrong_passwords($key)['tries']);
}

// A good login starts the count again.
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

// Returns the errors; no errors means the password was changed.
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
        set_password($userId, $new);
    }
    return $errors;
}

function set_password(int $userId, string $password): void
{
    db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
        ->execute([password_hash($password, PASSWORD_DEFAULT), $userId]);
}
