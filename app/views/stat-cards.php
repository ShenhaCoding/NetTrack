<?php
// The four summary cards (Total / Online / Offline / Maintenance). Needs $counts from status_counts().
// Each card links to the device list filtered by that status.

$statCards = [
    'total'       => ['Total Devices', 'devices.php'],
    'online'      => ['Online', 'devices.php?status=online'],
    'offline'     => ['Offline', 'devices.php?status=offline'],
    'maintenance' => ['Maintenance', 'devices.php?status=maintenance'],
];
?>
<section class="stats" aria-label="Device summary">
    <?php foreach ($statCards as $key => [$label, $href]): ?>
        <a class="stat stat-<?= $key ?>" href="<?= $href ?>">
            <span class="stat-label"><?= $label ?></span>
            <span class="stat-value" data-stat="<?= $key ?>"><?= $counts[$key] ?></span>
            <span class="stat-bar"></span>
        </a>
    <?php endforeach; ?>
</section>
