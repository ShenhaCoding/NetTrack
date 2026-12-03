<?php
// Gives an account a new password, from the command line. deploy/setup.sh uses it for the admin
// account of a new server; it also helps when someone forgot their password.
// The password isn't shown while you type it.
//
//   docker compose exec app php backend/scripts/set-password.php admin
//   (on the server, run it in the deploy folder)

if (PHP_SAPI !== 'cli') {
    exit('Run this file from the command line.');
}

require __DIR__ . '/../src/bootstrap.php';

$login = $argv[1] ?? '';
if ($login === '') {
    fail('Which account? For example: php backend/scripts/set-password.php admin');
}

$stmt = db()->prepare('SELECT id, username FROM users WHERE username = ? OR email = ?');
$stmt->execute([$login, $login]);
$user = $stmt->fetch();
if (!$user) {
    fail("There is no account called \"$login\".");
}

$password = read_password();
if (strlen($password) < 8) {
    fail('Use at least 8 characters. Nothing was changed.');
}

set_password((int) $user['id'], $password);
clear_wrong_passwords(login_key($user['username'])); // a locked login opens again
// Whoever is signed in as this account is signed out: from now on only the new password works
db()->prepare('UPDATE users SET session_token = NULL WHERE id = ?')->execute([$user['id']]);
echo "The password of {$user['username']} was changed." . PHP_EOL;

// Typed in (hidden, asked twice), or sent through a pipe (deploy/setup.sh).
function read_password(): string
{
    if (!stream_isatty(STDIN)) {
        return rtrim((string) fgets(STDIN), "\r\n");
    }
    $password = ask_hidden('New password: ');
    if (ask_hidden('Type it again: ') !== $password) {
        fail("The two passwords don't match. Nothing was changed.");
    }
    return $password;
}

function ask_hidden(string $question): string
{
    echo $question;
    shell_exec('stty -echo');
    $answer = rtrim((string) fgets(STDIN), "\r\n");
    shell_exec('stty echo');
    echo PHP_EOL;
    return $answer;
}

function fail(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}
