<?php
// Small helper functions used everywhere.

function config(string $key)
{
    return $GLOBALS['config'][$key] ?? null;
}

// Escape text before printing it in HTML (stops XSS attacks).
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// ---- Flash messages: shown once on the next page ----

function flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash'] = ['message' => $message, 'type' => $type];
}

function take_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

// ---- CSRF protection: every POST form must include csrf_field() ----

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    if (!hash_equals(csrf_token(), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(419);
        exit('Your session expired. Go back, refresh the page and try again.');
    }
}

// ---- Forms ----

function field_error(array $errors, string $field): string
{
    if (!isset($errors[$field])) {
        return '';
    }
    return '<p class="field-error" id="' . e($field) . '-error">' . e($errors[$field]) . '</p>';
}

function invalid_attrs(array $errors, string $field): string
{
    return isset($errors[$field]) ? ' aria-invalid="true" aria-describedby="' . e($field) . '-error"' : '';
}

// ---- Formatting ----

function time_ago(?string $datetime): string
{
    if (!$datetime) {
        return 'Never';
    }
    $timestamp = strtotime($datetime);
    $seconds = time() - $timestamp;
    if ($seconds < 60) {
        return 'Just now';
    }
    if ($seconds >= 7 * 86400) {
        return date('M j, Y', $timestamp);
    }
    foreach ([86400 => 'day', 3600 => 'hr', 60 => 'min'] as $size => $unit) {
        if ($seconds >= $size) {
            $n = intdiv($seconds, $size);
            return $n . ' ' . $unit . ($n > 1 ? 's' : '') . ' ago';
        }
    }
    return 'Just now';
}

function percent(int $part, int $total): string
{
    return $total ? round($part / $total * 100) . '%' : '0%';
}

// ---- Links ----

// The current page's URL query with some values changed, e.g. url_with(['page' => 2]).
function url_with(array $changes): string
{
    $query = array_filter(array_merge($_GET, $changes), fn($v) => $v !== null && $v !== '');
    return '?' . http_build_query($query);
}

// Page numbers to show under a table, with null where "…" goes.
function page_numbers(int $page, int $pages): array
{
    $wanted = array_unique([1, $page - 1, $page, $page + 1, $pages]);
    $wanted = array_filter($wanted, fn($n) => $n >= 1 && $n <= $pages);
    sort($wanted);

    $numbers = [];
    $previous = 0;
    foreach ($wanted as $n) {
        if ($n - $previous > 1) {
            $numbers[] = null;
        }
        $numbers[] = $n;
        $previous = $n;
    }
    return $numbers;
}
