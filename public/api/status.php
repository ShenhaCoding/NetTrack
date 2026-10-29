<?php
// Called by the Dashboard and Devices pages every 30 seconds (see assets/js/live.js).
// Pings the devices that are due for a check, then returns the latest numbers as JSON.
//
//   api/status.php          -> counts + recent activity
//   api/status.php?ids=1,2  -> also the status of devices 1 and 2

require __DIR__ . '/../../app/bootstrap.php';

if (!current_user()) {
    json_response(['error' => 'Please sign in again.'], 401);
}
session_write_close(); // let other pages load while devices are being pinged
set_time_limit(120);

run_status_checks();

$devices = [];
$ids = array_filter(array_map('intval', explode(',', $_GET['ids'] ?? '')));
if ($ids) {
    $marks = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare("SELECT id, status, auto_check, last_checked_at FROM devices WHERE id IN ($marks)");
    $stmt->execute(array_values($ids));
    foreach ($stmt as $device) {
        $devices[$device['id']] = [
            'status'       => $device['status'],
            'label'        => DEVICE_STATUSES[$device['status']],
            'last_checked' => last_checked_label($device),
        ];
    }
}

json_response([
    'counts'   => status_counts(),
    'devices'  => $devices,
    'activity' => recent_activity(6),
]);
