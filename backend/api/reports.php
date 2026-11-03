<?php
// Data for the Reports page: online devices for the last 7 days, and devices per type.
//
//   GET reports.php -> {weekly: [{date, label, online}], types: [{type, count}], total}

require __DIR__ . '/../src/bootstrap.php';
require_user();

$types = counts_by_type();

json_response([
    'weekly' => weekly_online(),
    'types'  => array_map(fn($type, $count) => ['type' => $type, 'count' => $count], array_keys($types), $types),
    'total'  => array_sum($types),
]);
