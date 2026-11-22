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

// An error the page can show. $errors = a message per form field.
function json_error(string $message, int $status, array $errors = []): never
{
    json_response($errors ? ['error' => $message, 'errors' => $errors] : ['error' => $message], $status);
}

// ---- Requests ----

// Automatic 30-second refreshes send "X-NetTrack-Background: 1" (see frontend/src/services/api.js).
// They don't count as activity for the idle sign-out.
function is_background_request(): bool
{
    return ($_SERVER['HTTP_X_NETTRACK_BACKGROUND'] ?? '') === '1';
}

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

// True when NetTrack is opened over https (app_url in the config), as on a server.
function uses_https(): bool
{
    return str_starts_with(strtolower((string) config('app_url')), 'https://');
}

// One text value from request_data(). Lists and objects count as empty.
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

// A point in time: "Today, 2:14 PM", "Yesterday, 9:05 AM" or "Oct 26, 2:14 PM".
function when_label(int $timestamp): string
{
    $day = match (date('Y-m-d', $timestamp)) {
        date('Y-m-d') => 'Today',
        date('Y-m-d', strtotime('-1 day')) => 'Yesterday',
        default => date(date('Y', $timestamp) === date('Y') ? 'M j' : 'M j, Y', $timestamp),
    };
    return $day . ', ' . date('g:i A', $timestamp);
}

// How long something lasted: "less than a minute", "25 mins", "3 hrs 12 mins", "2 days 4 hrs".
function duration_label(int $seconds): string
{
    if ($seconds < 60) {
        return 'less than a minute';
    }
    $days = intdiv($seconds, 86400);
    $hours = intdiv($seconds % 86400, 3600);
    $minutes = intdiv($seconds % 3600, 60);
    // The two biggest units: "2 days 4 hrs", "3 hrs 12 mins"
    $parts = $days ? [[$days, 'day'], [$hours, 'hr']] : [[$hours, 'hr'], [$minutes, 'min']];

    $labels = [];
    foreach ($parts as [$n, $unit]) {
        if ($n) {
            $labels[] = $n . ' ' . $unit . ($n > 1 ? 's' : '');
        }
    }
    return implode(' ', $labels);
}
