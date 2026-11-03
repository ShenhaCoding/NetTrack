<?php
// Live numbers for the Dashboard and Devices pages (asked every 30 seconds).
// It only reads saved statuses; the monitor container does the pinging.
//
//   status.php          -> {counts, activity, devices: []}
//   status.php?ids=1,2  -> also the status of devices 1 and 2, for the table

require __DIR__ . '/../src/bootstrap.php';

require_user();
session_write_close(); // the session isn't changed, so other requests don't wait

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
