<?php
// User accounts for Settings -> Users (see backend/api/users.php).
// There is always at least one Administrator, so nobody gets locked out.

function list_users(): array
{
    return db()->query('SELECT id, username, email, role, created_at FROM users ORDER BY username')->fetchAll();
}

function find_user(int $id): ?array
{
    $stmt = db()->prepare('SELECT id, username, email, role, created_at FROM users WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function is_last_administrator(array $user): bool
{
    $admins = (int) db()->query("SELECT COUNT(*) FROM users WHERE role = 'Administrator'")->fetchColumn();
    return is_admin($user) && $admins <= 1;
}

// Check the Add/Edit account form ($existing = null when adding). Returns [$data, $errors].
// When editing, an empty password keeps the old one.
function validate_user(array $input, ?array $existing): array
{
    [$data, $errors] = validate_profile($input, (int) ($existing['id'] ?? 0)); // checks username and email
    $data['role'] = text_input($input, 'role');
    $data['password'] = text_input($input, 'password');

    if (!in_array($data['role'], ROLES, true)) {
        $errors['role'] = 'Choose a role.';
    } elseif ($existing && $data['role'] !== 'Administrator' && is_last_administrator($existing)) {
        $errors['role'] = 'NetTrack needs at least one Administrator. Make another account an Administrator first.';
    }

    if (!$existing || $data['password'] !== '') {
        if (strlen($data['password']) < 8) {
            $errors['password'] = 'Use at least 8 characters.';
        } elseif ($data['password'] !== text_input($input, 'confirm_password')) {
            $errors['confirm_password'] = 'The passwords do not match.';
        }
    }

    return [$data, $errors];
}

// Add an account (no $id) or update one. Returns its id.
// A new password for someone else's account also signs them out, so only the new password works.
function save_user(array $data, ?int $id = null, bool $signOut = true): int
{
    $hash = $data['password'] === '' ? null : password_hash($data['password'], PASSWORD_DEFAULT);

    if ($id) {
        // COALESCE: no new password = keep the old one
        db()->prepare('UPDATE users SET username = ?, email = ?, role = ?, password_hash = COALESCE(?, password_hash) WHERE id = ?')
            ->execute([$data['username'], $data['email'], $data['role'], $hash, $id]);
        if ($hash !== null && $signOut) {
            db()->prepare('UPDATE users SET session_token = NULL WHERE id = ?')->execute([$id]);
        }
        return $id;
    }

    db()->prepare('INSERT INTO users (username, email, role, password_hash) VALUES (?, ?, ?, ?)')
        ->execute([$data['username'], $data['email'], $data['role'], $hash]);
    return (int) db()->lastInsertId();
}

function delete_user(int $id): void
{
    db()->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
}

// One row of the Users tab. $me = the signed-in administrator.
function account_to_array(array $user, array $me): array
{
    return user_to_array($user) + [
        'added'  => date('M j, Y', strtotime($user['created_at'])),
        'is_you' => (int) $user['id'] === (int) $me['id'],
    ];
}
