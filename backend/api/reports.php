<?php
// Data for the Reports page: device counts per day, devices per type, and the least reliable devices.
//
//   GET reports.php?days=7              -> {days, history: [{date, label, total, online, offline, maintenance}],
//                                           types: [{type, count}], total,
//                                           least_reliable: [{id, name, type, status, outages, downtime, uptime}]}
//   GET reports.php?days=30&export=xlsx -> the counts per day as an Excel file (Download Excel)
//
// days = 7, 30 or 90 (anything else = 7)

require __DIR__ . '/../src/bootstrap.php';
require_user();

$days = (int) ($_GET['days'] ?? 7);
if (!in_array($days, REPORT_RANGES, true)) {
    $days = 7;
}

if (($_GET['export'] ?? '') === 'xlsx') {
    send_report_xlsx(daily_counts($days));
}

$types = counts_by_type();

json_response([
    'days'           => $days,
    'history'        => daily_counts($days),
    'types'          => array_map(fn($type, $count) => ['type' => $type, 'count' => $count], array_keys($types), $types),
    'total'          => array_sum($types),
    'least_reliable' => least_reliable_devices(5, $days),
]);
