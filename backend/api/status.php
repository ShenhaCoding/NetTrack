<?php
// Called by the Dashboard and Devices pages every 30 seconds (see frontend/src/hooks/live-status.js).
// Pings the devices that are due for a check, then returns the latest numbers as JSON.
//
//   status.php          -> {counts, activity, devices: []}
//   status.php?ids=1,2  -> devices also holds devices 1 and 2, so the table can update their status
//   status.php?ping=0   -> skip the ping checks (fast, for the first look at a page)

require __DIR__ . '/../src/bootstrap.php';

require_user();
session_write_close(); // let other requests run while devices are being pinged

if (($_GET['ping'] ?? '1') !== '0') {
    set_time_limit(120);
    run_status_checks();
}

$devices = [];
$ids = array_slice(array_unique(array_filter(array_map('intval', explode(',', $_GET['ids'] ?? '')))), 0, 100);
if ($ids) {
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare("SELECT * FROM devices WHERE id IN ($marks)");
    $stmt->execute(array_values($ids));
    $devices = array_map('device_to_array', $stmt->fetchAll());
}

json_response([
    'counts'   => status_counts(),
    'activity' => recent_activity(6),
    'devices'  => $devices,
]);
