<?php
// Called by the Dashboard and Devices pages every 30 seconds (see frontend/src/hooks/live-status.js).
// Returns the latest numbers as JSON. It doesn't ping anything itself: the monitor container
// does that every minute (backend/scripts/check-status.php), so this stays fast however many
// automatic devices there are.
//
//   status.php          -> {counts, activity, devices: []}
//   status.php?ids=1,2  -> devices also holds devices 1 and 2, so the table can update their status

require __DIR__ . '/../src/bootstrap.php';

require_user();
session_write_close(); // nothing here changes the session, so other requests don't have to wait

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
