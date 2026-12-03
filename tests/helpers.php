<?php
// What the test files use: test(), the checks, a Browser that talks to the API, and test data.
// tests/run.php loads this file.

const TEST_SERVER = 'http://127.0.0.1:8099'; // the web server tests/run.php starts
const TEST_PASSWORD = 'test-pass-123';        // the password of the accounts the tests add

// ---- Writing a test ----

// Add a test. It fails when one of its checks fails (or anything throws).
function test(string $name, callable $run): void
{
    $GLOBALS['TESTS'][$name] = $run;
}

final class TestFailed extends Exception
{
}

// Fails the test when $ok is false. $what says what was expected.
function check(bool $ok, string $what): void
{
    if (!$ok) {
        throw new TestFailed($what);
    }
}

// Fails the test when $actual isn't exactly $expected (same value and type).
function same(mixed $expected, mixed $actual, string $what = ''): void
{
    if ($expected !== $actual) {
        throw new TestFailed(($what ? "$what: " : '') . 'expected ' . show($expected) . ', got ' . show($actual));
    }
}

// Fails the test when $text doesn't have $part in it.
function contains(string $part, string $text, string $what = ''): void
{
    if (!str_contains($text, $part)) {
        throw new TestFailed(($what ? "$what: " : '') . 'expected ' . show($text) . ' to contain ' . show($part));
    }
}

// Fails the test when the API answered with another status code (shows the answer, to see why).
function expect_status(int $expected, Response $response, string $what = ''): void
{
    if ($response->status !== $expected) {
        throw new TestFailed(($what ? "$what: " : '') . "expected status $expected, got {$response->status}: "
            . substr($response->body, 0, 400));
    }
}

// A value as short readable text, for the failure messages.
function show(mixed $value): string
{
    $text = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: var_export($value, true);
    return strlen($text) > 300 ? substr($text, 0, 300) . '...' : $text;
}

// ---- Talking to the API ----

// One answer from the API.
final class Response
{
    public readonly array $data; // the JSON answer as an array ([] when it isn't JSON)

    public function __construct(
        public readonly int $status,
        public readonly array $headers, // lower-case name => value
        public readonly string $body,
    ) {
        $data = json_decode($body, true);
        $this->data = is_array($data) ? $data : [];
    }
}

// Sends requests to the API the way the pages do. It keeps the session cookie like a browser,
// so after signing in, the next requests are signed in too. Paths start in backend/api.
final class Browser
{
    private array $cookies = [];

    public function get(string $path): Response
    {
        return $this->send('GET', $path);
    }

    public function post(string $path, array $data = []): Response
    {
        return $this->send('POST', $path, json_encode($data));
    }

    public function put(string $path, array $data = []): Response
    {
        return $this->send('PUT', $path, json_encode($data));
    }

    public function delete(string $path): Response
    {
        return $this->send('DELETE', $path, '');
    }

    // $type is only changed by the test that checks other content types are refused.
    public function send(string $method, string $path, ?string $body = null, string $type = 'application/json'): Response
    {
        $headers = $method === 'GET' ? [] : ["Content-Type: $type"];
        if ($this->cookies) {
            $headers[] = 'Cookie: ' . implode('; ', array_map(fn($name, $value) => "$name=$value", array_keys($this->cookies), $this->cookies));
        }
        $context = stream_context_create(['http' => [
            'method'        => $method,
            'header'        => $headers,
            'content'       => $body ?? '',
            'ignore_errors' => true, // read 4xx and 5xx answers too
            'timeout'       => 30,
        ]]);

        $text = @file_get_contents(TEST_SERVER . '/backend/api/' . $path, false, $context);
        if ($text === false) {
            throw new RuntimeException("The test server didn't answer $method $path.");
        }

        $status = 0;
        $answerHeaders = [];
        foreach ($http_response_header as $line) {
            if (preg_match('~^HTTP/\S+ (\d{3})~', $line, $m)) {
                $status = (int) $m[1];
                continue;
            }
            [$name, $value] = array_map('trim', explode(':', $line, 2)) + [1 => ''];
            $name = strtolower($name);
            if ($name === 'set-cookie') {
                $this->keepCookie($value);
            }
            $answerHeaders[$name] = $value;
        }
        $response = new Response($status, $answerHeaders, $text);
        if ($status === 200 && str_starts_with($path, 'auth.php?action=login')) {
            newest_sign_in($response->data['user']['username'], $this);
        }
        return $response;
    }

    // Remember a cookie the server set, or forget it when the server deleted it (sign out).
    private function keepCookie(string $header): void
    {
        [$pair] = explode(';', $header, 2);
        [$name, $value] = explode('=', $pair, 2) + [1 => ''];
        $expired = preg_match('/expires=([^;]+)/i', $header, $m) && strtotime($m[1]) < time();
        if ($value === '' || $value === 'deleted' || $expired) {
            unset($this->cookies[$name]);
        } else {
            $this->cookies[$name] = $value;
        }
    }
}

// ---- Test data ----

// Signed in as the administrator from schema.sql (admin / admin123). Signs in once, and again
// only when a test signed in as admin somewhere else (one sign-in per account signed this one out).
function admin(): Browser
{
    static $browser = null;
    if (!$browser || newest_sign_in('admin') !== $browser) {
        $browser = signed_in('admin', 'admin123');
    }
    return $browser;
}

// Signed in as a Viewer (the account is added the first time).
function viewer(): Browser
{
    static $browser = null;
    if (!$browser) {
        add_account(['username' => 'viewer', 'role' => 'Viewer']);
    }
    if (!$browser || newest_sign_in('viewer') !== $browser) {
        $browser = signed_in('viewer', TEST_PASSWORD);
    }
    return $browser;
}

// The Browser that signed in as $username last (only that one is still signed in), or null.
// Browser::send() keeps track.
function newest_sign_in(string $username, ?Browser $set = null): ?Browser
{
    static $newest = [];
    if ($set) {
        $newest[$username] = $set;
    }
    return $newest[$username] ?? null;
}

// A new Browser signed in as $login.
function signed_in(string $login, string $password = TEST_PASSWORD): Browser
{
    $browser = new Browser();
    expect_status(200, $browser->post('auth.php?action=login', ['login' => $login, 'password' => $password]), "sign in as $login");
    return $browser;
}

// Add an account (as admin). Returns it as the API sends it.
function add_account(array $fields = []): array
{
    $username = $fields['username'] ?? unique_name('user');
    $response = admin()->post('users.php', $fields + [
        'username'         => $username,
        'email'            => "$username@test.local",
        'role'             => 'Viewer',
        'password'         => TEST_PASSWORD,
        'confirm_password' => TEST_PASSWORD,
    ]);
    expect_status(201, $response, 'add an account');
    return $response->data['user'];
}

// Add a device (as admin): a manual, Online router unless $fields says otherwise. Returns it.
function add_device(array $fields = []): array
{
    $response = admin()->post('devices.php', $fields + [
        'name'       => unique_name('Test device '),
        'type'       => 'Router',
        'ip_address' => unique_ip(),
        'location'   => 'Test lab',
        'status'     => 'online',
    ]);
    expect_status(201, $response, 'add a device');
    return $response->data['device'];
}

// Run a PHP script from backend/scripts the way you would in a terminal, with $input typed in.
// Returns ['exit' => code, 'output' => what it printed, 'errors' => what it printed as errors].
function run_php_script(string $script, array $arguments = [], string $input = ''): array
{
    $process = proc_open([PHP_BINARY, $script, ...$arguments], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes, dirname(__DIR__));
    fwrite($pipes[0], $input);
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return ['exit' => proc_close($process), 'output' => $output, 'errors' => $errors];
}

// "user1", "user2", ... so tests never pick a name that's already taken.
function unique_name(string $prefix): string
{
    static $n = 0;
    return $prefix . ++$n;
}

// 10.99.0.1, 10.99.0.2, ... so tests never pick an IP address that's already taken.
function unique_ip(): string
{
    static $n = 0;
    $n++;
    return '10.99.' . intdiv($n, 250) . '.' . ($n % 250 + 1);
}

// The files inside a zip, like an .xlsx file: ['name' => contents]. Each file must unpack
// to its saved size and checksum, as Excel checks it.
function unzip(string $zip): array
{
    $files = [];
    $at = 0;
    while (substr($zip, $at, 4) === "PK\x03\x04") {
        $h = unpack('vversion/vflags/vmethod/vtime/vdate/Vcrc/Vpacked/Vsize/vname/vextra', substr($zip, $at + 4, 26));
        $name = substr($zip, $at + 30, $h['name']);
        $data = substr($zip, $at + 30 + $h['name'] + $h['extra'], $h['packed']);
        $data = $h['method'] === 8 ? gzinflate($data) : $data;
        check($data !== false && strlen($data) === $h['size'] && crc32($data) === $h['crc'], "$name unpacks with the right size and checksum");
        $files[$name] = $data;
        $at += 30 + $h['name'] + $h['extra'] + $h['packed'];
    }
    check($files !== [], 'the file is a zip');
    return $files;
}

// ---- Used by tests/run.php ----

// Empty the test database and fill it from schema.sql, then run the migrations twice
// (each one must be safe to run again).
function fresh_database(): void
{
    $c = config('db');
    try {
        $server = new PDO("mysql:host={$c['host']};port={$c['port']};charset=utf8mb4", $c['user'], $c['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    } catch (PDOException $ex) {
        fwrite(STDERR, "Can't reach the database: {$ex->getMessage()}\nIs NetTrack running? (docker compose up -d)\n");
        exit(1);
    }
    $server->exec("DROP DATABASE IF EXISTS `{$c['name']}`");
    $server->exec("CREATE DATABASE `{$c['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

    // schema.sql picks the real database ("USE nettrack"), so those lines are left out
    $schema = file_get_contents(dirname(BACKEND) . '/databased/schema/schema.sql');
    run_sql(preg_replace('/^(CREATE DATABASE|USE) .*$/m', '', $schema));
    run_migrations(migration_files());
    run_migrations(migration_files());
}

function server_log(): string
{
    return sys_get_temp_dir() . '/nettrack-test-server.log';
}

// Start PHP's own web server with the project folder, and wait until it answers.
function start_server(): void
{
    @unlink(server_log());
    $output = ['file', server_log(), 'a'];
    $GLOBALS['test_server'] = proc_open(
        [PHP_BINARY, '-S', '127.0.0.1:8099', '-t', dirname(__DIR__)],
        [0 => ['file', '/dev/null', 'r'], 1 => $output, 2 => $output],
        $pipes
    );
    for ($i = 0; $i < 50; $i++) {
        $socket = @fsockopen('127.0.0.1', 8099, $errno, $error, 0.2);
        if ($socket) {
            fclose($socket);
            return;
        }
        usleep(100_000);
    }
    fwrite(STDERR, "The test web server didn't start:\n" . @file_get_contents(server_log()));
    exit(1);
}

function stop_server(): void
{
    proc_terminate($GLOBALS['test_server']);
    proc_close($GLOBALS['test_server']);
}

// The PHP errors the server logged (its lines about each request are left out).
function server_errors(): string
{
    $lines = file(server_log(), FILE_IGNORE_NEW_LINES) ?: [];
    $errors = array_filter($lines, fn($line) => !preg_match('/ (Accepted|Closing)$|\]: [A-Z]+ \/|Development Server|without sending a request/', $line));
    return implode(PHP_EOL, array_slice($errors, -30));
}

// What to print when a test fails.
function failure_text(Throwable $ex): string
{
    if ($ex instanceof TestFailed) {
        return $ex->getMessage();
    }
    return get_class($ex) . ': ' . $ex->getMessage() . ' (' . basename($ex->getFile()) . ':' . $ex->getLine() . ')';
}

// Green or red text in a terminal.
function colour(string $text, int $code): string
{
    return stream_isatty(STDOUT) ? "\e[{$code}m$text\e[0m" : $text;
}
