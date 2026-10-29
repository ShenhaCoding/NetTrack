<?php
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();

$weekly = weekly_online();
$types = counts_by_type();
$total = array_sum($types);
$largest = max($types) ?: 1;
$typeLabels = [
    'Router' => 'Routers', 'Switch' => 'Switches', 'Access Point' => 'Access Points', 'Server' => 'Servers',
    'PC' => 'PCs', 'Printer' => 'Printers', 'Other' => 'Other',
];

$pageTitle = 'Reports';
$pageSubtitle = 'Device status over time and device counts by type.';
$activeNav = 'reports';

require ROOT . '/app/views/layout-top.php';
?>
<div class="reports">
    <section class="card">
        <div class="card-head">
            <div>
                <h2>Device status over time</h2>
                <p>Online devices over the last 7 days</p>
            </div>
            <button class="btn btn-secondary no-print" type="button" data-print><?= icon('printer') ?>Print report</button>
        </div>
        <div class="chart-scroll">
            <?php require ROOT . '/app/views/line-chart.php'; ?>
        </div>
    </section>

    <section class="card">
        <div class="card-head">
            <div>
                <h2>Devices by type</h2>
                <p><?= $total ?> devices in total</p>
            </div>
        </div>
        <div class="bars">
            <?php foreach ($types as $type => $count): ?>
                <div class="bar-row">
                    <span class="bar-label"><?= e($typeLabels[$type]) ?></span>
                    <span class="bar-track">
                        <span class="bar-fill" style="width: <?= round($count / $largest * 100, 1) ?>%; background: <?= TYPE_COLORS[$type] ?>"></span>
                    </span>
                    <strong class="bar-count"><?= $count ?></strong>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>
<?php require ROOT . '/app/views/layout-bottom.php'; ?>
