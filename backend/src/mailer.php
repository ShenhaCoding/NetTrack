<?php
// Sends an email through an SMTP server (config 'email'): Mailpit while testing, or e.g. Gmail.
// A small SMTP client, so NetTrack needs no extra library. Throws RuntimeException with a clear
// message when sending fails (wrong server, password, ...).

function send_email(string $to, string $subject, string $body): void
{
    $c = config('email');
    $to = str_replace(["\r", "\n"], '', $to); // no extra mail headers can sneak in
    $subject = str_replace(["\r", "\n"], ' ', $subject);

    $address = ($c['secure'] === 'ssl' ? 'ssl' : 'tcp') . "://{$c['host']}:{$c['port']}";
    $smtp = @stream_socket_client($address, $errno, $error, 10);
    if (!$smtp) {
        throw new RuntimeException("Can't reach the email server {$c['host']}:{$c['port']} ($error).");
    }
    stream_set_timeout($smtp, 15);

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

        $headers = [
            "From: NetTrack <{$c['from']}>",
            "To: <$to>",
            'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
            'Date: ' . date(DATE_RFC2822),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@nettrack>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
        ];
        // Lines starting with "." get an extra "." (the server removes it again)
        $text = preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $body));
        smtp_say($smtp, implode("\r\n", $headers) . "\r\n\r\n" . str_replace("\n", "\r\n", $text) . "\r\n.", [250]);
        smtp_say($smtp, 'QUIT', [221]);
    } finally {
        fclose($smtp);
    }
}

// Send one line and check the server's answer code.
function smtp_say($smtp, string $line, array $codes, ?string $message = null): void
{
    fwrite($smtp, $line . "\r\n");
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
