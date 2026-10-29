<?php
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();

$counts = status_counts();
$activity = recent_activity(6);

$tabTitle = 'Dashboard';
$pageTitle = 'Welcome, ' . display_name($user);
$pageSubtitle = "Here's what's happening across your network.";
$activeNav = 'dashboard';
$showSearch = true;
$pageScripts = ['live.js'];

require ROOT . '/app/views/layout-top.php';
require ROOT . '/app/views/stat-cards.php';
?>
<div class="dashboard-grid">
    <section class="card">
        <div class="card-head">
            <div>
                <h2>Device Status</h2>
                <p>Current state of registered devices</p>
            </div>
        </div>
        <div class="donut-wrap">
            <div class="donut" data-donut style="background: <?= donut_gradient($counts) ?>">
                <div class="donut-hole">
                    <strong data-stat="total"><?= $counts['total'] ?></strong>
                    <span>Devices</span>
                </div>
            </div>
            <ul class="legend">
                <?php foreach (DEVICE_STATUSES as $key => $label): ?>
                    <li>
                        <span class="dot dot-<?= $key ?>"></span>
                        <span><?= $label ?></span>
                        <strong data-stat="<?= $key ?>"><?= $counts[$key] ?></strong>
                        <span class="legend-pct" data-percent="<?= $key ?>"><?= percent($counts[$key], $counts['total']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </section>

    <section class="card">
        <div class="card-head">
            <div>
                <h2>Recent Activity</h2>
                <p>Latest changes across your network</p>
            </div>
        </div>
        <ul class="activity" data-activity>
            <?php foreach ($activity as $item): ?>
                <li>
                    <span class="dot dot-<?= e($item['action']) ?>"></span>
                    <div>
                        <p class="activity-msg"><?= e($item['message']) ?></p>
                        <p class="activity-meta"><?= e($item['time']) ?> · <?= e($item['by']) ?></p>
                    </div>
                </li>
            <?php endforeach; ?>
            <?php if (!$activity): ?>
                <li class="empty-small">No activity yet. Add a device to get started.</li>
            <?php endif; ?>
        </ul>
    </section>
</div>
<?php require ROOT . '/app/views/layout-bottom.php'; ?>
