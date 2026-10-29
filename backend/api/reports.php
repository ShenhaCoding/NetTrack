<?php
// The Reports page: online devices over the last 7 days and device counts by type.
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
