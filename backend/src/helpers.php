<?php
// Small helper functions used everywhere.

function config(string $key)
{
    return $GLOBALS['config'][$key] ?? null;
}

// ---- JSON answers ----

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// An error the page can show. $errors holds a message per form field, e.g. ['name' => 'Enter a device name.'].
function json_error(string $message, int $status, array $errors = []): never
{
    json_response($errors ? ['error' => $message, 'errors' => $errors] : ['error' => $message], $status);
}

// ---- Requests ----

function request_method(): string
{
    return $_SERVER['REQUEST_METHOD'] ?? 'GET';
}

function is_json_request(): bool
{
    return str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json');
}

// The JSON the page sent, as an array.
function request_data(): array
{
    $body = file_get_contents('php://input');
    if ($body === '' || $body === false) {
        return [];
    }
    $data = json_decode($body, true);
    if (!is_array($data)) {
        json_error('The data sent is not valid JSON.', 400);
    }
    return $data;
}

// One text value from request_data(). Anything that isn't text (a list, an object) counts as empty.
function text_input(array $input, string $key): string
{
    $value = $input[$key] ?? '';
    return is_scalar($value) ? (string) $value : '';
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
