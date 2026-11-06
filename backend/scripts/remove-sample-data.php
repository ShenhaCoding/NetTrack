<?php
// Removes the made-up sample devices (Core Router R-01, Switch SW-02, Lab 1 PC-01, ...) that NetTrack
// databases used to start with, and everything about them: their status history, their activity
// entries, and the daily counts on Reports (those counted the sample devices too, so the chart
// starts again from today). Your own devices and accounts stay.
//
//   See what it would remove:  docker compose exec app php backend/scripts/remove-sample-data.php
//   Remove it:                 docker compose exec app php backend/scripts/remove-sample-data.php --yes
//
// New databases don't get sample data any more, so each computer only needs this once.

if (PHP_SAPI !== 'cli') {
    exit('Run this file from the command line.');
}

require __DIR__ . '/../src/bootstrap.php';

// The names of the 96 sample devices
function sample_device_names(): array
{
    $names = ['Core Router R-01', 'Router R-02', 'Router R-03', 'Router R-08', 'NetTrack Host (this PC)'];
    $series = ['Switch SW-%02d' => [1, 6], 'Server SV-%02d' => [1, 4], 'Access Point AP-%02d' => [24, 26], 'Printer PR-%02d' => [1, 6]];
    foreach ($series as $format => [$from, $to]) {
        foreach (range($from, $to) as $n) {
            $names[] = sprintf($format, $n);
        }
    }
    foreach (range(1, 6) as $lab) {
        foreach (range(1, 12) as $pc) {
            $names[] = sprintf('Lab %d PC-%02d', $lab, $pc);
        }
    }
    return $names;
}

$names = sample_device_names();
$marks = implode(', ', array_fill(0, count($names), '?'));

$stmt = db()->prepare("SELECT id, name FROM devices WHERE name IN ($marks) ORDER BY name");
$stmt->execute($names);
$samples = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$stmt = db()->prepare("SELECT name FROM devices WHERE name NOT IN ($marks) ORDER BY name");
$stmt->execute($names);
$yours = $stmt->fetchAll(PDO::FETCH_COLUMN);

// Activity about a sample device: linked to it, or starting with its name
// (for the ones deleted earlier, like "Access Point AP-24 deleted")
$activityWhere = 'device_id IN (' . ($samples ? implode(', ', array_keys($samples)) : '0') . ') OR '
    . implode(' OR ', array_fill(0, count($names), 'message LIKE ?'));
$activityParams = array_map(fn($name) => addcslashes($name, '%_\\') . ' %', $names);
$stmt = db()->prepare("SELECT COUNT(*) FROM activity_logs WHERE $activityWhere");
$stmt->execute($activityParams);
$activity = (int) $stmt->fetchColumn();

if (!$samples && !$activity) {
    echo 'There are no sample devices: nothing to remove.' . PHP_EOL;
    exit(0);
}

echo 'Sample devices: ' . count($samples) . ' (' . implode(', ', array_slice($samples, 0, 5)) . (count($samples) > 5 ? ', ...' : '') . ')' . PHP_EOL;
echo "Activity entries about them: $activity" . PHP_EOL;
echo 'Your devices, which stay: ' . count($yours) . ($yours ? ' (' . implode(', ', $yours) . ')' : '') . PHP_EOL;
echo 'The Reports chart starts again from today (its old daily counts included the sample devices).' . PHP_EOL;

if (!in_array('--yes', $argv, true)) {
    echo PHP_EOL . 'Nothing was removed yet. To remove it:' . PHP_EOL
        . '  docker compose exec app php backend/scripts/remove-sample-data.php --yes' . PHP_EOL;
    exit(0);
}

// All or nothing
db()->beginTransaction();
try {
    db()->prepare("DELETE FROM activity_logs WHERE $activityWhere")->execute($activityParams);
    if ($samples) {
        // Their status history goes with them (status_changes: ON DELETE CASCADE)
        db()->exec('DELETE FROM devices WHERE id IN (' . implode(', ', array_keys($samples)) . ')');
    }
    db()->exec('DELETE FROM status_snapshots');
    record_snapshot(); // today's counts, with only your devices
    db()->commit();
} catch (Throwable $ex) {
    db()->rollBack();
    throw $ex;
}

echo PHP_EOL . 'Done: the sample data is removed.' . PHP_EOL;
