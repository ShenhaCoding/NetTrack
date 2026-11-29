<?php
// Scan network on the Devices page. Administrators only.
//
//   GET  scan.php                               -> {network}   (a suggested network)
//   POST scan.php  {network: "192.168.1.0/24"}  -> {found: [{ip, by, device}], checked, seconds}
//
// A /24 network (254 addresses) takes about 30 seconds (how patient it is: SCAN_* in src/scan.php).

require __DIR__ . '/../src/bootstrap.php';
require_admin();
session_write_close(); // the scan takes a while: don't make other requests wait

if (request_method() === 'GET') {
    json_response(['network' => suggested_network()]);
}

if (request_method() === 'POST') {
    $network = trim(text_input(request_data(), 'network'));
    $hosts = network_hosts($network);
    if ($hosts === null) {
        json_error('Please fix the highlighted field.', 422, [
            'network' => 'Enter a private network like 192.168.1.0/24 (from /24 to /30).',
        ]);
    }

    set_time_limit(120);
    $started = microtime(true);
    $found = scan_network($hosts);
    json_response([
        'found'   => $found,
        'checked' => count($hosts),
        'seconds' => round(microtime(true) - $started, 1),
    ]);
}

json_error('Use GET or POST.', 405);
