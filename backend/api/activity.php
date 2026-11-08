<?php
// The Activity page: every change in NetTrack, newest first.
//
//   GET activity.php?q=&action=&by=&days=&page= -> {items, days, total, page, pages, from, to}
//   action = added, updated, deleted, online, offline or maintenance
//   by     = people or system
//   days   = 1, 3, 7 or 30 (the last 24 hours, 3 days, ...) or all; without it, the last 24 hours

require __DIR__ . '/../src/bootstrap.php';
require_user();
session_write_close(); // the session isn't changed, so other requests don't wait

$filters = [
    'q'      => trim($_GET['q'] ?? ''),
    'action' => $_GET['action'] ?? '',
    'by'     => $_GET['by'] ?? '',
    'days'   => activity_days($_GET['days'] ?? ''),
];
json_response(search_activity($filters, (int) ($_GET['page'] ?? 1), 20));
