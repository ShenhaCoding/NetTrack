<?php
// Start of every signed-in page: <head>, sidebar and page header.
//
// Set these before including this file:
//   $pageTitle     big heading            $pageSubtitle  line under the heading
//   $activeNav     dashboard | devices | reports | settings
//   $tabTitle      browser tab title (optional, defaults to $pageTitle)
//   $headingIcon   icon next to the heading (optional)
//   $showSearch    true to show the device search box (optional)

$user = current_user();
$flash = take_flash();
$navItems = [
    'dashboard' => ['Dashboard', 'dashboard.php'],
    'devices'   => ['Devices', 'devices.php'],
    'reports'   => ['Reports', 'reports.php'],
    'settings'  => ['Settings', 'settings.php'],
];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($tabTitle ?? $pageTitle) ?> · NetTrack</title>
    <link rel="icon" href="assets/img/logo.svg" type="image/svg+xml">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="app">
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-top">
            <a class="brand" href="dashboard.php">
                <span class="brand-logo"><?= logo_svg() ?></span>
                <span class="brand-text"><strong>NetTrack</strong><small>Network Control</small></span>
            </a>
            <button class="icon-btn nav-toggle" type="button" data-nav-toggle aria-controls="main-nav" aria-expanded="false" aria-label="Menu"><?= icon('menu') ?></button>
        </div>
        <nav class="nav" id="main-nav" aria-label="Main">
            <?php foreach ($navItems as $key => [$label, $href]): ?>
                <a class="nav-link<?= $key === $activeNav ? ' is-active' : '' ?>" href="<?= $href ?>"<?= $key === $activeNav ? ' aria-current="page"' : '' ?>>
                    <?= icon($key) ?><span><?= $label ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
    </aside>

    <main class="main">
        <header class="topbar">
            <div class="page-heading">
                <?php if (!empty($headingIcon)): ?>
                    <span class="heading-icon"><?= icon($headingIcon) ?></span>
                <?php endif; ?>
                <div>
                    <h1><?= e($pageTitle) ?></h1>
                    <p><?= e($pageSubtitle) ?></p>
                </div>
            </div>
            <div class="topbar-actions">
                <?php if (!empty($showSearch)): ?>
                    <form class="search" action="devices.php" method="get" role="search">
                        <?= icon('search') ?>
                        <?php if ($activeNav === 'devices'): ?>
                            <?php foreach (['status', 'type'] as $keep): ?>
                                <?php if (!empty($_GET[$keep])): ?><input type="hidden" name="<?= $keep ?>" value="<?= e($_GET[$keep]) ?>"><?php endif; ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        <input type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Search devices..." aria-label="Search devices"
                               autocomplete="off"<?= $activeNav === 'devices' ? ' data-live-search' : '' ?>>
                    </form>
                <?php endif; ?>
                <button class="user-chip" type="button" data-open-modal="profile-modal" aria-label="Account">
                    <span class="avatar"><?= e(strtoupper($user['username'][0])) ?></span>
                    <span class="user-chip-text"><strong><?= e(display_name($user)) ?></strong><small><?= e($user['role']) ?></small></span>
                </button>
            </div>
        </header>

        <?php if ($flash): ?>
            <div class="toast toast-<?= e($flash['type']) ?>" role="status" data-toast>
                <?= icon($flash['type'] === 'error' ? 'alert' : 'check') ?>
                <span><?= e($flash['message']) ?></span>
                <button class="icon-btn" type="button" data-dismiss-toast aria-label="Close"><?= icon('x') ?></button>
            </div>
        <?php endif; ?>
