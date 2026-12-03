<?php
// Sends an email through an SMTP server (config 'email'): Mailpit while testing, or e.g. Gmail.
// A small SMTP client, so NetTrack needs no extra library. Throws RuntimeException with a clear
// message when sending fails (wrong server, password, ...).

// Gmail takes at most 25 MB a message, and an attached file grows by a third when it's sent
const EMAIL_MAX_ATTACHMENTS_BYTES = 18 * 1024 * 1024;

// $files: files to attach, the name shown in the email => the file on disk
function send_email(string $to, string $subject, string $body, array $files = []): void
{
    $c = config('email');
    $to = str_replace(["\r", "\n"], '', $to); // no extra mail headers can sneak in
    $message = email_message($c['from'], $to, $subject, $body, $files);

    $address = ($c['secure'] === 'ssl' ? 'ssl' : 'tcp') . "://{$c['host']}:{$c['port']}";
    $smtp = @stream_socket_client($address, $errno, $error, 10);
    if (!$smtp) {
        throw new RuntimeException("Can't reach the email server {$c['host']}:{$c['port']} ($error).");
    }
    stream_set_timeout($smtp, $files ? 120 : 15); // a big attachment takes longer

    try {
        smtp_expect($smtp, [220]);
        smtp_say($smtp, 'EHLO nettrack', [250]);
        if ($c['secure'] === 'tls') {
            smtp_say($smtp, 'STARTTLS', [220]);
            if (!stream_socket_enable_crypto($smtp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('The secure connection (TLS) to the email server failed.');
            }
            smtp_say($smtp, 'EHLO nettrack', [250]);
        }
        if ($c['username'] !== '') {
            smtp_say($smtp, 'AUTH LOGIN', [334]);
            smtp_say($smtp, base64_encode($c['username']), [334]);
            smtp_say($smtp, base64_encode($c['password']), [235], 'The email server refused the username or password.');
        }
        smtp_say($smtp, "MAIL FROM:<{$c['from']}>", [250]);
        smtp_say($smtp, "RCPT TO:<$to>", [250, 251]);
        smtp_say($smtp, 'DATA', [354]);
        // Lines starting with "." get an extra "." (the server removes it again)
        smtp_say($smtp, preg_replace('/^\./m', '..', $message) . "\r\n.", [250]);
        smtp_say($smtp, 'QUIT', [221]);
    } finally {
        fclose($smtp);
    }
}

// The whole email (headers, text and attached files), with the \r\n line endings email uses.
function email_message(string $from, string $to, string $subject, string $body, array $files = []): string
{
    $oneLine = fn(string $text) => str_replace(["\r", "\n"], ' ', $text);
    $headers = [
        'From: NetTrack <' . $oneLine($from) . '>',
        'To: <' . $oneLine($to) . '>',
        'Subject: =?UTF-8?B?' . base64_encode($oneLine($subject)) . '?=',
        'Date: ' . date(DATE_RFC2822),
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@nettrack>',
        'MIME-Version: 1.0',
    ];
    $text = ['Content-Type: text/plain; charset=UTF-8', 'Content-Transfer-Encoding: 8bit'];
    $body = str_replace(["\r\n", "\r", "\n"], "\r\n", $body);

    if (!$files) {
        return implode("\r\n", [...$headers, ...$text]) . "\r\n\r\n" . $body;
    }

    $size = array_sum(array_map(fn($path) => is_file($path) ? filesize($path) : 0, $files));
    if ($size > EMAIL_MAX_ATTACHMENTS_BYTES) {
        throw new RuntimeException('The attached files are too big for one email (' . round($size / 1048576, 1)
            . ' MB; at most ' . EMAIL_MAX_ATTACHMENTS_BYTES / 1048576 . ' MB).');
    }

    // multipart/mixed: the text first, then each file, between "--boundary" lines
    $boundary = 'nettrack-' . bin2hex(random_bytes(12));
    $parts = [implode("\r\n", $text) . "\r\n\r\n" . $body];
    foreach ($files as $name => $path) {
        $content = @file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException("Can't read the file to attach: $path");
        }
        $name = str_replace(['"', '\\', "\r", "\n"], '', basename((string) $name)) ?: 'file';
        $parts[] = implode("\r\n", [
            'Content-Type: ' . email_file_type($name) . "; name=\"$name\"",
            "Content-Disposition: attachment; filename=\"$name\"",
            'Content-Transfer-Encoding: base64',
        ]) . "\r\n\r\n" . rtrim(chunk_split(base64_encode($content), 76, "\r\n"));
    }

    return implode("\r\n", [...$headers, "Content-Type: multipart/mixed; boundary=\"$boundary\""]) . "\r\n\r\n"
        . "--$boundary\r\n" . implode("\r\n--$boundary\r\n", $parts) . "\r\n--$boundary--";
}

function email_file_type(string $name): string
{
    return match (strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
        'gz'    => 'application/gzip',
        'sql'   => 'application/sql',
        'csv'   => 'text/csv',
        'xlsx'  => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        default => 'application/octet-stream',
    };
}

// Send one line (or a whole email) and check the server's answer code.
function smtp_say($smtp, string $line, array $codes, ?string $message = null): void
{
    $data = $line . "\r\n";
    // A network connection can take a big text in pieces: keep writing until all of it is sent
    while ($data !== '') {
        $written = @fwrite($smtp, $data);
        if ($written === false || $written === 0) {
            throw new RuntimeException('The connection to the email server broke off while sending.');
        }
        $data = substr($data, $written);
    }
    smtp_expect($smtp, $codes, $message);
}

// Read the server's answer (it can be several lines) and check its code, e.g. 250 = OK.
function smtp_expect($smtp, array $codes, ?string $message = null): void
{
    $reply = '';
    while (($line = fgets($smtp, 1024)) !== false) {
        $reply .= $line;
        if (($line[3] ?? ' ') === ' ') {
            break; // "250 OK" is the last line, "250-..." means more lines follow
        }
    }
    if (!in_array((int) substr($reply, 0, 3), $codes, true)) {
        $said = trim(preg_replace('/\s+/', ' ', $reply)) ?: 'nothing (timed out)'; // one line
        throw new RuntimeException($message ?? "The email server said: $said");
    }
}
